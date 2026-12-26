<?php
/**
 * Checkout: say it at the checkbox when the terms box is not ticked.
 *
 * WooCommerce only answers "Please read and accept the terms…" at the top of
 * the page. On a phone the buyer is thrown up to a form where every field is
 * green, the checkbox is a screen or two below, and it looks as if "Place
 * order" does nothing. js/checkout-terms.js shows the message between the
 * checkbox and the button instead. The box itself stays required.
 *
 * @package safestore-minimal
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			return;
		}
		$path = get_template_directory() . '/js/checkout-terms.js';
		if ( ! file_exists( $path ) || ! wc_terms_and_conditions_checkbox_enabled() ) {
			return;
		}
		wp_enqueue_script(
			'safestore-checkout-terms',
			get_template_directory_uri() . '/js/checkout-terms.js',
			array( 'jquery' ),
			(string) filemtime( $path ),
			function_exists( 'safestore_perf_script_args' ) ? safestore_perf_script_args( true ) : true
		);
		wp_localize_script(
			'safestore-checkout-terms',
			'sftTerms',
			array(
				'message' => __( 'অর্ডার সম্পন্ন করতে উপরের শর্তাবলির ঘরে টিক দিন। (Please tick the box above to place your order.)', 'safestore-minimal' ),
			)
		);
	},
	20
);
