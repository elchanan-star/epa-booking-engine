<?php
/**
 * Plugin Name: EPA Booking Engine
 * Plugin URI: https://epa-productions.com
 * Description: Generic booking engine for Shabbat meals, workshops, hotels, events and more. First implementation: Shabbat meal reservations for a Tbilisi restaurant.
 * Version: 1.6.0
 * Author: EPA Productions
 * Text Domain: epa-booking-engine
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'EPA_BOOKING_ENGINE_VERSION', '1.6.0' );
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
