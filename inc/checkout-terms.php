<?php
/**
 * Checkout: no terms checkbox. A line under the payment methods says that
 * placing the order accepts the terms, as on the landing pages
 * (templates/landing/order-form.php).
 *
 * Buyers missed the box, "Place order" was refused and it looked as if the
 * button did nothing (claude/checkout-submit-issue-2026-12-26.md). To get the
 * box back, remove the require of this file in functions.php; the terms page
 * is still set in WooCommerce → Settings → Advanced.
 *
 * Only on checkout: the landing pages use the same WooCommerce check to decide
 * whether to print their own line.
 *
 * @package safestore-minimal
 */

defined( 'ABSPATH' ) || exit;

// An empty label switches the box off, both on the form and in the server check.
add_filter(
	'woocommerce_get_terms_and_conditions_checkbox_text',
	static function ( $text ) {
		return function_exists( 'is_checkout' ) && is_checkout() ? '' : $text;
	}
);

add_action(
	'woocommerce_checkout_terms_and_conditions',
	static function () {
		$page_id = function_exists( 'wc_terms_and_conditions_page_id' ) ? wc_terms_and_conditions_page_id() : 0;
		if ( ! $page_id ) {
			return;
		}
		printf(
			'<p class="sft-terms-note">%s</p>',
			sprintf(
				/* translators: %s: link to the terms page */
				esc_html__( 'By placing the order you agree to our %s.', 'safestore-minimal' ),
				'<a href="' . esc_url( get_permalink( $page_id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'safestore-minimal' ) . '</a>'
			)
		);
	},
	10
);
