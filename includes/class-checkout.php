<?php
/**
 * Checkout: optional mobile-number check for customers of any country, and
 * saving a clean international number for WhatsApp.
 *
 * The number is read together with the billing country, so a customer in
 * Pakistan can use a local number (0300 1234567) or an overseas number
 * (+44 7911 123456), and a customer anywhere else is checked the same way.
 *
 * Works with the classic checkout (the [woocommerce_checkout] shortcode).
 *
 * @package PingLoop_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PingLoop_WC_Checkout {

	public static function init() {
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_phone' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_phone' ), 10, 2 );
	}

	public static function validate_phone( $data, $errors ) {
		if ( 'block' !== PingLoop_WC_Settings::get( 'phone_validation' ) ) {
			return;
		}
		$country = isset( $data['billing_country'] ) ? (string) $data['billing_country'] : '';
		$phone   = isset( $data['billing_phone'] ) ? (string) $data['billing_phone'] : '';
		$intl    = PingLoop_WC_Settings::normalize_phone( $phone, $country );
		if ( ! PingLoop_WC_Settings::is_valid_phone( $intl ) ) {
			$errors->add(
				'pingloop_phone',
				__( 'Please enter a valid mobile number so we can send your order updates on WhatsApp. For a number from another country, start with + and the country code, for example +44 7911 123456.', 'pingloop-for-woocommerce' )
			);
		}
	}

	/** Keeps the cleaned number on the order so PingLoop sends to the right one. */
	public static function save_phone( $order, $data ) {
		$country = isset( $data['billing_country'] ) ? (string) $data['billing_country'] : '';
		$phone   = isset( $data['billing_phone'] ) ? (string) $data['billing_phone'] : '';
		$intl    = PingLoop_WC_Settings::normalize_phone( $phone, $country );
		if ( PingLoop_WC_Settings::is_valid_phone( $intl ) ) {
			$order->update_meta_data( 'pingloop_wa_phone', $intl );
		}
	}
}
