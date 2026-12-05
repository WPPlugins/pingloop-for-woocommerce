<?php
/**
 * Order screen: dispatch details box, popup, saving, the "no details, no
 * dispatch" guard, the WhatsApp column, and the Resend button.
 *
 * Meta keys written on the order (no leading underscore on purpose: the
 * WooCommerce REST API and webhooks hide keys that start with "_", and
 * PingLoop reads these through them):
 *   pingloop_courier   courier name
 *   pingloop_tracking  what the customer message shows: the CN or a link
 *   pingloop_method    cn | link
 *   pingloop_cn        the CN (when entered)
 *   pingloop_url       a pasted link (couriers without a link base)
 * PingLoop writes back: pingloop_wa_status/_updated (order confirmation
 * reply) and pingloop_dispatch_status/_updated (dispatch message sent).
 *
 * @package PingLoop_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PingLoop_WC_Order {

	/** @var bool Old standalone plugin is active and owns the column/box. */
	private static $legacy = false;

	public static function init( $legacy ) {
		self::$legacy = (bool) $legacy;

		add_action( 'add_meta_boxes', array( __CLASS__, 'register_metabox' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save' ), 30 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'guard' ), 5, 4 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_pingloop_wc_resend', array( __CLASS__, 'ajax_resend' ) );

		if ( ! self::$legacy ) {
			// Legacy (posts) orders screen and the HPOS orders screen.
			add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_column' ), 20 );
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_column' ), 20 );
			add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		}
	}

	/* ───────── helpers ───────── */

	private static function order_screen_id() {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		return $hpos ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	}

	private static function badge( $status ) {
		$map = array(
			'confirmed' => array( __( 'Confirmed', 'pingloop-for-woocommerce' ), '#1e7e34', '#d4edda' ),
			'cancelled' => array( __( 'Cancelled', 'pingloop-for-woocommerce' ), '#a71d2a', '#f8d7da' ),
			'awaiting'  => array( __( 'Awaiting Reply', 'pingloop-for-woocommerce' ), '#7a5c00', '#fff3cd' ),
		);
		if ( ! isset( $map[ $status ] ) ) {
			return '<span style="color:#999">&ndash;</span>';
		}
		return sprintf(
			'<span style="display:inline-block;padding:3px 9px;border-radius:4px;font-weight:600;line-height:1.5;color:%1$s;background:%2$s">%3$s</span>',
			esc_attr( $map[ $status ][1] ),
			esc_attr( $map[ $status ][2] ),
			esc_html( $map[ $status ][0] )
		);
	}

	private static function fmt_time( $iso ) {
		$ts = $iso ? strtotime( $iso ) : false;
		return $ts ? wp_date( 'j M Y, g:i a', $ts ) : '';
	}

	/* ───────── orders list column ───────── */

	public static function add_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new['pingloop_wa'] = __( 'WhatsApp', 'pingloop-for-woocommerce' );
			}
		}
		if ( ! isset( $new['pingloop_wa'] ) ) {
			$new['pingloop_wa'] = __( 'WhatsApp', 'pingloop-for-woocommerce' );
		}
		return $new;
	}

	public static function render_column( $column, $order_or_id ) {
		if ( 'pingloop_wa' !== $column ) {
			return;
		}
		$order = is_object( $order_or_id ) ? $order_or_id : wc_get_order( $order_or_id );
		if ( ! $order ) {
			return;
		}
		echo wp_kses_post( self::badge( (string) $order->get_meta( 'pingloop_wa_status', true ) ) );

		if ( 'sent' === $order->get_meta( 'pingloop_dispatch_status', true ) ) {
			echo '<br><small style="color:#1e7e34">' . esc_html__( 'Dispatch sent', 'pingloop-for-woocommerce' ) . '</small>';
		} elseif ( 'scheduled' === $order->get_meta( 'pingloop_dispatch_status', true ) ) {
			echo '<br><small style="color:#b26200">' . esc_html__( 'Dispatch scheduled', 'pingloop-for-woocommerce' ) . '</small>';
		} elseif ( $order->get_meta( 'pingloop_tracking', true ) ) {
			echo '<br><small style="color:#646970">' . esc_html__( 'Tracking saved', 'pingloop-for-woocommerce' ) . '</small>';
		}
	}

	/* ───────── order page box ───────── */

	public static function register_metabox() {
		add_meta_box(
			'pingloop_wc_box',
			__( 'WhatsApp / PingLoop', 'pingloop-for-woocommerce' ),
			array( __CLASS__, 'render_metabox' ),
			self::order_screen_id(),
			'side',
			'high'
		);
	}

	public static function render_metabox( $post_or_order ) {
		$order = ( $post_or_order instanceof WP_Post ) ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order ) {
			return;
		}
		$courier  = (string) $order->get_meta( 'pingloop_courier', true );
		$tracking = (string) $order->get_meta( 'pingloop_tracking', true );
		$method   = (string) $order->get_meta( 'pingloop_method', true );
		$cn       = (string) $order->get_meta( 'pingloop_cn', true );
		$url      = (string) $order->get_meta( 'pingloop_url', true );
		$sent     = 'sent' === $order->get_meta( 'pingloop_dispatch_status', true );
		$sent_at  = self::fmt_time( (string) $order->get_meta( 'pingloop_dispatch_updated', true ) );
		$status   = (string) $order->get_meta( 'pingloop_dispatch_status', true );
		$send_at  = (string) $order->get_meta( 'pingloop_send_at', true );
		$due_at   = (string) $order->get_meta( 'pingloop_dispatch_at', true );
		$send_when = '' !== $send_at ? self::fmt_time( $send_at ) : '';
		$scheduled = ( 'scheduled' === $status && '' !== $due_at );

		wp_nonce_field( 'pingloop_order_save', 'pingloop_order_nonce' );
		?>
		<input type="hidden" name="pingloop_courier" value="<?php echo esc_attr( $courier ); ?>">
		<input type="hidden" name="pingloop_method" value="<?php echo esc_attr( $method ); ?>">
		<input type="hidden" name="pingloop_cn" value="<?php echo esc_attr( $cn ); ?>">
		<input type="hidden" name="pingloop_url" value="<?php echo esc_attr( $url ); ?>">
		<input type="hidden" name="pingloop_send_at" value="<?php echo esc_attr( $send_at ); ?>" data-display="<?php echo esc_attr( $send_when ); ?>">

		<?php if ( ! self::$legacy ) : ?>
			<p style="margin:0 0 8px"><strong><?php esc_html_e( 'Order confirmation:', 'pingloop-for-woocommerce' ); ?></strong>
				<?php echo wp_kses_post( self::badge( (string) $order->get_meta( 'pingloop_wa_status', true ) ) ); ?></p>
		<?php endif; ?>

		<p style="margin:0 0 4px"><strong><?php esc_html_e( 'Courier:', 'pingloop-for-woocommerce' ); ?></strong>
			<span id="pl-sum-courier"><?php echo '' !== $courier ? esc_html( $courier ) : '&ndash;'; ?></span></p>
		<p style="margin:0 0 8px;word-break:break-all"><strong><?php esc_html_e( 'Tracking:', 'pingloop-for-woocommerce' ); ?></strong>
			<span id="pl-sum-tracking"><?php echo '' !== $tracking ? esc_html( $tracking ) : '&ndash;'; ?></span></p>
		<p style="margin:0 0 10px"><strong><?php esc_html_e( 'Dispatch message:', 'pingloop-for-woocommerce' ); ?></strong>
			<?php
			if ( $sent ) {
				echo '<span style="color:#1e7e34">' . esc_html__( 'Sent', 'pingloop-for-woocommerce' ) . '</span>';
				if ( $sent_at ) {
					echo '<br><span class="description">' . esc_html( $sent_at ) . '</span>';
				}
			} elseif ( $scheduled ) {
				echo '<span style="color:#b26200">' . esc_html__( 'Scheduled', 'pingloop-for-woocommerce' ) . '</span><br><span class="description">' . esc_html( self::fmt_time( $due_at ) ) . '</span>';
			} else {
				echo '<span style="color:#646970">' . esc_html__( 'Not sent yet', 'pingloop-for-woocommerce' ) . '</span>';
			}
			?>
		</p>
		<p style="margin:0">
			<button type="button" class="button" id="pl-edit"><?php esc_html_e( 'Edit courier details', 'pingloop-for-woocommerce' ); ?></button>
			<button type="button" class="button<?php echo $sent ? '' : ' button-primary'; ?>" id="pl-resend" data-sent="<?php echo $sent ? '1' : '0'; ?>" data-order="<?php echo esc_attr( (string) $order->get_id() ); ?>"><?php echo $sent ? esc_html__( 'Resend dispatch message', 'pingloop-for-woocommerce' ) : esc_html__( 'Send now', 'pingloop-for-woocommerce' ); ?></button>
		</p>
		<p class="description" style="margin:8px 0 0"><?php echo $sent ? esc_html__( 'Changed a detail? Click Update first, then Resend.', 'pingloop-for-woocommerce' ) : esc_html__( 'Sends the WhatsApp message immediately and cancels the scheduled time.', 'pingloop-for-woocommerce' ); ?></p>
		<p id="pl-resend-result" role="status" style="margin:6px 0 0"></p>
		<?php
	}

	/* ───────── scripts ───────── */

	public static function enqueue( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$is_legacy_edit = ( 'shop_order' === $screen->id && 'post' === $screen->base );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action        = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$is_hpos_edit  = ( 'woocommerce_page_wc-orders' === $screen->id && in_array( $action, array( 'edit', 'new' ), true ) );
		if ( ! $is_legacy_edit && ! $is_hpos_edit ) {
			return;
		}

		$s = PingLoop_WC_Settings::all();
		wp_enqueue_style( 'pingloop-wc-order', PINGLOOP_WC_URL . 'assets/admin-order.css', array(), PINGLOOP_WC_VERSION );
		wp_enqueue_script( 'pingloop-wc-order', PINGLOOP_WC_URL . 'assets/admin-order.js', array(), PINGLOOP_WC_VERSION, true );
		wp_localize_script(
			'pingloop-wc-order',
			'pingloopWC',
			array(
				'requireDetails' => true,
				'captureStatus'  => $s['capture_status'],
				'methodMode'     => $s['method_mode'],
				'couriers'       => PingLoop_WC_Settings::couriers(),
				'defaultDelay'   => 8,
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'resendNonce'    => wp_create_nonce( 'pingloop_wc_resend' ),
				'i18n'           => array(
					'title'      => __( 'Dispatch details', 'pingloop-for-woocommerce' ),
					'courier'    => __( 'Courier', 'pingloop-for-woocommerce' ),
					'choose'     => __( 'Select a courier…', 'pingloop-for-woocommerce' ),
					'viaCn'      => __( 'Tracking number', 'pingloop-for-woocommerce' ),
					'viaLink'    => __( 'Tracking link', 'pingloop-for-woocommerce' ),
					'cnLabel'    => __( 'Tracking number (CN)', 'pingloop-for-woocommerce' ),
					'urlLabel'   => __( 'Full tracking link', 'pingloop-for-woocommerce' ),
					'linkPrefix' => __( 'Link:', 'pingloop-for-woocommerce' ),
					'save'       => __( 'Save details', 'pingloop-for-woocommerce' ),
					'saveGo'     => __( 'Save and dispatch', 'pingloop-for-woocommerce' ),
					'cancel'     => __( 'Cancel', 'pingloop-for-woocommerce' ),
					'errCourier' => __( 'Please choose a courier.', 'pingloop-for-woocommerce' ),
					'errCn'      => __( 'Enter the tracking number (letters, digits and dashes, 4-40 characters).', 'pingloop-for-woocommerce' ),
					'errUrl'     => __( 'Paste the full tracking link, starting with https://', 'pingloop-for-woocommerce' ),
					'confirm'    => __( 'Send the dispatch message to the customer again?', 'pingloop-for-woocommerce' ),
					'sending'    => __( 'Sending…', 'pingloop-for-woocommerce' ),
					'netError'   => __( 'Could not reach the server. Try again.', 'pingloop-for-woocommerce' ),
					'sendTitle'  => __( 'Send the WhatsApp message to the customer', 'pingloop-for-woocommerce' ),
					'sendNow'    => __( 'Now', 'pingloop-for-woocommerce' ),
					/* translators: %d: hours */
					'inHours'    => __( 'In %d hours', 'pingloop-for-woocommerce' ),
					'chooseTime' => __( 'Pick a time', 'pingloop-for-woocommerce' ),
					'sendShort'  => __( 'Send:', 'pingloop-for-woocommerce' ),
					'confirmNow' => __( 'Send the dispatch message to the customer now?', 'pingloop-for-woocommerce' ),
					/* translators: %s: date and time */
					'keepTime'   => __( 'Keep the scheduled time (%s)', 'pingloop-for-woocommerce' ),
					'errTime'    => __( 'Choose a time in the future, within the next 7 days.', 'pingloop-for-woocommerce' ),
				),
			)
		);
	}

	/* ───────── saving ───────── */

	public static function save( $order_id ) {
		if ( ! isset( $_POST['pingloop_order_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pingloop_order_nonce'] ) ), 'pingloop_order_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_order', $order_id ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$courier = isset( $_POST['pingloop_courier'] ) ? sanitize_text_field( wp_unslash( $_POST['pingloop_courier'] ) ) : '';
		$method  = isset( $_POST['pingloop_method'] ) ? sanitize_key( wp_unslash( $_POST['pingloop_method'] ) ) : '';
		$cn      = isset( $_POST['pingloop_cn'] ) ? sanitize_text_field( wp_unslash( $_POST['pingloop_cn'] ) ) : '';
		$url     = isset( $_POST['pingloop_url'] ) ? esc_url_raw( wp_unslash( $_POST['pingloop_url'] ), array( 'http', 'https' ) ) : '';

		// When the customer message goes out (set in the popup). Stored as UTC; blank = unchanged.
		$send_raw = isset( $_POST['pingloop_send_at'] ) ? sanitize_text_field( wp_unslash( $_POST['pingloop_send_at'] ) ) : '';
		$send_ts  = '' !== $send_raw ? strtotime( $send_raw ) : false;
		if ( false !== $send_ts && $send_ts > 0 ) {
			$order->update_meta_data( 'pingloop_send_at', gmdate( 'Y-m-d\TH:i:s\Z', $send_ts ) );
			$order->save_meta_data();
		}

		// Everything blank = nothing entered; leave existing details alone.
		if ( '' === $courier && '' === $cn && '' === $url ) {
			return;
		}

		list( $value, $error ) = PingLoop_WC_Settings::build_tracking( $courier, $method, $cn, $url );
		if ( '' !== $error ) {
			set_transient( 'pingloop_wc_err_' . get_current_user_id(), $error, 60 );
			return;
		}

		$order->update_meta_data( 'pingloop_courier', $courier );
		$order->update_meta_data( 'pingloop_tracking', $value );
		$order->update_meta_data( 'pingloop_method', $method );
		$order->update_meta_data( 'pingloop_cn', $cn );
		$order->update_meta_data( 'pingloop_url', $url );
		$order->save_meta_data();
	}

	/**
	 * No courier details, no dispatch: if staff move an order to the
	 * "ask at" status by a route that skipped the popup (bulk action, quick
	 * button), put it back and say why. Admin screens only.
	 */
	public static function guard( $order_id, $from, $to, $order ) {
		$s = PingLoop_WC_Settings::all();
		if ( '' === $s['capture_status'] ) {
			return;
		}
		if ( 'wc-' . $to !== $s['capture_status'] || ! is_admin() || wp_doing_cron() ) {
			return;
		}
		if ( $order->get_meta( 'pingloop_courier', true ) && $order->get_meta( 'pingloop_tracking', true ) ) {
			return;
		}
		$order->update_status(
			$from,
			__( 'Dispatch blocked: courier and tracking details are required. Open the order, set the courier and tracking, then change the status.', 'pingloop-for-woocommerce' ) . ' '
		);
		set_transient( 'pingloop_wc_blocked_' . get_current_user_id(), 1, 60 );
	}

	public static function notices() {
		$uid = get_current_user_id();
		if ( get_transient( 'pingloop_wc_blocked_' . $uid ) ) {
			delete_transient( 'pingloop_wc_blocked_' . $uid );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Order was not dispatched: open it and enter the courier and tracking details first.', 'pingloop-for-woocommerce' ) . '</p></div>';
		}
		$err = get_transient( 'pingloop_wc_err_' . $uid );
		if ( $err ) {
			delete_transient( 'pingloop_wc_err_' . $uid );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $err ) . '</p></div>';
		}
	}

	/* ───────── resend ───────── */

	public static function ajax_resend() {
		check_ajax_referer( 'pingloop_wc_resend', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'pingloop-for-woocommerce' ) ), 403 );
		}
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$s        = PingLoop_WC_Settings::all();
		if ( ! $order_id || '' === $s['url'] || '' === $s['secret'] ) {
			wp_send_json_error( array( 'message' => __( 'Add the PingLoop webhook URL and secret under WooCommerce > PingLoop first.', 'pingloop-for-woocommerce' ) ) );
		}

		$body = wp_json_encode( array( 'order_id' => $order_id ) );
		$sig  = base64_encode( hash_hmac( 'sha256', $body, $s['secret'], true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$resp = wp_remote_post(
			$s['url'] . '/resend',
			array(
				'timeout' => 25,
				'headers' => array(
					'Content-Type'         => 'application/json',
					'X-PingLoop-Signature' => $sig,
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $resp ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not reach PingLoop.', 'pingloop-for-woocommerce' ) ) );
		}
		$code = wp_remote_retrieve_response_code( $resp );
		if ( 401 === $code ) {
			wp_send_json_error( array( 'message' => __( 'PingLoop rejected the request: check the webhook secret.', 'pingloop-for-woocommerce' ) ) );
		}
		$data   = json_decode( wp_remote_retrieve_body( $resp ), true );
		$result = is_array( $data ) && isset( $data['result'] ) ? $data['result'] : 'error';

		$messages = array(
			'sent'          => __( 'Dispatch message sent.', 'pingloop-for-woocommerce' ),
			'no_tracking'   => __( 'Not sent: courier and tracking are not saved on this order yet.', 'pingloop-for-woocommerce' ),
			'no_phone'      => __( 'Not sent: this order has no phone number.', 'pingloop-for-woocommerce' ),
			'order_not_found' => __( 'PingLoop could not read this order. Check the REST keys saved in PingLoop.', 'pingloop-for-woocommerce' ),
			'failed'        => __( 'WhatsApp refused the message. See PingLoop for the reason.', 'pingloop-for-woocommerce' ),
		);
		$message = isset( $messages[ $result ] ) ? $messages[ $result ] : __( 'PingLoop could not send the message.', 'pingloop-for-woocommerce' );
		if ( 'sent' === $result ) {
			wp_send_json_success( array( 'message' => $message ) );
		}
		wp_send_json_error( array( 'message' => $message ) );
	}
}
