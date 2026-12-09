<?php
/**
 * Custom Payment Gateways for WooCommerce - Functions
 *
 * @version 1.0.0
 * @since   1.0.0
 * @author  Imaginate Solutions
 * @package cpgw
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'alg_wc_custom_payment_gateways_get_order_statuses' ) ) {
	/**
	 * Get Woo Order Statuses.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	function alg_wc_custom_payment_gateways_get_order_statuses() {
		$result   = array();
		$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		foreach ( $statuses as $status => $status_name ) {
			$result[ substr( $status, 3 ) ] = $statuses[ $status ];
		}
		return $result;
	}
}

/**
 * Sanitize a checkout field for storage as plain text.
 *
 * @param string $input     Field title or value.
 * @param bool   $multiline Whether to preserve line breaks.
 * @return string
 */
function alg_wc_custom_payment_gateways_sanitize_input_field( $input, $multiline = false ) {
	$text = $multiline ? sanitize_textarea_field( $input ) : sanitize_text_field( $input );

	return str_replace( '<', '&lt;', $text );
}
