<?php
/**
 * Small, theme-level hardening. The firewall and login limits are Wordfence's job.
 *
 * @package safestore-minimal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// No code editing from wp-admin: a stolen admin session must not be able to
// change theme or plugin files. Code goes live through GitHub only.
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

// XML-RPC logins are off. Bots guess passwords there and nothing in the shop
// signs in that way (Pathao uses the WooCommerce REST API key).
add_filter( 'xmlrpc_enabled', '__return_false' );

// Pingbacks let others use the site to send requests to third parties.
add_filter(
	'xmlrpc_methods',
	static function ( $methods ) {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}
);
add_filter(
	'wp_headers',
	static function ( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
);

/**
 * Visitor IP for rate limits. Cloudflare sets CF-Connecting-IP itself and
 * overwrites whatever the visitor sent. X-Forwarded-For is not used: a visitor
 * can put any address in it and so get a new limit with every request.
 */
function safestore_client_ip() {
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'REMOTE_ADDR' ) as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER[ $key ] ), FILTER_VALIDATE_IP ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( $ip ) {
				return $ip;
			}
		}
	}
	return '0.0.0.0';
}
