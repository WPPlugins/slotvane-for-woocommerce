<?php
/*
Plugin Name: WPC Slotvane - Delivery Date & Time Slots for WooCommerce
Plugin URI: https://wpclever.net/
Description: Let customers choose a delivery date and time slot at WooCommerce checkout, with capacity limits and conditional rules.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: slotvane-for-woocommerce
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.1.0
Requires at least: 5.9
WC requires at least: 7.0
WC tested up to: 11.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCDT_VERSION' ) && define( 'WPCDT_VERSION', '1.1.0' );
! defined( 'WPCDT_FILE' ) && define( 'WPCDT_FILE', __FILE__ );
! defined( 'WPCDT_URI' ) && define( 'WPCDT_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCDT_DIR' ) && define( 'WPCDT_DIR', plugin_dir_path( __FILE__ ) );

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
        'file'    => __FILE__,
        'version' => WPCDT_VERSION,
        'prefix'  => 'wpcdt',
] );

if ( ! function_exists( 'wpcdt_init' ) ) {
	add_action( 'plugins_loaded', 'wpcdt_init', 11 );

	function wpcdt_init() {
		// Verify WooCommerce is active and meets minimum version
		if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '7.0', '>=' ) ) {
			add_action( 'admin_notices', 'wpcdt_notice_wc' );

			return null;
		}

		// Load helper first (utilities used by other classes)
		require_once WPCDT_DIR . 'includes/class-wpcdt-helper.php';

		// Load calendar engine
		require_once WPCDT_DIR . 'includes/class-wpcdt-calendar.php';

		// Load slots manager
		require_once WPCDT_DIR . 'includes/class-wpcdt-slots.php';

		// Load capacity manager
		require_once WPCDT_DIR . 'includes/class-wpcdt-capacity.php';

		// Load admin/backend
		require_once WPCDT_DIR . 'includes/class-wpcdt-admin.php';

		// Load frontend
		require_once WPCDT_DIR . 'includes/class-wpcdt-frontend.php';

		// Load order management
		require_once WPCDT_DIR . 'includes/class-wpcdt-order.php';

		// Load email notifications
		require_once WPCDT_DIR . 'includes/class-wpcdt-emails.php';

		// Load customer rescheduling portal
		require_once WPCDT_DIR . 'includes/class-wpcdt-reschedule.php';

		// Bootstrap all singletons
		Wpcdt_Helper::instance();
		Wpcdt_Calendar::instance();
		Wpcdt_Slots::instance();
		Wpcdt_Capacity::instance();
		Wpcdt_Admin::instance();
		Wpcdt_Frontend::instance();
		Wpcdt_Order::instance();
		Wpcdt_Emails::instance();
		Wpcdt_Reschedule::instance();
	}
}

if ( ! function_exists( 'wpcdt_notice_wc' ) ) {
	function wpcdt_notice_wc() {
		?>
		<div class="error">
			<p><strong>WPC Slotvane - Delivery Date & Time Slots for WooCommerce</strong> requires WooCommerce version 7.0 or greater.</p>
		</div>
		<?php
	}
}
