<?php
/**
 * Registers and conditionally enqueues the plugin's CSS/JS.
 * Assets only load on pages/posts that actually contain the shortcode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Assets {

	const HANDLE            = 'epa-booking-engine';
	const INTL_TEL_HANDLE   = 'epa-booking-engine-intl-tel-input';

	/** @var EPA_Booking_Engine_Assets|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	/**
	 * Only enqueue when the current singular post/page contains our
	 * shortcode. Avoids loading the booking assets site-wide.
	 */
	public function maybe_enqueue() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();

		if ( ! $post || ! has_shortcode( $post->post_content, 'epa_booking_engine' ) ) {
			return;
		}

		// Self-hosted (not CDN), so the phone field never depends on a
		// third-party service being reachable at runtime.
		wp_enqueue_style(
			self::INTL_TEL_HANDLE,
			EPA_BOOKING_ENGINE_URL . 'assets/vendor/intl-tel-input/css/intlTelInput.min.css',
			array(),
			'18.5.3'
		);

		wp_enqueue_script(
			self::INTL_TEL_HANDLE,
			EPA_BOOKING_ENGINE_URL . 'assets/vendor/intl-tel-input/js/intlTelInput.min.js',
			array(),
			'18.5.3',
			true
		);

		wp_enqueue_style(
			self::HANDLE,
			EPA_BOOKING_ENGINE_URL . 'assets/css/booking.css',
			array( self::INTL_TEL_HANDLE ),
			EPA_BOOKING_ENGINE_VERSION
		);

		wp_enqueue_script(
			self::HANDLE,
			EPA_BOOKING_ENGINE_URL . 'assets/js/booking.js',
			array( self::INTL_TEL_HANDLE ),
			EPA_BOOKING_ENGINE_VERSION,
			true
		);

		wp_localize_script( self::HANDLE, 'EPA_BOOKING_ENGINE', $this->get_localized_config() );
	}

	/**
	 * Data passed from PHP to JS. Everything business-relevant (prices,
	 * copy, Diaspora/Israel mode, how many Shabbatot to show) comes
	 * from EPA_Booking_Engine_Plugin::get_settings() — nothing here is
	 * hardcoded, so the admin settings page fully controls the front-end.
	 *
	 * @return array
	 */
	private function get_localized_config() {
		$settings = EPA_Booking_Engine_Plugin::get_settings();
		$texts    = $settings['texts'];
		$pricing  = $this->translate_meal_labels( EPA_Booking_Engine_Plugin::get_pricing() );
		$pricing  = $this->add_price_lines( $pricing, $texts );

		return array(
			'settings' => array(
				'currency'              => $settings['general']['currency'],
				'formTitle'             => EPA_Booking_Engine_Plugin::translate_setting( $settings['general']['form_title'] ),
				'shabbatMode'           => EPA_Booking_Engine_Plugin::get_shabbat_mode(),
				'upcomingCount'         => EPA_Booking_Engine_Plugin::get_upcoming_shabbatot_count(),
				'hebcalEndpoint'        => 'https://www.hebcal.com/hebcal',
				'hebcalLocale'          => $this->hebcal_locale(),
				'holidaySlugs'          => EPA_Booking_Engine_Holidays::enabled_slugs(),
				// How far ahead a festival is offered. Shabbatot are
				// capped by count, but people book Rosh Hashana months
				// out, so festivals get a window instead.
				'holidayMonths'         => (int) apply_filters( 'epa_booking_engine_holiday_months', 6 ),
				'phoneDefaultCountry'   => 'ge',
				'phoneUtilsScriptUrl'   => EPA_BOOKING_ENGINE_URL . 'assets/vendor/intl-tel-input/js/utils.js',
			),
			'pricing'  => $pricing,
			'restUrl'  => esc_url_raw( rest_url( EPA_Booking_Engine_Rest::ROUTE_NAMESPACE . '/submit' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			/*
			 * Only text actually read by booking.js lives here. Step
			 * titles, button labels, etc. are rendered server-side into
			 * the markup by class-shortcodes.php — duplicating them here
			 * would just be dead payload.
			 */
			'i18n'     => $this->translate_runtime_strings( array(
				'selectedButton'    => $texts['selected_label'],
				'selectButton'      => $texts['select_label'],
				'adultLabel'        => $texts['adult_label'],
				'childLabel'        => $texts['child_label'],
				'shabbatFallback'   => __( 'Shabbat', 'epa-booking-engine' ),
				'selectShabbat'     => $texts['validation_missing_shabbat'],
				'selectBranch'      => $texts['validation_missing_branch'],
				'selectMeal'        => $texts['validation_missing_meal'],
				'atLeastOneDiner'   => $texts['validation_missing_guests'],
				'firstNameRequired' => $texts['validation_missing_first_name'],
				'lastNameRequired'  => $texts['validation_missing_last_name'],
				'emailInvalid'      => $texts['validation_invalid_email'],
				'phoneRequired'     => $texts['validation_missing_phone'],
				'phoneInvalid'      => $texts['validation_invalid_phone'],
				'loadingShabbatot'   => __( 'Loading available Shabbatot…', 'epa-booking-engine' ),
				'loadShabbatotError' => __( 'Could not load Shabbat dates. Please refresh the page.', 'epa-booking-engine' ),
				'submitSuccess'      => EPA_Booking_Engine_Plugin::translate_setting( $settings['general']['success_message'] ),
				'submitError'        => EPA_Booking_Engine_Plugin::translate_setting( $settings['general']['error_message'] ),
				/* Multi-date booking (1.6.0). */
				'addDate'            => __( 'Add another date', 'epa-booking-engine' ),
				'addDateHint'        => __( 'Booking for more than one date? Choose the first one now — you can add the rest at the end.', 'epa-booking-engine' ),
				'editDate'           => __( 'Edit', 'epa-booking-engine' ),
				'removeDate'         => __( 'Remove', 'epa-booking-engine' ),
				'maxDatesReached'    => __( 'You can book up to 4 dates in one order. For more, please contact the restaurant.', 'epa-booking-engine' ),
				'dateAlreadyChosen'  => __( 'Already in your booking', 'epa-booking-engine' ),
				'branchShared'       => __( 'The branch applies to all the dates in this booking. Changing it here changes it for all of them.', 'epa-booking-engine' ),
			) ),
			'maxDates' => 4,
		);
	}

	/**
	 * Every string booking.js writes into the page at runtime.
	 *
	 * The widget renders two ways. Step markup - meal cards, step
	 * titles, button labels - is printed by PHP, so TranslatePress
	 * rewrites it along with the rest of the page HTML. The summary
	 * line, the image captions and every validation message are built
	 * in JavaScript from wp_localize_script data, which reaches the
	 * browser as a JSON blob that TranslatePress never looks at. The
	 * result was a Hebrew page whose step 3 read "סעודת ליל שבת" and
	 * whose summary read "Friday Night Dinner: Adults: 4".
	 *
	 * The server is the last point that still knows which language the
	 * request is for, so the translation has to happen here. Guarded by
	 * function_exists: with no TranslatePress installed the strings
	 * pass through untouched and the plugin behaves as it always did.
	 */
	private function translate_runtime_strings( array $strings ) {
		if ( ! function_exists( 'trp_translate' ) ) {
			return $strings;
		}

		foreach ( $strings as $key => $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$strings[ $key ] = $this->translate_runtime_string( $value );
			}
		}

		return $strings;
	}

	/**
	 * trp_translate() returns the string wrapped in a
	 * <span data-no-translation> marker. booking.js assigns these with
	 * textContent, so without stripping it the markup would be printed
	 * literally on screen.
	 */
	private function translate_runtime_string( $string ) {
		if ( ! function_exists( 'trp_translate' ) || '' === $string ) {
			return $string;
		}

		return wp_strip_all_tags( trp_translate( $string ) );
	}

	/**
	 * Ready-made price lines for booking.js.
	 *
	 * The browser must not assemble these itself: the assembled string
	 * is what TranslatePress holds a translation for, and Hebrew wants
	 * the currency before the number. Building it from parts in the
	 * browser produced a line that flipped the moment a date was
	 * clicked. Formatted and translated here, the browser only ever
	 * inserts a finished string.
	 */
	private function add_price_lines( $pricing, $texts ) {
		foreach ( $pricing['meals'] as $meal_key => $meal ) {
			$pricing['meals'][ $meal_key ]['priceLine'] = $this->translate_runtime_string(
				EPA_Booking_Engine_Plugin::price_line( $meal['adult'], $meal['child'], $texts, $pricing['currency'] )
			);

			if ( isset( $meal['holiday'] ) ) {
				$pricing['meals'][ $meal_key ]['holiday']['priceLine'] = $this->translate_runtime_string(
					EPA_Booking_Engine_Plugin::price_line( $meal['holiday']['adult'], $meal['holiday']['child'], $texts, $pricing['currency'] )
				);
				$pricing['meals'][ $meal_key ]['holiday']['label'] = $this->translate_runtime_string( $meal['holiday']['label'] );
			}
		}

		return $pricing;
	}

	private function translate_meal_labels( $pricing ) {
		if ( empty( $pricing['meals'] ) ) {
			return $pricing;
		}

		foreach ( $pricing['meals'] as $meal_key => $meal ) {
			if ( ! empty( $meal['label'] ) ) {
				$pricing['meals'][ $meal_key ]['label'] = $this->translate_runtime_string( $meal['label'] );
			}
		}

		return $pricing;
	}


	/**
	 * Which language Hebcal should return parasha names in.
	 *
	 * Hebcal publishes the Hebrew names itself, so the right move is to
	 * ask it for them rather than to translate its English output. Its
	 * default is a transliteration - "Parashat Ha'azinu" - which no
	 * dictionary would ever hold an entry for, and which would have had
	 * to be re-added by hand for every parasha, every year.
	 *
	 * he-x-NoNikud rather than plain he: the vowelled form renders
	 * unevenly across fonts and is heavier than a booking form needs.
	 *
	 * Reads $TRP_LANGUAGE first because that is what TranslatePress
	 * sets for the request; determine_locale() is the fallback for a
	 * site running without it.
	 */
	private function hebcal_locale() {
		global $TRP_LANGUAGE;

		$locale = ! empty( $TRP_LANGUAGE )
			? $TRP_LANGUAGE
			: ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );

		return 0 === strpos( $locale, 'he' ) ? 'he-x-NoNikud' : 's';
	}

}
