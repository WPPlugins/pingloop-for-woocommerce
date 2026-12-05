<?php
/**
 * Removes the plugin's own settings when it is deleted from WordPress.
 * Order data (courier / tracking saved on orders) is deliberately kept.
 *
 * @package PingLoop_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'pingloop_wc_settings' );
