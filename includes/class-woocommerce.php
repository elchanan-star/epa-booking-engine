<?php
/**
 * WooCommerce order-lifecycle integration.
 *
 * EPA Booking Engine stays responsible for Shabbat/meal/diner selection
 * and price calculation. WooCommerce stays responsible for cart,
 * checkout, payment, taxes and order lifecycle.
 *
 * This class does NOT add anything to the cart — that only ever happens
 * in includes/class-checkout-controller.php, during a normal page load
 * (see that file's docblock for why). This class picks up from there:
 * once a booking's line item is in the cart or the order, it (a) keeps
 * the cart price correct and the booking summary visible, and (b) keeps
 * the booking's own status in sync with the WooCommerce order's status.
 *
 * Entirely self-guarding: every hook here is registered from inside
 * register_woocommerce_hooks(), which only runs if function_exists('WC')
 * is true at the time this class is instantiated (on `plugins_loaded`,
 * by which point every active plugin has already finished loading). If
 * WooCommerce is not active, this class does nothing and nothing
 * elsewhere in the plugin depends on it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Woocommerce {

	/** @var EPA_Booking_Engine_Woocommerce|null */
	private static $instance = null;

	/**
	 * WooCommerce order status → EPA booking status. Single source of
	 * truth for the mapping, read by sync_booking_status().
	 *
	 * @var array
	 */
	private static $status_map = array(
		'pending'    => 'order_created',
		'on-hold'    => 'order_created',
		'processing' => 'confirmed',
		'completed'  => 'confirmed',
		'cancelled'  => 'cancelled',
		'refunded'   => 'refunded',
		'failed'     => 'payment_failed',
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		$this->register_woocommerce_hooks();
	}

	public function register_woocommerce_hooks() {
		// Cart pricing + display (the cart item itself is added by class-checkout-controller.php).
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_dynamic_price' ) );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_booking_summary' ), 10, 2 );

		// Cart → Order.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'copy_booking_meta_to_line_item' ), 10, 4 );

		// Two hooks for the same moment, because there are two checkouts.
		// woocommerce_checkout_order_created fires only on the classic
		// checkout; a block-based checkout creates the order through the
		// Store API and fires woocommerce_store_api_checkout_order_processed
		// instead. Listening to only the first left every block-checkout
		// order unlinked: no booking status transitions, no payment sync.
		// link_order_to_booking() returns early if it has already run, so
		// hearing both is harmless.
		add_action( 'woocommerce_checkout_order_created', array( $this, 'link_order_to_booking' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'link_order_to_booking' ) );

		// Order lifecycle → Booking status.
		add_action( 'woocommerce_order_status_changed', array( $this, 'sync_booking_status' ), 10, 4 );
		add_action( 'woocommerce_payment_complete', array( $this, 'mark_payment_paid' ) );
		add_action( 'woocommerce_order_refunded', array( $this, 'mark_payment_refunded' ), 10, 2 );
	}

	/* ---------------------------------------------------------------
	 * Cart pricing + display
	 * ------------------------------------------------------------- */

	/**
	 * Overrides the cart line item's runtime price with the
	 * server-calculated total. Never touches the product's own price —
	 * this is scoped to the current cart only.
	 */
	public function apply_dynamic_price( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( isset( $cart_item['epa_booking_price'] ) ) {
				$cart_item['data']->set_price( (float) $cart_item['epa_booking_price'] );
			}
		}
	}

	/**
	 * Shows the booking summary (Shabbat, meals, diners) under the
	 * line item in the cart and checkout review tables.
	 */
	public function display_booking_summary( $item_data, $cart_item ) {
		if ( empty( $cart_item['epa_booking_summary'] ) ) {
			return $item_data;
		}

		$summary = $cart_item['epa_booking_summary'];

		$item_data[] = array( 'name' => __( 'Shabbat', 'epa-booking-engine' ), 'value' => $summary['shabbat_label'] );

		// Absent on bookings made before the branch step existed —
		// skipped rather than shown blank.
		if ( ! empty( $summary['branch_label'] ) ) {
			$item_data[] = array( 'name' => __( 'Branch', 'epa-booking-engine' ), 'value' => $summary['branch_label'] );
		}

		// Per-meal breakdown when the booking has it: one readable row
		// instead of a meal list plus two totals that hid which sitting
		// the diners belonged to. Older bookings have no meal_guests and
		// fall back to the flat rows.
		if ( ! empty( $summary['meal_breakdown'] ) ) {
			$item_data[] = array( 'name' => __( 'Meals', 'epa-booking-engine' ), 'value' => $summary['meal_breakdown'] );

			return $item_data;
		}

		$item_data[] = array( 'name' => __( 'Meals', 'epa-booking-engine' ), 'value' => $summary['meals'] );
		$item_data[] = array( 'name' => __( 'Adults', 'epa-booking-engine' ), 'value' => $summary['adults'] );
		$item_data[] = array( 'name' => __( 'Children', 'epa-booking-engine' ), 'value' => $summary['children'] );

		return $item_data;
	}

	/* ---------------------------------------------------------------
	 * Cart → Order
	 * ------------------------------------------------------------- */

	/**
	 * Copies booking identifiers from the cart item onto the order
	 * line item. `_`-prefixed keys stay hidden from the customer;
	 * the human-readable summary is added visibly so it appears on
	 * the order screen, order-received page and order emails.
	 */
	public function copy_booking_meta_to_line_item( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['epa_booking_id'] ) ) {
			return;
		}

		$item->add_meta_data( '_epa_booking_id', (int) $values['epa_booking_id'], true );
		$item->add_meta_data( '_epa_booking_reference', $values['epa_booking_reference'], true );

		if ( ! empty( $values['epa_booking_summary'] ) ) {
			$summary = $values['epa_booking_summary'];
			$item->add_meta_data( __( 'Shabbat', 'epa-booking-engine' ), $summary['shabbat_label'], true );
			if ( ! empty( $summary['branch_label'] ) ) {
				$item->add_meta_data( __( 'Branch', 'epa-booking-engine' ), $summary['branch_label'], true );
			}
			if ( ! empty( $summary['meal_breakdown'] ) ) {
				$item->add_meta_data( __( 'Meals', 'epa-booking-engine' ), $summary['meal_breakdown'], true );
			} else {
				$item->add_meta_data( __( 'Meals', 'epa-booking-engine' ), $summary['meals'], true );
				$item->add_meta_data( __( 'Adults', 'epa-booking-engine' ), $summary['adults'], true );
				$item->add_meta_data( __( 'Children', 'epa-booking-engine' ), $summary['children'], true );
			}
		}
	}

	/**
	 * Fires once the order is actually saved (has a real ID), for both
	 * classic and block-based checkout. Reads the booking ID back off
	 * the order's own line items (already persisted at this point) and
	 * stamps the bidirectional link: order gets booking meta, booking
	 * gets the order ID.
	 */
	public function link_order_to_booking( $order ) {
		if ( $order->get_meta( '_epa_booking_id' ) ) {
			return; // Already linked, avoid reprocessing.
		}

		$booking_id = 0;
		$reference  = '';

		foreach ( $order->get_items() as $item ) {
			$item_booking_id = $item->get_meta( '_epa_booking_id' );
			if ( $item_booking_id ) {
				$booking_id = (int) $item_booking_id;
				$reference  = $item->get_meta( '_epa_booking_reference' );
				break;
			}
		}

		if ( ! $booking_id ) {
			return;
		}

		$order->update_meta_data( '_epa_booking_id', $booking_id );
		$order->update_meta_data( '_epa_booking_reference', $reference );
		$order->save();

		update_post_meta( $booking_id, '_wc_order_id', $order->get_id() );

		$this->transition_booking_status( $booking_id, 'order_created' );
	}

	/* ---------------------------------------------------------------
	 * Order lifecycle → Booking status
	 * ------------------------------------------------------------- */

	public function sync_booking_status( $order_id, $old_status, $new_status, $order ) {
		$booking_id = (int) $order->get_meta( '_epa_booking_id' );

		if ( ! $booking_id || ! isset( self::$status_map[ $new_status ] ) ) {
			return;
		}

		$this->transition_booking_status( $booking_id, self::$status_map[ $new_status ] );
	}

	public function mark_payment_paid( $order_id ) {
		$order      = wc_get_order( $order_id );
		$booking_id = $order ? (int) $order->get_meta( '_epa_booking_id' ) : 0;

		if ( $booking_id ) {
			update_post_meta( $booking_id, 'payment_status', 'paid' );
		}
	}

	public function mark_payment_refunded( $order_id, $refund_id ) {
		$order      = wc_get_order( $order_id );
		$booking_id = $order ? (int) $order->get_meta( '_epa_booking_id' ) : 0;

		if ( $booking_id ) {
			update_post_meta( $booking_id, 'payment_status', 'refunded' );
		}
	}

	/**
	 * Single place a booking's own status is changed. Fires
	 * epa_booking_engine_booking_status_changed so anything reacting to
	 * booking status (not just this class) has one hook to listen to,
	 * regardless of what caused the change.
	 */
	private function transition_booking_status( $booking_id, $new_status ) {
		$old_status = get_post_meta( $booking_id, 'status', true );

		if ( $old_status === $new_status ) {
			return;
		}

		update_post_meta( $booking_id, 'status', $new_status );

		do_action( 'epa_booking_engine_booking_status_changed', $booking_id, $old_status, $new_status );
	}
}
