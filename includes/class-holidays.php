<?php
/**
 * Which dates are festivals, decided on the server.
 *
 * The browser already asks Hebcal what to call a date so it can label
 * the options. The server cannot reuse that answer: class-rest.php
 * recomputes the total itself and never trusts a client-sent price, and
 * festival meals are priced separately from Shabbat ones. If the server
 * took the browser's word for "this is a festival", anyone could book
 * Seder night at the Shabbat rate by editing one field in the request.
 *
 * So this asks Hebcal independently. The answer for a whole year is a
 * few dozen dates that change only once a year, so it is cached - one
 * request per year per mode, not one per booking.
 *
 * @package EPA_Booking_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Holidays {

	/**
	 * Cache lifetime. The Jewish calendar for a given civil year does
	 * not change, so this only exists so a year rolls over without
	 * anyone having to clear anything.
	 */
	const CACHE_TTL = MONTH_IN_SECONDS;

	/**
	 * The festivals a site can offer bookings for.
	 *
	 * Keys are Hebcal's own slugs, taken from the `link` field of its
	 * API response - stable across years and languages, unlike the
	 * title, which carries the Hebrew year ("Rosh Hashana 5787") and is
	 * translated. Both days of Rosh Hashana share the rosh-hashana
	 * slug, which is why ticking it enables both.
	 *
	 * Yom Kippur is deliberately absent. It is a fast: its meals fall
	 * before the day begins and after it ends, so the evening/day pair
	 * this plugin books does not describe it. Offering it here would
	 * sell two meals that do not exist.
	 */
	public static function supported() {
		return array(
			'rosh-hashana'   => __( 'Rosh Hashana', 'epa-booking-engine' ),
			'sukkot'         => __( 'Sukkot', 'epa-booking-engine' ),
			'shmini-atzeret' => __( 'Shmini Atzeret', 'epa-booking-engine' ),
			'simchat-torah'  => __( 'Simchat Torah', 'epa-booking-engine' ),
			'pesach'         => __( 'Pesach', 'epa-booking-engine' ),
			'shavuot'        => __( 'Shavuot', 'epa-booking-engine' ),
		);
	}

	/**
	 * Slugs the site has ticked in the settings screen.
	 */
	public static function enabled_slugs() {
		$settings = EPA_Booking_Engine_Plugin::get_settings();
		$enabled  = isset( $settings['holidays']['enabled'] ) ? (array) $settings['holidays']['enabled'] : array();

		return array_values( array_intersect( $enabled, array_keys( self::supported() ) ) );
	}

	/**
	 * Every yom tov date in a civil year, as iso date => slug.
	 *
	 * Only days Hebcal marks `yomtov` are returned: that flag excludes
	 * the eves and the intermediate days of Sukkot and Pesach, which is
	 * exactly the "festival days only" list this plugin offers.
	 */
	public static function calendar( $year ) {
		$year = (int) $year;
		$mode = EPA_Booking_Engine_Plugin::get_shabbat_mode();
		$key  = 'epa_be_yomtov_' . $year . '_' . $mode;

		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url = add_query_arg(
			array(
				'cfg'  => 'json',
				'v'    => 1,
				'year' => $year,
				'i'    => 'israel' === $mode ? 'on' : 'off',
				'maj'  => 'on',
				'min'  => 'off',
				'mod'  => 'off',
				'nx'   => 'off',
				's'    => 'off',
			),
			'https://www.hebcal.com/hebcal'
		);

		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			/*
			 * Deliberately not cached. A failed lookup must not freeze
			 * "no festivals" in place for a month - the next booking
			 * should try again. Callers treat an empty calendar as
			 * "not a festival", which prices at the Shabbat rate: the
			 * safe direction to fail, since it never overcharges.
			 */
			return array();
		}

		$data  = json_decode( wp_remote_retrieve_body( $response ), true );
		$dates = array();

		foreach ( (array) ( isset( $data['items'] ) ? $data['items'] : array() ) as $item ) {
			if ( empty( $item['yomtov'] ) || empty( $item['date'] ) || empty( $item['link'] ) ) {
				continue;
			}

			$slug = self::slug_from_link( $item['link'] );

			if ( '' !== $slug ) {
				$dates[ $item['date'] ] = $slug;
			}
		}

		set_transient( $key, $dates, self::CACHE_TTL );

		return $dates;
	}

	/**
	 * Hebcal links look like https://hebcal.com/h/pesach-2026?us=js - the
	 * slug is everything before the trailing civil year.
	 */
	private static function slug_from_link( $link ) {
		if ( ! preg_match( '#/h/([a-z0-9\-]+?)-\d{4}(?:$|[/?])#', (string) $link, $matches ) ) {
			return '';
		}

		return $matches[1];
	}

	/**
	 * The festival slug for a date, or an empty string.
	 *
	 * Returns a slug only when the site has actually enabled that
	 * festival, so an unticked festival prices and reads exactly as it
	 * did before this feature existed.
	 *
	 * @param string $iso_date Y-m-d.
	 */
	public static function slug_for_date( $iso_date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $iso_date ) ) {
			return '';
		}

		$calendar = self::calendar( substr( $iso_date, 0, 4 ) );

		if ( empty( $calendar[ $iso_date ] ) ) {
			return '';
		}

		$slug = $calendar[ $iso_date ];

		return in_array( $slug, self::enabled_slugs(), true ) ? $slug : '';
	}

	/**
	 * Whether a date should be priced and labelled as a festival.
	 *
	 * @param string $iso_date Y-m-d.
	 */
	public static function is_holiday( $iso_date ) {
		return '' !== self::slug_for_date( $iso_date );
	}
}
