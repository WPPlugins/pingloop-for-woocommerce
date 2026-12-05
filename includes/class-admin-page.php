<?php
/**
 * Settings page: WooCommerce -> PingLoop.
 *
 * @package PingLoop_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PingLoop_WC_Admin_Page {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_pingloop_create_webhooks', array( __CLASS__, 'create_webhooks' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PINGLOOP_WC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'PingLoop', 'pingloop-for-woocommerce' ),
			__( 'PingLoop', 'pingloop-for-woocommerce' ),
			'manage_woocommerce',
			'pingloop-wc',
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			'pingloop_wc',
			PingLoop_WC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'PingLoop_WC_Settings', 'sanitize' ),
				'default'           => PingLoop_WC_Settings::defaults(),
			)
		);
	}

	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=pingloop-wc' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'pingloop-for-woocommerce' ) . '</a>' );
		return $links;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s    = PingLoop_WC_Settings::all();
		$name = PingLoop_WC_Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'PingLoop for WooCommerce', 'pingloop-for-woocommerce' ); ?></h1>
			<?php settings_errors( 'pingloop_wc' ); ?>
			<?php PingLoop_WC_Sync::render_notice(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'pingloop_wc' ); ?>

				<h2><?php esc_html_e( 'Connection', 'pingloop-for-woocommerce' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Only needed for the "Resend dispatch message" button. Use the same Delivery URL and Secret as the WooCommerce webhook that sends orders to PingLoop (WooCommerce > Settings > Advanced > Webhooks).', 'pingloop-for-woocommerce' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="pl-url"><?php esc_html_e( 'PingLoop webhook URL', 'pingloop-for-woocommerce' ); ?></label></th>
						<td><input type="url" id="pl-url" class="regular-text" name="<?php echo esc_attr( $name ); ?>[url]" value="<?php echo esc_attr( $s['url'] ); ?>" placeholder="https://your-store.pingloop.example/woo-webhook/your-store"></td>
					</tr>
					<tr>
						<th scope="row"><label for="pl-secret"><?php esc_html_e( 'Webhook secret', 'pingloop-for-woocommerce' ); ?></label></th>
						<td>
							<input type="password" id="pl-secret" class="regular-text" name="<?php echo esc_attr( $name ); ?>[secret]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $s['secret'] ? esc_attr__( 'Saved - leave blank to keep', 'pingloop-for-woocommerce' ) : ''; ?>">
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Dispatch details', 'pingloop-for-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="pl-status"><?php esc_html_e( 'Dispatched status', 'pingloop-for-woocommerce' ); ?></label></th>
						<td>
							<select id="pl-status" name="<?php echo esc_attr( $name ); ?>[capture_status]">
								<option value=""><?php esc_html_e( '- choose -', 'pingloop-for-woocommerce' ); ?></option>
								<?php foreach ( wc_get_order_statuses() as $slug => $label ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $s['capture_status'], $slug ); ?>><?php echo esc_html( $label . ' (' . $slug . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'When an order is moved to this status, staff are asked for the courier, tracking and when to message the customer. The WhatsApp dispatch message is sent by PingLoop at the chosen time. Saved to your PingLoop account when you press Save.', 'pingloop-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Extra order status', 'pingloop-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[add_dispatched]" value="yes" <?php checked( $s['add_dispatched'], 'yes' ); ?>> <?php esc_html_e( 'Add a "Dispatched" order status to this store', 'pingloop-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'Leave off if your store already has its own dispatched status. After turning it on and saving, it appears in the lists on this page and in the order status dropdown.', 'pingloop-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pl-mode"><?php esc_html_e( 'Tracking input', 'pingloop-for-woocommerce' ); ?></label></th>
						<td>
							<select id="pl-mode" name="<?php echo esc_attr( $name ); ?>[method_mode]">
								<option value="both" <?php selected( $s['method_mode'], 'both' ); ?>><?php esc_html_e( 'Agent chooses: tracking number or link', 'pingloop-for-woocommerce' ); ?></option>
								<option value="cn" <?php selected( $s['method_mode'], 'cn' ); ?>><?php esc_html_e( 'Tracking number only', 'pingloop-for-woocommerce' ); ?></option>
								<option value="link" <?php selected( $s['method_mode'], 'link' ); ?>><?php esc_html_e( 'Tracking link only', 'pingloop-for-woocommerce' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pl-couriers"><?php esc_html_e( 'Couriers', 'pingloop-for-woocommerce' ); ?></label></th>
						<td>
							<textarea id="pl-couriers" class="large-text code" rows="9" name="<?php echo esc_attr( $name ); ?>[couriers]"><?php echo esc_textarea( $s['couriers'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One courier per line. To let staff build a tracking link from just the number, add the link start after a | , for example:', 'pingloop-for-woocommerce' ); ?><br><code>PostEx | https://postex.pk/tracking?cn=</code><br><?php esc_html_e( 'The tracking number is added to the end. Couriers without a link start can still use a pasted full link, or just the number.', 'pingloop-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Checkout', 'pingloop-for-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="pl-phone"><?php esc_html_e( 'Mobile number check', 'pingloop-for-woocommerce' ); ?></label></th>
						<td>
							<select id="pl-phone" name="<?php echo esc_attr( $name ); ?>[phone_validation]">
								<option value="off" <?php selected( $s['phone_validation'], 'off' ); ?>><?php esc_html_e( 'Off', 'pingloop-for-woocommerce' ); ?></option>
								<option value="block" <?php selected( $s['phone_validation'], 'block' ); ?>><?php esc_html_e( 'Require a valid mobile number (any country)', 'pingloop-for-woocommerce' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'When on, the number is checked against the billing country before the order can be placed. Local numbers (0300 1234567) and international ones (+44 7911 123456) are both accepted, so customers living abroad or visiting can use their usual WhatsApp number.', 'pingloop-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Webhooks', 'pingloop-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Save the URL and secret above first, then press this button. It creates the "Order created" and "Order updated" webhooks in WooCommerce for you, using the same URL and secret, so you do not have to enter them a second time. Webhooks that already exist are left alone.', 'pingloop-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pingloop_create_webhooks">
				<?php wp_nonce_field( 'pingloop_create_webhooks' ); ?>
				<?php submit_button( __( 'Create webhooks for me', 'pingloop-for-woocommerce' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Creates the order.created and order.updated webhooks from the saved URL and secret. */
	public static function create_webhooks() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'pingloop-for-woocommerce' ) );
		}
		check_admin_referer( 'pingloop_create_webhooks' );

		$s      = PingLoop_WC_Settings::all();
		$url    = isset( $s['url'] ) ? trim( $s['url'] ) : '';
		$secret = isset( $s['secret'] ) ? $s['secret'] : '';
		$type   = 'error';

		if ( '' === $url || '' === $secret || ! class_exists( 'WC_Webhook' ) ) {
			$msg = __( 'Save the PingLoop webhook URL and secret first, then try again.', 'pingloop-for-woocommerce' );
		} else {
			$made    = array();
			$skipped = array();
			foreach ( array( 'order.created' => 'Order created', 'order.updated' => 'Order updated' ) as $topic => $label ) {
				$exists = false;
				$ds     = WC_Data_Store::load( 'webhook' );
				foreach ( (array) $ds->search_webhooks( array( 'limit' => 200 ) ) as $id ) {
					$w = wc_get_webhook( $id );
					if ( $w && $w->get_topic() === $topic && $w->get_delivery_url() === $url ) {
						$exists = true;
						break;
					}
				}
				if ( $exists ) {
					$skipped[] = $label;
					continue;
				}
				$w = new WC_Webhook();
				$w->set_name( 'PingLoop - ' . $label );
				$w->set_user_id( get_current_user_id() );
				$w->set_status( 'active' );
				$w->set_topic( $topic );
				$w->set_delivery_url( $url );
				$w->set_secret( $secret );
				$w->set_api_version( 'wp_api_v3' );
				$w->save();
				$made[] = $label;
			}
			$type = 'ok';
			$msg  = sprintf(
				/* translators: 1: created webhooks, 2: skipped webhooks */
				__( 'Webhooks created: %1$s. Already existed: %2$s.', 'pingloop-for-woocommerce' ),
				$made ? implode( ', ', $made ) : __( 'none', 'pingloop-for-woocommerce' ),
				$skipped ? implode( ', ', $skipped ) : __( 'none', 'pingloop-for-woocommerce' )
			);
		}

		set_transient( PingLoop_WC_Sync::NOTICE, array( 'type' => $type, 'message' => $msg ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=pingloop-wc' ) );
		exit;
	}
}
