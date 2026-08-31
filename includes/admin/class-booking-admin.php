<?php
/**
 * Booking Admin Experience — orchestrator.
 *
 * Turns the epa_booking CPT from a normal WordPress post into a
 * read-only booking record, styled and organized like a WooCommerce
 * Order screen. This class only does two things itself: strips the
 * standard editing UI (title/editor/Gutenberg) via official CPT/filter
 * APIs, and hosts small shared helpers (status labels/colors) used by
 * the other admin classes. Everything else — columns, meta boxes,
 * search, filters — lives in its own dedicated class alongside this one.
 *
 * Does not touch class-rest.php, class-checkout-controller.php or
 * class-woocommerce.php. The booking flow, checkout and WooCommerce
 * sync are unchanged by this entire admin phase.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Booking_Admin {

	/** @var EPA_Booking_Engine_Booking_Admin|null */
	private static $instance = null;

	/**
	 * Booking status → [ label, color ]. Single source of truth, read
	 * by class-booking-columns.php (list table badges), class-booking-
	 * metaboxes.php (Booking Details select + badge) and
	 * class-booking-filters.php (dropdown labels).
	 *
	 * @var array
	 */
	private static $booking_statuses = array(
		'pending_payment' => array( 'label' => 'Pending Payment', 'color' => 'orange' ),
		'order_created'   => array( 'label' => 'Order Created', 'color' => 'orange' ),
		'confirmed'       => array( 'label' => 'Confirmed', 'color' => 'green' ),
		'cancelled'       => array( 'label' => 'Cancelled', 'color' => 'red' ),
		'refunded'        => array( 'label' => 'Refunded', 'color' => 'gray' ),
		'payment_failed'  => array( 'label' => 'Payment Failed', 'color' => 'red' ),
	);

	/**
	 * Payment status → [ label, color ]. Deliberately a separate map
	 * from booking status — WooCommerce itself treats "what stage is
	 * this order at" and "has money moved" as two different axes, and
	 * this plugin's `payment_status` meta mirrors that distinction.
	 *
	 * @var array
	 */
	private static $payment_statuses = array(
		'unpaid'   => array( 'label' => 'Payment Pending', 'color' => 'yellow' ),
		'paid'     => array( 'label' => 'Paid', 'color' => 'green' ),
		'refunded' => array( 'label' => 'Refunded', 'color' => 'gray' ),
		'failed'   => array( 'label' => 'Failed', 'color' => 'red' ),
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		// Strip the standard post-editing UI. Official, documented APIs only:
		// register_post_type_args lets us adjust the CPT's own args without
		// touching class-plugin.php's register_post_type() call at all.
		add_filter( 'register_post_type_args', array( $this, 'strip_standard_editing_ui' ), 10, 2 );
		add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_block_editor' ), 10, 2 );

		EPA_Booking_Engine_Booking_Columns::instance();
		EPA_Booking_Engine_Booking_Metaboxes::instance();
		EPA_Booking_Engine_Booking_Search::instance();
		EPA_Booking_Engine_Booking_Filters::instance();
	}

	/**
	 * Removes title/editor/media entirely. Must be `false`, not `array()` —
	 * WordPress's own WP_Post_Type::add_supports() treats an empty array
	 * as "nothing specified" and falls back to its default
	 * array('title', 'editor'), which is worse than doing nothing (the
	 * CPT originally declared only 'title', never 'editor'). Only the
	 * literal boolean `false` skips that fallback entirely — confirmed
	 * directly in WordPress core:
	 *
	 *   if ( ! empty( $this->supports ) ) { ... }
	 *   elseif ( false !== $this->supports ) { add_post_type_support( $this->name, array( 'title', 'editor' ) ); }
	 *
	 * With supports = false, wp_insert_post()'s post_title argument still
	 * works exactly as before (class-rest.php is unaffected) — this only
	 * changes what renders on the admin edit screen.
	 */
	public function strip_standard_editing_ui( $args, $post_type ) {
		if ( EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE === $post_type ) {
			$args['supports'] = false;
		}
		return $args;
	}

	/**
	 * Belt-and-braces: the CPT never sets show_in_rest, so the block
	 * editor shouldn't load for it anyway. Explicit here so it stays
	 * true even if that ever changes.
	 */
	public function disable_block_editor( $use_block_editor, $post_type ) {
		if ( EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE === $post_type ) {
			return false;
		}
		return $use_block_editor;
	}

	/**
	 * True on any admin screen for the epa_booking post type (list table
	 * or edit screen). Used by the other admin classes to scope their
	 * own asset enqueues instead of loading on every wp-admin page.
	 */
	public static function is_booking_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE === $screen->post_type;
	}

	public static function get_booking_status_map() {
		return self::$booking_statuses;
	}

	public static function get_payment_status_map() {
		return self::$payment_statuses;
	}

	public static function get_booking_status_label( $status ) {
		return isset( self::$booking_statuses[ $status ] ) ? self::$booking_statuses[ $status ]['label'] : ucfirst( str_replace( '_', ' ', (string) $status ) );
	}

	public static function get_payment_status_label( $status ) {
		return isset( self::$payment_statuses[ $status ] ) ? self::$payment_statuses[ $status ]['label'] : ucfirst( str_replace( '_', ' ', (string) $status ) );
	}

	/**
	 * Renders a small colored badge. Shared by the list table columns
	 * and the Booking Details meta box so the two never drift apart.
	 */
	public static function render_badge( $label, $color ) {
		return sprintf(
			'<span class="epa-badge epa-badge-%1$s">%2$s</span>',
			esc_attr( $color ),
			esc_html( $label )
		);
	}

	public static function render_booking_status_badge( $status ) {
		$map  = self::$booking_statuses;
		$data = isset( $map[ $status ] ) ? $map[ $status ] : array( 'label' => self::get_booking_status_label( $status ), 'color' => 'gray' );
		return self::render_badge( $data['label'], $data['color'] );
	}

	public static function render_payment_status_badge( $status ) {
		$map  = self::$payment_statuses;
		$data = isset( $map[ $status ] ) ? $map[ $status ] : array( 'label' => self::get_payment_status_label( $status ), 'color' => 'gray' );
		return self::render_badge( $data['label'], $data['color'] );
	}

	/**
	 * The reference format ('EPA-{id}') is computed the same way in
	 * class-rest.php and class-woocommerce.php, but those files are
	 * intentionally left untouched this phase, so this is a third,
	 * independent copy of the same one-line format rather than a shared
	 * call — duplicated on purpose to avoid touching working code.
	 */
	public static function get_booking_reference( $booking_id ) {
		return 'EPA-' . $booking_id;
	}
}
