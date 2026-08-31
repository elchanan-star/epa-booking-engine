<?php
/**
 * Plugin Name: EPA Booking Engine
 * Plugin URI: https://epa-productions.com
 * Description: Generic booking engine for Shabbat meals, workshops, hotels, events and more. First implementation: Shabbat meal reservations for a Tbilisi restaurant.
 * Version: 1.7.0
 * Author: EPA Productions
 * Text Domain: epa-booking-engine
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'EPA_BOOKING_ENGINE_VERSION', '1.7.0' );
define( 'EPA_BOOKING_ENGINE_FILE', __FILE__ );
define( 'EPA_BOOKING_ENGINE_PATH', plugin_dir_path( __FILE__ ) );
define( 'EPA_BOOKING_ENGINE_URL', plugin_dir_url( __FILE__ ) );

require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-plugin.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-holidays.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-admin.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-assets.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-shortcodes.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-rest.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-woocommerce.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-checkout-controller.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-order-sections.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-order-emails.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/class-booking-repository.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/admin/class-booking-admin.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/admin/class-booking-columns.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/admin/class-booking-metaboxes.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/admin/class-booking-search.php';
require_once EPA_BOOKING_ENGINE_PATH . 'includes/admin/class-booking-filters.php';

/**
 * Updates straight from the public GitHub repository.
 *
 * The site checks the repo's latest release and offers the update on
 * the Plugins screen like any other. That replaces uploading a ZIP by
 * hand to every site running this plugin - the step that, being
 * manual, was the one most likely not to happen.
 *
 * enableReleaseAssets() is not optional. Without it the checker
 * downloads GitHub's generated source archive, whose top folder is
 * named after the tag - installing that renames the plugin directory
 * and WordPress loses track of the plugin. With it, the ZIP attached
 * to the release is used, and that one has the right folder name.
 *
 * The repo is public on purpose: a private one would mean an access
 * token living on every client site, and a client site is exactly the
 * place a token cannot be protected.
 */
/**
 * Loads the Hebrew translation.
 *
 * The site this was built for runs in en_US with TranslatePress adding
 * Hebrew, and TranslatePress switches WordPress's own locale to he_IL
 * on a Hebrew page - so __() resolves through this catalogue with no
 * further wiring.
 *
 * It is a real translation file rather than more rows in the
 * TranslatePress dictionary because TranslatePress only ever sees
 * rendered HTML. A REST error returned as JSON, a wp_die() page and
 * the body of an order email are none of those, and they are exactly
 * where a booking that went wrong has to explain itself. A catalogue
 * also travels with the plugin instead of living in one site's tables.
 */
function epa_booking_engine_load_textdomain() {
	load_plugin_textdomain(
		'epa-booking-engine',
		false,
		dirname( plugin_basename( EPA_BOOKING_ENGINE_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'epa_booking_engine_load_textdomain' );

function epa_booking_engine_updates() {
	$loader = EPA_BOOKING_ENGINE_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';

	if ( ! file_exists( $loader ) ) {
		return; // Running from a checkout without the library — updates simply stay manual.
	}

	require_once $loader;

	$factory = 'YahnisElsts\PluginUpdateChecker\v5\PucFactory';

	if ( ! class_exists( $factory ) ) {
		return;
	}

	$checker = $factory::buildUpdateChecker(
		'https://github.com/elchanan-star/epa-booking-engine/',
		EPA_BOOKING_ENGINE_FILE,
		'epa-booking-engine'
	);

	$api = $checker->getVcsApi();

	if ( $api ) {
		$api->enableReleaseAssets();
	}
}
add_action( 'init', 'epa_booking_engine_updates' );

/**
 * Boots the plugin. Kept outside the class so activation/deactivation
 * hooks below can reference the same singleton without side effects.
 */
function epa_booking_engine() {
	return EPA_Booking_Engine_Plugin::instance();
}

add_action( 'plugins_loaded', 'epa_booking_engine' );

register_activation_hook( __FILE__, array( 'EPA_Booking_Engine_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'EPA_Booking_Engine_Plugin', 'deactivate' ) );

/**
 * Declares High-Performance Order Storage (HPOS) compatibility. This
 * plugin only ever touches orders through wc_get_order()/WC_Order CRUD
 * (see includes/class-woocommerce.php), never $wpdb against the posts
 * table, so it is safe under HPOS. No-ops harmlessly if WooCommerce is
 * not active or is old enough not to have FeaturesUtil.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', EPA_BOOKING_ENGINE_FILE, true );
		}
	}
);
