<?php
/**
 * Booking → WooCommerce Checkout handoff controller.
 *
 * This is the ONLY place a booking is added to the WooCommerce cart.
 * It exists because WC()->cart is never initialized during a WordPress
 * REST API request — WooCommerce's own `is_rest_api_request()` check
 * deliberately skips cart/session bootstrap for any `/wp-json/` request,
 * not just its own. Fighting that with a manual session/cart bootstrap
 * inside the REST endpoint would mean relying on undocumented internals
 * that WooCommerce is free to change at any time.
 *
 * Instead, this controller intercepts a normal (non-REST) page load —
 * the one request type WooCommerce guarantees cart/session works in —
 * adds the product to the cart there, and redirects straight to
 * checkout. Nothing here creates or touches a WC_Order; that still
 * happens natively when the customer completes WooCommerce's own
 * checkout (see class-woocommerce.php for the order-side sync).
 *
 * includes/class-rest.php never references this class directly. It only
 * ever asks the `epa_booking_engine_checkout_url` filter for a URL —
 * this class is simply the thing currently answering it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Checkout_Controller {

	const QUERY_ARG          = 'epa_booking';
	const TOKEN_ARG          = 'epa_booking_token';
	const NONCE_ACTION_PREFIX = 'epa_booking_checkout_';

	/** @var EPA_Booking_Engine_Checkout_Controller|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	/**
	 * Same self-guard as class-woocommerce.php: only ever wires up if
	 * WooCommerce is active. `plugins_loaded` (where this is called
	 * from, via EPA_Booking_Engine_Plugin::init()) is guaranteed to run
	 * after every active plugin, WooCommerce included, has fully loaded.
	 */
	private function hooks() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		add_filter( 'epa_booking_engine_checkout_url', array( $this, 'filter_checkout_url' ), 10, 4 );
		add_action( 'template_redirect', array( $this, 'maybe_handle_handoff' ) );
	}

	/**
	 * Answers epa_booking_engine_checkout_url. Deliberately does NOT
	 * touch the cart here — this still runs inside the REST request,
	 * the exact context we're avoiding. It only builds a signed URL
	 * back to this same site; the actual cart-add happens in
	 * maybe_handle_handoff() once the browser follows that URL as a
	 * normal page load.
	 */
	public function filter_checkout_url( $url, $booking_id, $payload, $total ) {
		$product_id = EPA_Booking_Engine_Plugin::get_woocommerce_product_id();

		if ( ! $product_id || ! wc_get_product( $product_id ) ) {
			return $url;
		}

		return add_query_arg(
			array(
				self::QUERY_ARG => $booking_id,
				self::TOKEN_ARG => wp_create_nonce( self::NONCE_ACTION_PREFIX . $booking_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * The booking ids and their tokens carried by this request, as
	 * id => token pairs, in the order the guest chose the dates.
	 *
	 * A single booking arrives as scalars, which is what every link
	 * built before 1.6.0 looks like and what a one-date booking still
	 * produces. A multi-date booking arrives as two parallel arrays,
	 * one entry per date. Both shapes are normalised here so
	 * maybe_handle_handoff() never has to care which it got.
	 *
	 * Each id keeps its OWN token. The alternative - one signature over
	 * the whole list - would have meant minting it somewhere that knows
	 * about all the bookings at once, and nothing does: class-rest.php
	 * creates them one at a time and signs each on its way out.
	 */
	private function requested_bookings() {
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) {
			return array();
		}

		$ids    = wp_unslash( $_GET[ self::QUERY_ARG ] );
		$tokens = isset( $_GET[ self::TOKEN_ARG ] ) ? wp_unslash( $_GET[ self::TOKEN_ARG ] ) : '';

		$ids    = is_array( $ids ) ? array_values( $ids ) : array( $ids );
		$tokens = is_array( $tokens ) ? array_values( $tokens ) : array( $tokens );

		$pairs = array();

		foreach ( $ids as $index => $raw_id ) {
			$booking_id = absint( $raw_id );

			if ( ! $booking_id || isset( $pairs[ $booking_id ] ) ) {
				continue; // Zero, junk, or the same booking twice.
			}

			$pairs[ $booking_id ] = isset( $tokens[ $index ] )
				? sanitize_text_field( $tokens[ $index ] )
				: '';
		}

		return $pairs;
	}

	/**
	 * Runs on every front-end page load; only acts if this page load IS
	 * the handoff link. This is a normal WordPress request — WC()->cart
	 * is guaranteed to be available here, unlike inside class-rest.php.
	 */
	public function maybe_handle_handoff() {
		$bookings = $this->requested_bookings();

		if ( ! $bookings ) {
			return;
		}

		/*
		 * Every booking is validated before ANY of them is added. A
		 * cart holding two of the three dates a guest chose is worse
		 * than a cart holding none: they would pay for it without
		 * noticing what is missing.
		 */
		$to_add = array();

		foreach ( $bookings as $booking_id => $token ) {
			if ( ! wp_verify_nonce( $token, self::NONCE_ACTION_PREFIX . $booking_id ) ) {
				wp_die( esc_html__( 'This booking link is invalid or has expired. Please start your booking again.', 'epa-booking-engine' ), '', array( 'response' => 403 ) );
			}

			$booking = get_post( $booking_id );

			if ( ! $booking || EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE !== $booking->post_type ) {
				wp_die( esc_html__( 'Booking not found.', 'epa-booking-engine' ), '', array( 'response' => 404 ) );
			}

			// Already converted to an order (e.g. the customer used the
			// back button and reopened this link) — skip it rather than
			// adding a second copy.
			if ( get_post_meta( $booking_id, '_wc_order_id', true ) ) {
				continue;
			}

			$to_add[] = $booking_id;
		}

		foreach ( $to_add as $booking_id ) {
			if ( ! $this->add_booking_to_cart( $booking_id ) ) {
				wp_die( esc_html__( 'This booking could not be added to your cart. Please try booking again.', 'epa-booking-engine' ), '', array( 'response' => 500 ) );
			}
		}

		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * The only add_to_cart() call in the whole plugin. Reads the
	 * booking straight back off its own post meta — this runs in a
	 * fresh request, well after the original REST call's payload has
	 * gone out of scope.
	 */
	private function add_booking_to_cart( $booking_id ) {
		if ( ! WC()->cart ) {
			return false; // Not expected here — a normal front-end request always has a cart.
		}

		$product_id = EPA_Booking_Engine_Plugin::get_woocommerce_product_id();
		$product    = $product_id ? wc_get_product( $product_id ) : false;

		if ( ! $product ) {
			return false;
		}

		$total = (float) get_post_meta( $booking_id, 'total', true );

		// The date decides whether these read as Shabbat meals or as
		// festival ones. Without it the kitchen's email would call a
		// Rosh Hashana booking a Friday night dinner.
		//
		// The meta key is shabbat_date, not shabbat. Reading the wrong
		// one returned an empty string, which silently priced a festival
		// booking at the Shabbat rate - the browser quoted 490 and the
		// order was written for 355. Only an end-to-end booking caught
		// it; every unit of the chain looked correct on its own.
		$booked_date = (string) get_post_meta( $booking_id, 'shabbat_date', true );

		$summary = array(
			'shabbat_label' => get_post_meta( $booking_id, 'shabbat_label', true ),
			'branch_label'  => $this->branch_label( get_post_meta( $booking_id, 'branch', true ) ),
			'meals'         => $this->meal_labels( (array) get_post_meta( $booking_id, 'meals', true ), $booked_date ),
			'adults'        => (int) get_post_meta( $booking_id, 'adults', true ),
			'children'      => (int) get_post_meta( $booking_id, 'children', true ),
			'meal_breakdown' => $this->meal_breakdown(
				(array) get_post_meta( $booking_id, 'meals', true ),
				(array) get_post_meta( $booking_id, 'meal_guests', true ),
				$booked_date
			),
		);

		// Replaces any previous booking in the cart, but deliberately does
		// NOT empty the whole cart: a customer may already have takeaway
		// products in it. Emptying here silently deleted those — the cause
		// of the "takeaway disappeared" report. Takeaway and booking now
		// coexist as one order, visually separated by
		// class-order-sections.php.
		$this->remove_existing_bookings_from_cart();

		$cart_item_key = WC()->cart->add_to_cart(
			$product_id,
			1,
			0,
			array(),
			array(
				'epa_booking_id'        => $booking_id,
				'epa_booking_reference' => 'EPA-' . $booking_id,
				'epa_booking_price'     => $total,
				'epa_booking_summary'   => $summary,
			)
		);

		return (bool) $cart_item_key;
	}

	/**
	 * Per-meal diner breakdown, e.g.
	 * "Shabbat Lunch: Adults: 4, Children: 4 + Friday Night: Adults: 1, Children: 1".
	 *
	 * The booking already stores meal_guests (meal_key => adults/children)
	 * — only the cart/order summary ever flattened it into two totals,
	 * which made a two-sitting booking unreadable for the kitchen.
	 *
	 * Returns an empty string for bookings saved before meal_guests
	 * existed; callers fall back to the flat Adults/Children rows.
	 */
	private function meal_breakdown( array $meal_keys, array $meal_guests, $iso_date = '' ) {
		if ( empty( $meal_keys ) || empty( $meal_guests ) ) {
			return '';
		}

		$pricing = EPA_Booking_Engine_Plugin::get_pricing( $iso_date );
		$parts   = array();

		foreach ( $meal_keys as $meal_key ) {
			if ( ! isset( $pricing['meals'][ $meal_key ], $meal_guests[ $meal_key ] ) ) {
				continue;
			}

			$guests = $meal_guests[ $meal_key ];

			$parts[] = sprintf(
				'%s: %s: %d, %s: %d',
				$pricing['meals'][ $meal_key ]['label'],
				__( 'Adults', 'epa-booking-engine' ),
				(int) ( isset( $guests['adults'] ) ? $guests['adults'] : 0 ),
				__( 'Children', 'epa-booking-engine' ),
				(int) ( isset( $guests['children'] ) ? $guests['children'] : 0 )
			);
		}

		return implode( ' + ', $parts );
	}

	/**
	 * Removes only this plugin's own booking line items from the cart,
	 * leaving every other product (takeaway, gift cards, anything) in
	 * place. Called instead of WC()->cart->empty_cart().
	 */
	private function remove_existing_bookings_from_cart() {
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( ! empty( $cart_item['epa_booking_id'] ) ) {
				WC()->cart->remove_cart_item( $cart_item_key );
			}
		}
	}

	/**
	 * Booking meta stores the branch as its key ('tbilisi'); this maps
	 * it back to the display label for the cart/order summary. Empty for
	 * bookings created before the branch step existed — old bookings
	 * simply show no Branch row, same as any other missing summary field.
	 */
	private function branch_label( $branch_key ) {
		if ( ! $branch_key ) {
			return '';
		}
		$branches = EPA_Booking_Engine_Plugin::get_branches();
		return isset( $branches[ $branch_key ] ) ? $branches[ $branch_key ] : '';
	}

	private function meal_labels( array $meal_keys, $iso_date = '' ) {
		$pricing = EPA_Booking_Engine_Plugin::get_pricing( $iso_date );
		$labels  = array();

		foreach ( $meal_keys as $meal_key ) {
			if ( isset( $pricing['meals'][ $meal_key ] ) ) {
				$labels[] = $pricing['meals'][ $meal_key ]['label'];
			}
		}

		return implode( ' + ', $labels );
	}
}
