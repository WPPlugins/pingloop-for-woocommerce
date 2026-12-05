<?php
/**
 * Settings storage, sanitising, and the courier / tracking-value rules.
 *
 * @package PingLoop_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PingLoop_WC_Settings {

	const OPTION = 'pingloop_wc_settings';

	/** Default settings. */
	public static function defaults() {
		return array(
			'url'              => '',
			'secret'           => '',
			'require_details'  => 'yes',
			'capture_status'   => '',
			'method_mode'      => 'both', // both | cn | link.
			'couriers'         => "PostEx | https://postex.pk/tracking?cn=\nTCS | https://www.tcsexpress.com/track/\nLeopards | https://pk.leopardscourier.com/shipment_tracking_view?cn_number=\nM&P\nTrax\nBlueEx\nCall Courier",
			'phone_validation' => 'off', // off | block.
			'notify_status'    => '',    // '' (not chosen) | status slug | none.
			'add_dispatched'   => 'no',  // yes = add a "Dispatched" order status.
		);
	}

	/** All settings merged over defaults. */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : '';
	}

	/**
	 * Courier list parsed from the settings text: one per line, "Name" or
	 * "Name | link base" (the CN is added after the base).
	 *
	 * @return array[] Each: array( 'name' => string, 'base' => string ).
	 */
	public static function couriers() {
		$out   = array();
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get( 'couriers' ) );
		foreach ( $lines as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' === $parts[0] ) {
				continue;
			}
			$out[] = array(
				'name' => $parts[0],
				'base' => isset( $parts[1] ) ? $parts[1] : '',
			);
		}
		return $out;
	}

	public static function courier_by_name( $name ) {
		foreach ( self::couriers() as $c ) {
			if ( $c['name'] === $name ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Turns what the agent entered into the value stored for the customer
	 * message: the CN itself, or a full tracking link.
	 *
	 * @return array array( value, error ) - error is '' when fine.
	 */
	public static function build_tracking( $courier_name, $method, $cn, $url ) {
		$courier = self::courier_by_name( $courier_name );
		if ( ! $courier ) {
			return array( '', __( 'Please choose a courier from the list.', 'pingloop-for-woocommerce' ) );
		}
		$mode = self::get( 'method_mode' );
		if ( 'cn' === $mode ) {
			$method = 'cn';
		} elseif ( 'link' === $mode ) {
			$method = 'link';
		}
		if ( 'cn' !== $method && 'link' !== $method ) {
			return array( '', __( 'Please choose tracking number or link.', 'pingloop-for-woocommerce' ) );
		}

		$cn_ok = (bool) preg_match( '/^[A-Za-z0-9\-]{4,40}$/', $cn );

		if ( 'cn' === $method ) {
			if ( ! $cn_ok ) {
				return array( '', __( 'Enter the tracking number (letters, digits and dashes only).', 'pingloop-for-woocommerce' ) );
			}
			return array( $cn, '' );
		}

		// Link method: the courier's link base plus the CN, or a pasted link.
		if ( '' !== $courier['base'] ) {
			if ( ! $cn_ok ) {
				return array( '', __( 'Enter the tracking number to complete the link.', 'pingloop-for-woocommerce' ) );
			}
			return array( $courier['base'] . rawurlencode( $cn ), '' );
		}
		$clean = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		if ( '' === $clean ) {
			return array( '', __( 'Paste the full tracking link (starting with https://).', 'pingloop-for-woocommerce' ) );
		}
		return array( $clean, '' );
	}


	/**
	 * Calling code (digits only) for a WooCommerce country code, or '' if unknown.
	 */
	public static function calling_code( $country ) {
		if ( ! function_exists( 'WC' ) || ! WC()->countries || '' === (string) $country ) {
			return '';
		}
		$code = WC()->countries->get_country_calling_code( $country );
		if ( is_array( $code ) ) {
			$code = reset( $code );
		}
		return preg_replace( '/\D/', '', (string) $code );
	}

	/**
	 * Worldwide phone clean-up. Returns digits-only international number
	 * (no +), or '' when it cannot be a real number.
	 *
	 * @param string $raw     What the customer typed.
	 * @param string $country Billing country code (e.g. PK), used for numbers typed without a country code.
	 */
	public static function normalize_phone( $raw, $country = '' ) {
		$raw  = trim( (string) $raw );
		$d    = preg_replace( '/\D/', '', $raw );
		if ( '' === $d ) {
			return '';
		}
		$cc   = self::calling_code( $country );
		$plus = ( 0 === strpos( $raw, '+' ) );

		if ( 0 === strpos( $d, '00' ) ) {
			$d = substr( $d, 2 );                       // 0044... -> 44...
		} elseif ( $plus ) {
			// Already international.
		} elseif ( '' !== $cc ) {
			if ( '0' === $d[0] ) {
				$d = $cc . substr( $d, 1 );             // 0300... -> 92300...
			} elseif ( 0 !== strpos( $d, $cc ) ) {
				$d = $cc . $d;                          // 300... -> 92300...
			}
			// else: already starts with the country code.
		}
		// "+92 (0)300..." style stray trunk zero after the country code.
		if ( '' !== $cc && 0 === strpos( $d, $cc . '0' ) ) {
			$d = $cc . substr( $d, strlen( $cc ) + 1 );
		}
		return $d;
	}

	/** True when the normalised number is plausible (E.164 length; Pakistan mobiles strict). */
	public static function is_valid_phone( $intl ) {
		if ( ! preg_match( '/^[1-9]\d{7,14}$/', (string) $intl ) ) {
			return false;
		}
		if ( 0 === strpos( $intl, '92' ) ) {
			return (bool) preg_match( '/^923\d{9}$/', $intl );
		}
		return true;
	}

	/**
	 * Pakistan-friendly phone clean-up (same rules as PingLoop's server):
	 * 0300 1234567 / 0092300... / 300 1234567 -> 923001234567.
	 */
	public static function to_intl_phone( $raw, $cc = '92' ) {
		$d = preg_replace( '/\D/', '', (string) $raw );
		if ( '' === $d ) {
			return '';
		}
		if ( 0 === strpos( $d, '00' ) ) {
			$d = substr( $d, 2 );
		} elseif ( '0' === $d[0] ) {
			$d = $cc . substr( $d, 1 );
		} elseif ( '92' === $cc && 10 === strlen( $d ) && '3' === $d[0] ) {
			$d = '92' . $d;
		}
		if ( 0 === strpos( $d, $cc . '0' ) ) {
			$d = $cc . substr( $d, strlen( $cc ) + 1 );
		}
		return $d;
	}

	/** Sanitise callback for the settings form. */
	public static function sanitize( $in ) {
		$old = self::all();
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();

		// Connection.
		$url = isset( $in['url'] ) ? esc_url_raw( trim( $in['url'] ), array( 'https' ) ) : '';
		if ( isset( $in['url'] ) && '' !== trim( $in['url'] ) && '' === $url ) {
			add_settings_error( 'pingloop_wc', 'pl_url', __( 'The PingLoop webhook URL must start with https://.', 'pingloop-for-woocommerce' ) );
			$url = $old['url'];
		}
		$out['url'] = untrailingslashit( $url );

		$secret        = isset( $in['secret'] ) ? sanitize_text_field( $in['secret'] ) : '';
		$out['secret'] = '' !== $secret ? $secret : $old['secret']; // Blank = keep the saved one.

		// Dispatch details.
		$statuses              = array_keys( wc_get_order_statuses() );
		$status                = isset( $in['capture_status'] ) ? sanitize_text_field( $in['capture_status'] ) : '';
		$out['capture_status'] = in_array( $status, $statuses, true ) ? $status : '';

		$mode               = isset( $in['method_mode'] ) ? sanitize_text_field( $in['method_mode'] ) : 'both';
		$out['method_mode'] = in_array( $mode, array( 'both', 'cn', 'link' ), true ) ? $mode : 'both';

		// Couriers: "Name" or "Name | https://link-base".
		$lines = preg_split( '/\r\n|\r|\n/', isset( $in['couriers'] ) ? (string) $in['couriers'] : '' );
		$seen  = array();
		$clean = array();
		foreach ( array_slice( $lines, 0, 40 ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$name  = sanitize_text_field( $parts[0] );
			if ( '' === $name || isset( $seen[ strtolower( $name ) ] ) ) {
				continue;
			}
			$seen[ strtolower( $name ) ] = true;
			$base                        = isset( $parts[1] ) ? esc_url_raw( $parts[1], array( 'https', 'http' ) ) : '';
			$clean[]                     = '' !== $base ? $name . ' | ' . $base : $name;
		}
		$out['couriers'] = implode( "\n", $clean );

		// One status does both jobs: the popup opens when an order is moved to it, and PingLoop
		// messages the customer (after the chosen delay) for orders that reach it. Synced on save.
		$out['notify_status']   = 0 === strpos( $out['capture_status'], 'wc-' ) ? substr( $out['capture_status'], 3 ) : $out['capture_status'];
		$out['require_details'] = 'yes';

		$out['add_dispatched'] = ( isset( $in['add_dispatched'] ) && 'yes' === $in['add_dispatched'] ) ? 'yes' : 'no';

		// Checkout.
		$pv                     = isset( $in['phone_validation'] ) ? sanitize_text_field( $in['phone_validation'] ) : 'off';
		$out['phone_validation'] = in_array( $pv, array( 'off', 'block' ), true ) ? $pv : 'off';

		return $out;
	}
}
