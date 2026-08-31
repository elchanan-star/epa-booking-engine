<?php
/**
 * Core plugin bootstrap: singleton, shared config, custom post type.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Plugin {

	const BOOKING_POST_TYPE = 'epa_booking';
	const OPTION_NAME       = 'epa_booking_engine_settings';

	/** @var EPA_Booking_Engine_Plugin|null */
	private static $instance = null;

	/** @var array|null Per-request memoized settings, reset via clear_settings_cache(). */
	private static $settings_cache = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	private function __construct() {}

	private function init() {
		add_action( 'init', array( $this, 'register_booking_post_type' ) );
		add_action( 'update_option_' . self::OPTION_NAME, array( __CLASS__, 'clear_settings_cache' ) );
		add_action( 'add_option_' . self::OPTION_NAME, array( __CLASS__, 'clear_settings_cache' ) );

		if ( is_admin() ) {
			EPA_Booking_Engine_Admin::instance();
			EPA_Booking_Engine_Booking_Admin::instance();
		}

		EPA_Booking_Engine_Assets::instance();
		EPA_Booking_Engine_Shortcodes::instance();
		EPA_Booking_Engine_Rest::instance();

		// Both self-guard: only hook anything if WooCommerce is active.
		EPA_Booking_Engine_Woocommerce::instance();
		EPA_Booking_Engine_Checkout_Controller::instance();
		EPA_Booking_Engine_Order_Sections::instance();
		EPA_Booking_Engine_Order_Emails::instance();
	}

	/**
	 * Registers a private post type used to store submitted bookings.
	 * Kept simple for v1; future versions can add an admin list table,
	 * statuses (pending/paid/cancelled) and export tools.
	 */
	public function register_booking_post_type() {
		register_post_type(
			self::BOOKING_POST_TYPE,
			array(
				'label'           => __( 'Bookings', 'epa-booking-engine' ),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-calendar-alt',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Hard-coded defaults. Used both to seed a fresh install and to
	 * fill in any keys missing from a saved (older) settings array.
	 *
	 * @return array
	 */
	public static function get_settings_defaults() {
		return array(
			'general' => array(
				'currency'        => '₾',
				'form_title'      => 'Table to Shabbat',
				'success_message' => 'Thank you! Your booking has been received.',
				'error_message'   => 'Something went wrong. Please try again.',
			),
			'meals'   => array(
				'friday_night'  => array(
					'enabled'             => true,
					'title'               => 'Friday Night Dinner',
					'adult_price'         => 95,
					'child_price'         => 85,
					'image_id'            => 0,
					'holiday_title'       => 'Festival Evening Meal',
					'holiday_adult_price' => '',
					'holiday_child_price' => '',
				),
				'shabbat_lunch' => array(
					'enabled'             => true,
					'title'               => 'Shabbat Lunch',
					'adult_price'         => 80,
					'child_price'         => 70,
					'image_id'            => 0,
					'holiday_title'       => 'Festival Day Meal',
					'holiday_adult_price' => '',
					'holiday_child_price' => '',
				),
			),
			'holidays' => array(
				// Nothing is offered until a site ticks it, so installing
				// this version changes no existing booking form.
				'enabled' => array(),
			),
			'shabbat' => array(
				'count' => 3,
				'mode'  => 'diaspora', // 'diaspora' or 'israel'.
			),
			'woocommerce' => array(
				'product_id' => 311, // "Shabbat Reservation" — the single product every booking is added against.
			),
			'branches' => array(
				'tbilisi' => 'Tbilisi',
				'batumi'  => 'Batumi',
			),
			// One admin-notification address per branch. Empty means
			// "use the WooCommerce default recipient" — see
			// includes/class-order-emails.php.
			'branch_emails' => array(
				'tbilisi' => '',
				'batumi'  => '',
			),
			'texts'   => array(
				'step1_title'                   => 'Choose a Shabbat',
				'step2_title'                   => 'Choose a Branch',
				'step3_title'                   => 'Meal Selection',
				'step4_title'                   => 'Diners',
				'step5_title'                   => 'Identification Details',
				'step6_title'                   => 'Summary',
				'continue_button'               => 'Next',
				'back_button'                   => 'Back',
				'submit_button'                 => 'Confirm Booking',
				'adult_label'                   => 'Adults',
				'child_label'                   => 'Children',
				'total_label'                   => 'Total',
				'selected_label'                => '✓ Selected',
				'select_label'                  => 'Select',
				'first_name_label'               => 'First Name',
				'last_name_label'                => 'Last Name',
				'email_label'                    => 'Email',
				'phone_label'                    => 'Phone',
				'summary_shabbat_label'          => 'Shabbat',
				'summary_branch_label'           => 'Branch',
				'summary_meals_label'            => 'Meals',
				'payment_placeholder_text'       => 'Payment integration is coming soon. Submit your details and our team will confirm payment with you directly.',
				'validation_missing_shabbat'    => 'Please select a Shabbat.',
				'validation_missing_branch'     => 'Please select a branch.',
				'validation_missing_meal'       => 'Please select at least one meal.',
				'validation_missing_guests'     => 'Please add at least one diner for each selected meal.',
				'validation_missing_first_name' => 'First name is required.',
				'validation_missing_last_name'  => 'Last name is required.',
				'validation_invalid_email'      => 'Please enter a valid email address.',
				'validation_missing_phone'      => 'Phone number is required.',
				'validation_invalid_phone'      => 'Please enter a valid phone number.',
			),
		);
	}

	/**
	 * Central settings reader. Always returns a complete array — any
	 * key missing from the saved option (fresh install, or an older
	 * version of the option) falls back to get_settings_defaults().
	 *
	 * Memoized for the duration of the request: a single page render
	 * (shortcode + asset localization) reads settings several times,
	 * and get_option() on an autoloaded option is cheap but not free.
	 *
	 * @return array
	 */
	public static function get_settings() {
		if ( null !== self::$settings_cache ) {
			return self::$settings_cache;
		}

		$saved    = get_option( self::OPTION_NAME, array() );
		$defaults = self::get_settings_defaults();

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = array_replace_recursive( $defaults, $saved );
		$settings = apply_filters( 'epa_booking_engine_settings', $settings );

		self::$settings_cache = $settings;

		return $settings;
	}

	/**
	 * Drops the in-memory settings cache. Called after a save so a
	 * single request that both saves and re-reads settings (e.g. the
	 * Settings API's redirect-free flow, or tests) sees fresh values.
	 */
	public static function clear_settings_cache() {
		self::$settings_cache = null;
	}

	/**
	 * Pricing derived from settings, limited to enabled meals only.
	 * Kept as its own method (rather than reading settings everywhere)
	 * so the filter below stays a stable public extension point.
	 *
	 * @return array
	 */
	/**
	 * Translates a value that came out of the settings.
	 *
	 * Settings are database values, so gettext's extractor never sees
	 * them and no .pot ever lists them. The shipped defaults are
	 * nevertheless in the catalogue, put there deliberately, so a site
	 * running them unchanged shows Hebrew.
	 *
	 * translate() rather than __() because the argument is a variable:
	 * __() with a variable is the thing linters warn about, and this is
	 * the function the warning points you to.
	 *
	 * A site whose admin has rewritten the text has no catalogue entry
	 * for it, so it comes back untouched - which is what they asked for
	 * by writing it.
	 */
	public static function translate_setting( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		return translate( $value, 'epa-booking-engine' );
	}

	/**
	 * The front-end copy, translated.
	 *
	 * get_settings() deliberately keeps returning the raw stored values:
	 * the settings screen has to show what is actually saved, or editing
	 * a field would mean overwriting Hebrew with Hebrew and losing the
	 * English original the catalogue is keyed on.
	 */
	public static function get_texts() {
		$texts = self::get_settings()['texts'];

		foreach ( $texts as $key => $value ) {
			$texts[ $key ] = self::translate_setting( $value );
		}

		return $texts;
	}

	public static function get_pricing( $iso_date = '' ) {
		$settings = self::get_settings();
		$meals    = array();

		/*
		 * With no date, every meal carries both price sets: that is the
		 * shape booking.js needs, because the guest can switch between a
		 * Shabbat and a festival without another request. With a date,
		 * the correct set is already resolved - that is the shape the
		 * server prices and labels an actual booking from.
		 */
		$is_holiday = '' !== $iso_date && EPA_Booking_Engine_Holidays::is_holiday( $iso_date );

		foreach ( $settings['meals'] as $meal_key => $meal ) {
			if ( empty( $meal['enabled'] ) ) {
				continue;
			}

			$holiday = self::holiday_prices( $meal );

			$meals[ $meal_key ] = array(
				'label'   => self::translate_setting( $is_holiday ? $holiday['label'] : $meal['title'] ),
				'adult'   => $is_holiday ? $holiday['adult'] : (float) $meal['adult_price'],
				'child'   => $is_holiday ? $holiday['child'] : (float) $meal['child_price'],
				'image'   => self::get_meal_image( $meal ),
				'holiday' => $holiday,
			);
		}

		$pricing = array(
			'currency' => $settings['general']['currency'],
			'meals'    => $meals,
		);

		return apply_filters( 'epa_booking_engine_pricing', $pricing );
	}

	/**
	 * The "Adults: X · Children: Y" line for a meal.
	 *
	 * Lives here because two places render it - the meal cards in
	 * class-shortcodes.php and the copy booking.js swaps in when a
	 * festival is chosen. They built it separately and drifted: the
	 * server's string went through TranslatePress, which put the
	 * currency before the number as Hebrew does, while the JavaScript
	 * rebuilt it from raw values with the symbol after. Clicking a date
	 * visibly flipped the price around.
	 */
	public static function price_line( $adult, $child, $texts, $currency ) {
		return sprintf(
			/* translators: 1: adult label, 2: adult price, 3: currency, 4: child label, 5: child price */
			'%1$s: %2$s%3$s · %4$s: %5$s%3$s',
			$texts['adult_label'],
			$adult,
			$currency,
			$texts['child_label'],
			$child
		);
	}

	/**
	 * A meal's festival label and prices.
	 *
	 * An empty price field falls back to the Shabbat price rather than
	 * to zero. Ticking a festival without touching the price fields is
	 * the common case, and it should charge the normal rate - not give
	 * the meal away.
	 */
	private static function holiday_prices( $meal ) {
		$adult = isset( $meal['holiday_adult_price'] ) ? $meal['holiday_adult_price'] : '';
		$child = isset( $meal['holiday_child_price'] ) ? $meal['holiday_child_price'] : '';
		$label = isset( $meal['holiday_title'] ) ? trim( (string) $meal['holiday_title'] ) : '';

		return array(
			'label' => self::translate_setting( '' !== $label ? $label : $meal['title'] ),
			'adult' => '' === $adult ? (float) $meal['adult_price'] : (float) $adult,
			'child' => '' === $child ? (float) $meal['child_price'] : (float) $child,
		);
	}

	/**
	 * The summary image for a meal, as a URL.
	 *
	 * Resolved here rather than in booking.js so the front end never
	 * has to know about attachment IDs. Returns an empty string when
	 * no image is set, or when the attachment has since been deleted
	 * from the media library - the summary simply renders without a
	 * picture instead of a broken one.
	 */
	private static function get_meal_image( $meal ) {
		$attachment_id = isset( $meal['image_id'] ) ? (int) $meal['image_id'] : 0;

		if ( $attachment_id < 1 ) {
			return '';
		}

		$src = wp_get_attachment_image_src( $attachment_id, 'medium_large' );

		return $src ? $src[0] : '';
	}

	/**
	 * How many upcoming Shabbatot to offer in Step 1.
	 *
	 * @return int
	 */
	public static function get_upcoming_shabbatot_count() {
		$settings = self::get_settings();
		$count    = max( 1, min( 10, (int) $settings['shabbat']['count'] ) );

		return apply_filters( 'epa_booking_engine_upcoming_shabbatot_count', $count );
	}

	/**
	 * 'diaspora' or 'israel' — controls the Hebcal `i` parameter.
	 *
	 * @return string
	 */
	public static function get_shabbat_mode() {
		$settings = self::get_settings();
		return 'israel' === $settings['shabbat']['mode'] ? 'israel' : 'diaspora';
	}

	/**
	 * The WooCommerce product every booking is added to the cart
	 * against. A single generic product by design — price is always
	 * overridden per booking, never read from the product itself.
	 *
	 * @return int
	 */
	public static function get_woocommerce_product_id() {
		$settings = self::get_settings();
		return (int) $settings['woocommerce']['product_id'];
	}

	/**
	 * Branch key => label map (e.g. 'tbilisi' => 'Tbilisi'). Step 2 of
	 * the booking form offers exactly these choices; the REST endpoint
	 * accepts only keys present here.
	 *
	 * @return array
	 */
	public static function get_branches() {
		$settings = self::get_settings();
		return apply_filters( 'epa_booking_engine_branches', $settings['branches'] );
	}

	public static function activate() {
		// Ensure the CPT exists before the rewrite rules are flushed.
		EPA_Booking_Engine_Plugin::instance()->register_booking_post_type();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}
}
