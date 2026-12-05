<?php
/**
 * Sends the "send the dispatch message when an order reaches ..." choice to
 * PingLoop whenever settings are saved, and adds the optional "Dispatched"
 * order status.
 *
 * @package PingLoop_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PingLoop_WC_Sync {

	const NOTICE = 'pingloop_wc_sync_notice';

	public static function init() {
		add_action( 'update_option_' . PingLoop_WC_Settings::OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
		add_action( 'add_option_' . PingLoop_WC_Settings::OPTION, array( __CLASS__, 'on_add' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'register_dispatched_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_dispatched_to_list' ) );
	}

	/* ───────── optional Dispatched status ───────── */

	public static function register_dispatched_status() {
		if ( 'yes' !== PingLoop_WC_Settings::get( 'add_dispatched' ) ) {
			return;
		}
		register_post_status(
			'wc-dispatched',
			array(
				'label'                     => _x( 'Dispatched', 'Order status', 'pingloop-for-woocommerce' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders. */
				'label_count'               => _n_noop( 'Dispatched <span class="count">(%s)</span>', 'Dispatched <span class="count">(%s)</span>', 'pingloop-for-woocommerce' ),
			)
		);
	}

	public static function add_dispatched_to_list( $statuses ) {
		if ( 'yes' !== PingLoop_WC_Settings::get( 'add_dispatched' ) || isset( $statuses['wc-dispatched'] ) ) {
			return $statuses;
		}
		$out = array();
		foreach ( $statuses as $slug => $label ) {
			$out[ $slug ] = $label;
			if ( 'wc-processing' === $slug ) {
				$out['wc-dispatched'] = _x( 'Dispatched', 'Order status', 'pingloop-for-woocommerce' );
			}
		}
		if ( ! isset( $out['wc-dispatched'] ) ) {
			$out['wc-dispatched'] = _x( 'Dispatched', 'Order status', 'pingloop-for-woocommerce' );
		}
		return $out;
	}

	/* ───────── sync to PingLoop ───────── */

	public static function on_add( $option, $value ) {
		self::push( is_array( $value ) ? $value : array() );
	}

	public static function on_update( $old, $new ) {
		self::push( is_array( $new ) ? $new : array() );
	}

	/**
	 * Posts the choice to PingLoop and remembers the outcome for the notice.
	 *
	 * @param array $s Saved settings.
	 */
	public static function push( $s ) {
		$s = array_merge( PingLoop_WC_Settings::defaults(), $s );
		if ( '' === $s['notify_status'] ) {
			return; // Nothing chosen yet.
		}
		if ( '' === $s['url'] || '' === $s['secret'] ) {
			self::set_notice( 'warn', __( 'Saved here, but not sent to PingLoop yet: add the webhook URL and secret above, then save again.', 'pingloop-for-woocommerce' ) );
			return;
		}
		$body = wp_json_encode( array( 'notify_status' => $s['notify_status'] ) );
		$sig  = base64_encode( hash_hmac( 'sha256', $body, $s['secret'], true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$resp = wp_remote_post(
			$s['url'] . '/settings',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'         => 'application/json',
					'X-PingLoop-Signature' => $sig,
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $resp ) ) {
			self::set_notice( 'error', __( 'Saved here, but PingLoop could not be reached, so the dispatch timing there has not changed. Save again to retry.', 'pingloop-for-woocommerce' ) );
			return;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( 200 === $code ) {
			self::set_notice( 'ok', __( 'Dispatch timing saved to PingLoop.', 'pingloop-for-woocommerce' ) );
		} elseif ( 401 === $code ) {
			self::set_notice( 'error', __( 'PingLoop rejected the request: the webhook secret does not match.', 'pingloop-for-woocommerce' ) );
		} elseif ( 404 === $code ) {
			self::set_notice( 'error', __( 'PingLoop does not know this webhook URL. Check it, then save again.', 'pingloop-for-woocommerce' ) );
		} else {
			self::set_notice( 'error', __( 'PingLoop could not save the dispatch timing. Save again, or contact support.', 'pingloop-for-woocommerce' ) );
		}
	}

	private static function set_notice( $type, $message ) {
		set_transient( self::NOTICE, array( 'type' => $type, 'message' => $message ), 120 );
	}

	/** Shows (once) the result of the last sync on the settings page. */
	public static function render_notice() {
		$n = get_transient( self::NOTICE );
		if ( ! is_array( $n ) ) {
			return;
		}
		delete_transient( self::NOTICE );
		$class = 'ok' === $n['type'] ? 'notice-success' : ( 'warn' === $n['type'] ? 'notice-warning' : 'notice-error' );
		echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( $n['message'] ) . '</p></div>';
	}
}
