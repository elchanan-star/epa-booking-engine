<?php
/**
 * REST endpoint that receives a completed booking from Step 5.
 * Stores the booking as a private CPT and returns a reference number.
 *
 * `epa_booking_engine_booking_saved` and `epa_booking_engine_checkout_url`
 * are the seam includes/class-woocommerce.php hangs off of: it adds the
 * booking to the WooCommerce cart on the action, and answers the filter
 * with a real checkout URL once it has. If WooCommerce is inactive (or
 * declines to answer), the filter simply returns null and the response
 * falls back to the pre-WooCommerce 'pending_payment' placeholder flow —
 * this class never assumes WooCommerce exists. It stays responsible only
 * for booking data — Shabbat, meals, diners, price.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Rest {

	const ROUTE_NAMESPACE = 'epa-booking-engine/v1';

	/** @var EPA_Booking_Engine_Rest|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit_booking' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'shabbat_date'  => array( 'required' => true, 'type' => 'string' ),
					'shabbat_label' => array( 'required' => true, 'type' => 'string' ),
					'branch'        => array( 'required' => true, 'type' => 'string' ),
					'meals'         => array(
						'required' => true,
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
					),
					// One {meal, adults, children} entry per selected meal —
					// lets a customer bring a different number of guests to
					// each sitting when they book both meals.
					'meal_guests'   => array(
						'required' => true,
						'type'     => 'array',
						'items'    => array( 'type' => 'object' ),
					),
					'first_name'    => array( 'required' => true, 'type' => 'string' ),
					'last_name'     => array( 'required' => true, 'type' => 'string' ),
					'email'         => array( 'required' => true, 'type' => 'string' ),
					'phone'         => array( 'required' => true, 'type' => 'string' ),
					'country_code'  => array( 'required' => false, 'type' => 'string' ),
				),
			)
		);
	}

	public function submit_booking( WP_REST_Request $request ) {
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'epa_booking_invalid_nonce', __( 'Security check failed. Please refresh the page and try again.', 'epa-booking-engine' ), array( 'status' => 403 ) );
		}

		$payload = $this->sanitize_payload( $request );

		$validation_error = $this->validate_payload( $payload );
		if ( is_wp_error( $validation_error ) ) {
			return $validation_error;
		}

		return $this->persist_booking( $payload );
	}

	/**
	 * Pulls every field off the request and sanitizes it. Meals are
	 * additionally filtered down to keys that exist (and are enabled)
	 * in the current pricing config, so a tampered request can't store
	 * an arbitrary meal key. meal_guests is likewise reduced to exactly
	 * one {adults, children} entry per meal actually in $known_meals —
	 * a submitted entry for a meal that isn't selected (or was tampered
	 * with) is simply dropped, and a missing entry defaults to 0/0
	 * (caught by validate_payload()'s "at least one diner" check).
	 */
	private function sanitize_payload( WP_REST_Request $request ) {
		$pricing      = EPA_Booking_Engine_Plugin::get_pricing();
		$submitted    = array_map( 'sanitize_text_field', (array) $request->get_param( 'meals' ) );
		$known_meals  = array_values( array_intersect( $submitted, array_keys( $pricing['meals'] ) ) );
		$meal_guests  = $this->sanitize_meal_guests( (array) $request->get_param( 'meal_guests' ), $known_meals );

		return array(
			'shabbat_date'  => sanitize_text_field( $request->get_param( 'shabbat_date' ) ),
			'shabbat_label' => sanitize_text_field( $request->get_param( 'shabbat_label' ) ),
			'branch'        => $this->sanitize_branch( $request->get_param( 'branch' ) ),
			'meals'         => $known_meals,
			'meal_guests'   => $meal_guests,
			'first_name'    => sanitize_text_field( $request->get_param( 'first_name' ) ),
			'last_name'     => sanitize_text_field( $request->get_param( 'last_name' ) ),
			'email'         => sanitize_email( $request->get_param( 'email' ) ),
			'phone'         => sanitize_text_field( $request->get_param( 'phone' ) ),
			'country_code'  => $this->sanitize_country_code( $request->get_param( 'country_code' ) ),
		);
	}

	/**
	 * Whitelists against EPA_Booking_Engine_Plugin::get_branches() —
	 * anything else (missing, tampered) becomes an empty string, which
	 * validate_payload() then rejects.
	 */
	private function sanitize_branch( $branch ) {
		$branch  = sanitize_text_field( (string) $branch );
		$known   = array_keys( EPA_Booking_Engine_Plugin::get_branches() );
		return in_array( $branch, $known, true ) ? $branch : '';
	}

	/**
	 * Builds meal_key => ['adults' => int, 'children' => int], one entry
	 * per key in $known_meals. Never trusts array shape/keys from the
	 * request beyond reading 'meal', 'adults', 'children' off each item.
	 */
	private function sanitize_meal_guests( array $submitted, array $known_meals ) {
		$by_meal = array();

		foreach ( $submitted as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['meal'] ) ) {
				continue;
			}
			$meal_key = sanitize_text_field( $entry['meal'] );
			if ( ! in_array( $meal_key, $known_meals, true ) ) {
				continue;
			}
			$by_meal[ $meal_key ] = array(
				'adults'   => max( 0, (int) ( $entry['adults'] ?? 0 ) ),
				'children' => max( 0, (int) ( $entry['children'] ?? 0 ) ),
			);
		}

		$meal_guests = array();
		foreach ( $known_meals as $meal_key ) {
			$meal_guests[ $meal_key ] = isset( $by_meal[ $meal_key ] )
				? $by_meal[ $meal_key ]
				: array( 'adults' => 0, 'children' => 0 );
		}

		return $meal_guests;
	}

	/**
	 * A 2-letter ISO 3166-1 alpha-2 code (e.g. "GE", "IL") from
	 * intl-tel-input's getSelectedCountryData().iso2, uppercased.
	 * Anything else (missing, malformed) is stored as an empty string —
	 * old bookings created before this field existed already have no
	 * value here, and behave the same way.
	 */
	private function sanitize_country_code( $country_code ) {
		$country_code = strtoupper( sanitize_text_field( (string) $country_code ) );
		return preg_match( '/^[A-Z]{2}$/', $country_code ) ? $country_code : '';
	}

	private function validate_payload( array $payload ) {
		if ( empty( $payload['meals'] ) ) {
			return new WP_Error( 'epa_booking_no_meals', __( 'At least one meal must be selected.', 'epa-booking-engine' ), array( 'status' => 400 ) );
		}

		if ( empty( $payload['branch'] ) ) {
			return new WP_Error( 'epa_booking_no_branch', __( 'Please select a branch.', 'epa-booking-engine' ), array( 'status' => 400 ) );
		}

		// Every selected meal needs its own diner — with two meals
		// selected, a customer could otherwise leave one meal's count at
		// 0 while the other carries enough guests to pass a combined total.
		foreach ( $payload['meals'] as $meal_key ) {
			$guests = isset( $payload['meal_guests'][ $meal_key ] ) ? $payload['meal_guests'][ $meal_key ] : array( 'adults' => 0, 'children' => 0 );
			if ( ( $guests['adults'] + $guests['children'] ) < 1 ) {
				return new WP_Error( 'epa_booking_no_diners', __( 'At least one diner is required for each selected meal.', 'epa-booking-engine' ), array( 'status' => 400 ) );
			}
		}

		if ( ! is_email( $payload['email'] ) ) {
			return new WP_Error( 'epa_booking_invalid_email', __( 'A valid email address is required.', 'epa-booking-engine' ), array( 'status' => 400 ) );
		}

		if ( empty( $payload['first_name'] ) || empty( $payload['last_name'] ) || empty( $payload['phone'] ) ) {
			return new WP_Error( 'epa_booking_missing_fields', __( 'Missing required fields.', 'epa-booking-engine' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Saves the booking as a private CPT and returns the REST response.
	 * Total is always recomputed here — the client-sent total (if any)
	 * is never trusted.
	 */
	private function persist_booking( array $payload ) {
		$pricing = EPA_Booking_Engine_Plugin::get_pricing();
		$total   = $this->calculate_total( $payload['meal_guests'], $payload['shabbat_date'] );
		$guests  = $this->sum_guests( $payload['meal_guests'] );

		$booking_id = wp_insert_post(
			array(
				'post_type'   => EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE,
				'post_title'  => sprintf( '%s %s — %s', $payload['first_name'], $payload['last_name'], $payload['shabbat_label'] ),
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $booking_id ) ) {
			return new WP_Error( 'epa_booking_save_failed', __( 'Could not save the booking. Please try again.', 'epa-booking-engine' ), array( 'status' => 500 ) );
		}

		$meta = array_merge(
			$payload,
			array(
				// Flat sums, kept alongside meal_guests for every place
				// (WooCommerce cart/order summary, admin columns, the
				// Reservation meta box) that only ever needed "how many
				// people total" and predates per-meal counts.
				'adults'         => $guests['adults'],
				'children'       => $guests['children'],
				'total'          => $total,
				'currency'       => $pricing['currency'],
				'status'         => 'pending_payment',
				'payment_status' => 'unpaid',
			)
		);

		foreach ( $meta as $meta_key => $meta_value ) {
			update_post_meta( $booking_id, $meta_key, $meta_value );
		}

		/**
		 * Fires after a booking is stored. A general-purpose signal for
		 * anything that should react to a new booking — nothing in this
		 * plugin currently listens for cart/checkout purposes (see
		 * includes/class-checkout-controller.php for why: it deliberately
		 * waits for a normal page load instead of acting here).
		 *
		 * @param int   $booking_id Post ID of the epa_booking record.
		 * @param array $payload    Sanitized booking data.
		 * @param float $total      Server-computed total.
		 */
		do_action( 'epa_booking_engine_booking_saved', $booking_id, $payload, $total );

		/**
		 * Lets an active payment integration (WooCommerce today, via
		 * includes/class-checkout-controller.php) hand back a URL to send
		 * the customer to. Returns null if none is registered, or if the
		 * registered one declines (e.g. the configured product doesn't
		 * exist) — the front-end falls back to the inline placeholder.
		 *
		 * This class never touches WooCommerce (cart, product, order)
		 * directly — it only ever asks this filter for a URL.
		 *
		 * @param string|null $checkout_url Default null.
		 * @param int         $booking_id   Post ID of the epa_booking record.
		 * @param array       $payload      Sanitized booking data.
		 * @param float       $total        Server-computed total.
		 */
		$checkout_url = apply_filters( 'epa_booking_engine_checkout_url', null, $booking_id, $payload, $total );

		return rest_ensure_response(
			array(
				'success'      => true,
				'booking_id'   => $booking_id,
				'reference'    => 'EPA-' . $booking_id,
				'total'        => $total,
				'currency'     => $pricing['currency'],
				'checkout_url' => $checkout_url,
			)
		);
	}

	/**
	 * $meal_guests is meal_key => ['adults' => int, 'children' => int] —
	 * each meal is priced against its own guest count, not a single
	 * count shared across every selected meal.
	 */
	private function calculate_total( array $meal_guests, $iso_date = '' ) {
		/*
		 * Priced against the date, not against whatever the browser
		 * believed. get_pricing() re-checks with Hebcal whether the date
		 * is an enabled festival, so a request edited to claim one gets
		 * the Shabbat price it actually qualifies for.
		 */
		$pricing = EPA_Booking_Engine_Plugin::get_pricing( $iso_date );
		$total   = 0;

		foreach ( $meal_guests as $meal_key => $guests ) {
			if ( ! isset( $pricing['meals'][ $meal_key ] ) ) {
				continue;
			}
			$meal   = $pricing['meals'][ $meal_key ];
			$total += ( $guests['adults'] * $meal['adult'] ) + ( $guests['children'] * $meal['child'] );
		}

		return $total;
	}

	/**
	 * Flat totals across every meal — the backward-compatible shape the
	 * rest of the plugin (WooCommerce summary, admin columns, the
	 * Reservation meta box) reads.
	 */
	private function sum_guests( array $meal_guests ) {
		$adults   = 0;
		$children = 0;

		foreach ( $meal_guests as $guests ) {
			$adults   += $guests['adults'];
			$children += $guests['children'];
		}

		return array( 'adults' => $adults, 'children' => $children );
	}
}
