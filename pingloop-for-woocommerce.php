<?php
/**
 * Plugin Name:       PingLoop for WooCommerce
 * Plugin URI:        https://lynxtech.org/pingloop/
 * Description:       Connects WooCommerce to PingLoop (WhatsApp order messaging). Collects courier + tracking when an order is dispatched, shows WhatsApp status on orders, and lets staff resend the dispatch message.
 * Version:           2.4.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Lynx Tech
 * Author URI:        https://lynxtech.org/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pingloop-for-woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   10.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PINGLOOP_WC_VERSION', '2.4.0' );
define( 'PINGLOOP_WC_FILE', __FILE__ );
define( 'PINGLOOP_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'PINGLOOP_WC_URL', plugin_dir_url( __FILE__ ) );

// This plugin works with High-Performance Order Storage (and legacy storage).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PINGLOOP_WC_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', 'pingloop_wc_boot' );

function pingloop_wc_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'PingLoop for WooCommerce needs WooCommerce to be active.', 'pingloop-for-woocommerce' ) . '</p></div>';
			}
		);
		return;
	}

	require_once PINGLOOP_WC_DIR . 'includes/class-settings.php';
	require_once PINGLOOP_WC_DIR . 'includes/class-admin-page.php';
	require_once PINGLOOP_WC_DIR . 'includes/class-order.php';
	require_once PINGLOOP_WC_DIR . 'includes/class-checkout.php';
	require_once PINGLOOP_WC_DIR . 'includes/class-sync.php';

	// The old single-file "PingLoop WhatsApp Status" plugin shows the same
	// column and box. If it is still active, let it keep doing that and ask
	// the admin to deactivate it (this plugin replaces it).
	$legacy = function_exists( 'pingloop_wa_get_status' );
	if ( $legacy && is_admin() ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'PingLoop for WooCommerce replaces the older "PingLoop WhatsApp Status" plugin. Please deactivate the old one so the WhatsApp column and box are not duplicated.', 'pingloop-for-woocommerce' ) . '</p></div>';
			}
		);
	}

	PingLoop_WC_Admin_Page::init();
	PingLoop_WC_Order::init( $legacy );
	PingLoop_WC_Checkout::init();
	PingLoop_WC_Sync::init();
}
