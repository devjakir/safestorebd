<?php
/**
 * Order numbers: SSB-10001, SSB-10002, …
 *
 * WooCommerce shows the database ID as the order number (#1353). That ID is
 * shared with posts and checkout drafts, so it skips numbers and tells anyone
 * how many orders the shop has taken. Instead every real order gets its own
 * number from a counter:
 *
 *   - Given once, when the order stops being a draft (WooCommerce's
 *     `woocommerce_new_order`), for checkout, landing pages, admin and REST.
 *     Abandoned checkout drafts never take a number, so there are no gaps.
 *   - The counter is incremented in one SQL statement, so two orders placed
 *     at the same moment can never get the same number.
 *   - Stored on the order (meta `_sft_order_number`). Once given, a number
 *     never changes, even if the prefix below changes later.
 *   - Orders placed before this file existed keep their old number (#1353):
 *     customers already have it in emails and WhatsApp.
 *
 * The number is used everywhere WooCommerce shows `get_order_number()`:
 * emails, thank-you page, My account, admin order list, WhatsApp messages.
 * The Track order form and the admin order search accept it too, written
 * any way a customer types it: "SSB-10001", "ssb 10001", "#10001",
 * "১০০০১" (Bangla digits).
 *
 * @package SafeStoreBD
 */

defined( 'ABSPATH' ) || exit;

/** Letters before the number. Changing it only affects new orders. */
const SAFESTORE_ORDER_NUMBER_PREFIX = 'SSB';

/** First number given out. Five digits: easy to read out on a phone call. */
const SAFESTORE_ORDER_NUMBER_START = 10001;

/** Order meta key that holds the formatted number. */
const SAFESTORE_ORDER_NUMBER_META = '_sft_order_number';

/** Option that holds the last number given out (not autoloaded). */
const SAFESTORE_ORDER_NUMBER_COUNTER = 'safestore_order_number_counter';

/**
 * Formatted order number for a counter value.
 *
 * @param int $seq Counter value.
 * @return string e.g. "SSB-10001".
 */
function safestore_order_number_format( $seq ) {
	return SAFESTORE_ORDER_NUMBER_PREFIX . '-' . (int) $seq;
}

/* -------------------------------------------------------------------------
 * Counter
 * ---------------------------------------------------------------------- */

/**
 * Highest counter value already used by an order, or the value just before
 * SAFESTORE_ORDER_NUMBER_START. Used to (re)create the counter so it can
 * never hand out a number that is taken — even if the option was deleted.
 *
 * @return int
 */
function safestore_order_number_used_max() {
	$max    = SAFESTORE_ORDER_NUMBER_START - 1;
	$orders = wc_get_orders(
		array(
			'type'       => 'shop_order',
			'status'     => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ),
			'limit'      => 50,
			'orderby'    => 'ID',
			'order'      => 'DESC',
			'return'     => 'objects',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => SAFESTORE_ORDER_NUMBER_META,
					'compare' => 'EXISTS',
				),
			),
		)
	);
	foreach ( $orders as $order ) {
		if ( preg_match( '/(\d+)$/', (string) $order->get_meta( SAFESTORE_ORDER_NUMBER_META ), $m ) ) {
			$max = max( $max, (int) $m[1] );
		}
	}
	return $max;
}

/**
 * Take the next counter value. One UPDATE, so it is safe when several
 * checkouts run at once: each one gets its own value.
 *
 * @return int The value, or 0 if the counter could not be updated.
 */
function safestore_order_number_take() {
	global $wpdb;

	// First run (or the option was removed): start after the highest number in use.
	if ( false === get_option( SAFESTORE_ORDER_NUMBER_COUNTER ) ) {
		add_option( SAFESTORE_ORDER_NUMBER_COUNTER, (string) safestore_order_number_used_max(), '', false );
	}

	// LAST_INSERT_ID(expr) hands the new value back to this connection only.
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( CAST( option_value AS UNSIGNED ) + 1 ) WHERE option_name = %s",
			SAFESTORE_ORDER_NUMBER_COUNTER
		)
	);
	wp_cache_delete( SAFESTORE_ORDER_NUMBER_COUNTER, 'options' );

	if ( 1 !== (int) $updated ) {
		return 0;
	}
	return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
}

/* -------------------------------------------------------------------------
 * Give each new order its number
 * ---------------------------------------------------------------------- */

/**
 * Give an order its number, if it has none yet.
 *
 * @param WC_Order $order Order.
 */
function safestore_order_number_assign( $order ) {
	if ( ! $order instanceof WC_Order || '' !== (string) $order->get_meta( SAFESTORE_ORDER_NUMBER_META ) ) {
		return;
	}

	for ( $try = 0; $try < 3; $try++ ) {
		$seq = safestore_order_number_take();
		if ( ! $seq ) {
			break;
		}
		$number = safestore_order_number_format( $seq );
		$taken  = safestore_order_number_find_by_meta( $number, true );
		if ( ! $taken ) {
			$order->update_meta_data( SAFESTORE_ORDER_NUMBER_META, $number );
			$order->save_meta_data();
			return;
		}
		// The counter was behind (restored database?): move it past every number in use.
		update_option( SAFESTORE_ORDER_NUMBER_COUNTER, (string) safestore_order_number_used_max(), false );
	}

	// Never block a checkout over this: the order keeps its ID as its number.
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->error( 'Could not give order ' . $order->get_id() . ' a SSB order number.', array( 'source' => 'safestore-order-number' ) );
	}
}

// Fires once per order, when it is created or leaves draft status (both order storages).
// Early, so other listeners (emails, webhooks, HPOS sync) already see the number.
add_action(
	'woocommerce_new_order',
	static function ( $order_id, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		safestore_order_number_assign( $order );
	},
	1,
	2
);

add_filter(
	'woocommerce_order_number',
	static function ( $number, $order ) {
		$custom = $order instanceof WC_Order ? (string) $order->get_meta( SAFESTORE_ORDER_NUMBER_META ) : '';
		return '' !== $custom ? $custom : $number;
	},
	10,
	2
);

/* -------------------------------------------------------------------------
 * Find an order from what a customer typed
 * ---------------------------------------------------------------------- */

/**
 * Order ID for an exact formatted number.
 *
 * @param string $number        e.g. "SSB-10001".
 * @param bool   $include_trash Also look at trashed orders.
 * @return int Order ID, or 0.
 */
function safestore_order_number_find_by_meta( $number, $include_trash = false ) {
	$statuses = array_keys( wc_get_order_statuses() );
	if ( $include_trash ) {
		$statuses[] = 'trash';
	}
	$ids = wc_get_orders(
		array(
			'type'       => 'shop_order',
			'status'     => $statuses,
			'limit'      => 1,
			'return'     => 'ids',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => SAFESTORE_ORDER_NUMBER_META,
					'value' => $number,
				),
			),
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Order ID from an order number as a customer or staff member typed it.
 *
 * "SSB-10001", "ssb 10001", "#SSB10001", "10001" and "১০০০১" all find
 * SSB-10001. A plain number of an order from before this file ("1353")
 * still finds that order; it does not find newer orders by their ID.
 *
 * @param string $input Typed order number.
 * @return int Order ID, or 0 when there is no such order.
 */
function safestore_order_number_find( $input ) {
	$text = str_replace(
		array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ),
		array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
		(string) $input
	);
	$text = strtoupper( (string) preg_replace( '/[\s#]+/u', '', $text ) );
	if ( ! preg_match( '/^([A-Z]*)-?(\d{1,10})$/', $text, $m ) ) {
		return 0;
	}
	$digits = (int) $m[2];
	$prefix = '' !== $m[1] ? $m[1] : SAFESTORE_ORDER_NUMBER_PREFIX;

	$id = safestore_order_number_find_by_meta( $prefix . '-' . $digits );
	if ( $id ) {
		return $id;
	}

	// Older orders: their number is their ID.
	$order = $digits ? wc_get_order( $digits ) : false;
	if ( $order instanceof WC_Order && '' === (string) $order->get_meta( SAFESTORE_ORDER_NUMBER_META ) ) {
		return $order->get_id();
	}
	return 0;
}

// Track order page ([woocommerce_order_tracking]): look the order up by its number.
add_filter(
	'woocommerce_shortcode_order_tracking_order_id',
	static function ( $order_id ) {
		return safestore_order_number_find( $order_id );
	}
);

/**
 * Track order form wording: it asks for the order number, not "Order ID".
 * Added around the shortcode in page-track-order.php.
 *
 * @param string $translation Translated text.
 * @param string $text        Original text.
 * @return string
 */
function safestore_order_number_tracking_gettext( $translation, $text ) {
	if ( 'Order ID' === $text ) {
		return __( 'Order number', 'safestore-minimal' );
	}
	if ( 'Found in your order confirmation email.' === $text ) {
		/* translators: %s: example order number */
		return sprintf( __( 'For example %s', 'safestore-minimal' ), safestore_order_number_format( SAFESTORE_ORDER_NUMBER_START ) );
	}
	return $translation;
}

/* -------------------------------------------------------------------------
 * Admin: WooCommerce → Orders search finds orders by their number
 * ---------------------------------------------------------------------- */

$safestore_order_number_search = static function ( $keys ) {
	$keys[] = SAFESTORE_ORDER_NUMBER_META;
	return $keys;
};
add_filter( 'woocommerce_shop_order_search_fields', $safestore_order_number_search );          // Orders stored as posts.
add_filter( 'woocommerce_order_table_search_query_meta_keys', $safestore_order_number_search ); // High-performance order storage.
unset( $safestore_order_number_search );
