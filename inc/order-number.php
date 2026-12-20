<?php
/**
 * Order numbers: SF-201226-001375 (prefix, the order's date as day + month +
 * year in Bangladesh time, serial that never resets). The serial continues
 * from the highest old order number; old orders keep their number, including
 * those from before 20 Dec 2026 with month + year only (SF-1226-001374).
 * Orders can be found by the full number in either format or by the last
 * digits (Track order, admin search, admin live search).
 *
 * @package SafeStoreBD
 */

defined( 'ABSPATH' ) || exit;

const SAFESTORE_ORDER_NUMBER_PREFIX   = 'SF';
const SAFESTORE_ORDER_NUMBER_DIGITS   = 6;
const SAFESTORE_ORDER_NUMBER_TZ       = 'Asia/Dhaka';
const SAFESTORE_ORDER_NUMBER_META     = '_sft_order_number';
const SAFESTORE_ORDER_NUMBER_SEQ_META = '_sft_order_seq';
const SAFESTORE_ORDER_NUMBER_COUNTER  = 'safestore_order_number_counter';
// Date part: day + month + year (201226 = 20 Dec 2026). Numbers made before 20 Dec 2026 use month + year (1226).
const SAFESTORE_ORDER_NUMBER_DATE     = 'dmy';
// Lengths of the date part that a typed number may carry: current and old format.
const SAFESTORE_ORDER_NUMBER_DATE_LENGTHS = array( 6, 4 );

function safestore_order_number_format( $seq, $date = null ) {
	$time   = $date instanceof DateTimeInterface ? $date->getTimestamp() : time();
	$period = ( new DateTimeImmutable( '@' . $time ) )->setTimezone( new DateTimeZone( SAFESTORE_ORDER_NUMBER_TZ ) )->format( SAFESTORE_ORDER_NUMBER_DATE );
	return sprintf( '%s-%s-%0' . SAFESTORE_ORDER_NUMBER_DIGITS . 'd', SAFESTORE_ORDER_NUMBER_PREFIX, $period, (int) $seq );
}

function safestore_order_number_statuses( $include_trash = true ) {
	$statuses = array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) );
	if ( $include_trash ) {
		$statuses[] = 'trash';
	}
	return $statuses;
}

/**
 * Highest number in use: the highest serial or the highest old order ID.
 * The counter starts (or restarts) from here.
 */
function safestore_order_number_used_max( $exclude_id = 0 ) {
	$max  = 0;
	$base = array(
		'type'    => 'shop_order',
		'status'  => safestore_order_number_statuses(),
		'orderby' => 'ID',
		'order'   => 'DESC',
	);

	$numbered = wc_get_orders(
		$base + array(
			'limit'      => 50,
			'return'     => 'objects',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => SAFESTORE_ORDER_NUMBER_SEQ_META,
					'compare' => 'EXISTS',
				),
			),
		)
	);
	foreach ( $numbered as $order ) {
		$max = max( $max, (int) $order->get_meta( SAFESTORE_ORDER_NUMBER_SEQ_META ) );
	}

	$old = wc_get_orders(
		$base + array(
			'limit'      => 5,
			'return'     => 'ids',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => SAFESTORE_ORDER_NUMBER_SEQ_META,
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	foreach ( $old as $id ) {
		if ( (int) $id !== (int) $exclude_id ) {
			$max = max( $max, (int) $id );
			break;
		}
	}

	return $max;
}

/** Next serial. A single UPDATE, so parallel checkouts never share one. */
function safestore_order_number_take( $exclude_id = 0 ) {
	global $wpdb;

	if ( false === get_option( SAFESTORE_ORDER_NUMBER_COUNTER ) ) {
		add_option( SAFESTORE_ORDER_NUMBER_COUNTER, (string) safestore_order_number_used_max( $exclude_id ), '', false );
	}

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

function safestore_order_number_assign( $order ) {
	if ( ! $order instanceof WC_Order || '' !== (string) $order->get_meta( SAFESTORE_ORDER_NUMBER_SEQ_META ) ) {
		return;
	}

	for ( $try = 0; $try < 3; $try++ ) {
		$seq = safestore_order_number_take( $order->get_id() );
		if ( ! $seq ) {
			break;
		}
		if ( ! safestore_order_number_find_by_seq( $seq, true ) ) {
			$order->update_meta_data( SAFESTORE_ORDER_NUMBER_SEQ_META, (string) $seq );
			$order->update_meta_data( SAFESTORE_ORDER_NUMBER_META, safestore_order_number_format( $seq, $order->get_date_created() ) );
			$order->save_meta_data();
			return;
		}
		// Counter behind the orders (restored database): move it past them.
		update_option( SAFESTORE_ORDER_NUMBER_COUNTER, (string) safestore_order_number_used_max( $order->get_id() ), false );
	}

	wc_get_logger()->error( 'Could not give order ' . $order->get_id() . ' an order number.', array( 'source' => 'safestore-order-number' ) );
}

// Runs once per order, when it is created or leaves draft status; priority 1 so emails and webhooks see the number.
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

function safestore_order_number_find_by_seq( $seq, $include_trash = false ) {
	$ids = wc_get_orders(
		array(
			'type'       => 'shop_order',
			'status'     => safestore_order_number_statuses( $include_trash ),
			'limit'      => 1,
			'return'     => 'ids',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => SAFESTORE_ORDER_NUMBER_SEQ_META,
					'value' => (string) (int) $seq,
				),
			),
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/** Bangla digits to 0-9, upper case, no spaces or "#". */
function safestore_order_number_clean( $input ) {
	$text = str_replace(
		array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ),
		array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
		(string) $input
	);
	return strtoupper( (string) preg_replace( '/[\s#]+/u', '', $text ) );
}

/**
 * Order ID from a typed number: "SF-201226-001375", "sf201226001375",
 * "SF-1226-001354", "sf1226001354", "001354", "1354", or an old order's
 * number ("1353"). 0 when not found.
 */
function safestore_order_number_find( $input ) {
	$text = safestore_order_number_clean( $input );
	if ( ! preg_match( '/^(?:[A-Z]+-?)?([\d-]+)$/', $text, $m ) ) {
		return 0;
	}
	$groups = array_values( array_filter( explode( '-', $m[1] ), 'strlen' ) );
	if ( ! $groups ) {
		return 0;
	}
	$last       = end( $groups );
	$candidates = array( $last );
	// Typed without dashes: the date part (6 or 4 digits) comes before the serial.
	if ( 1 === count( $groups ) ) {
		foreach ( SAFESTORE_ORDER_NUMBER_DATE_LENGTHS as $date_len ) {
			if ( strlen( $last ) >= $date_len + SAFESTORE_ORDER_NUMBER_DIGITS ) {
				$candidates[] = substr( $last, $date_len );
			}
		}
	}

	foreach ( $candidates as $digits ) {
		$seq = strlen( $digits ) <= 10 ? (int) $digits : 0;
		$id  = $seq ? safestore_order_number_find_by_seq( $seq ) : 0;
		if ( $id ) {
			return $id;
		}
	}

	$id    = ( 1 === count( $groups ) && strlen( $last ) <= 10 ) ? (int) $last : 0;
	$order = $id ? wc_get_order( $id ) : false;
	if ( $order instanceof WC_Order && '' === (string) $order->get_meta( SAFESTORE_ORDER_NUMBER_SEQ_META ) ) {
		return $order->get_id();
	}
	return 0;
}

/** Live search: the exact match first, then numbers containing the text, newest first. */
function safestore_order_number_search( $input, $limit = 8 ) {
	$text = safestore_order_number_clean( $input );
	if ( strlen( $text ) < 2 ) {
		return array();
	}

	$ids   = array();
	$exact = safestore_order_number_find( $text );
	if ( $exact ) {
		$ids[] = $exact;
	}

	// Typed without dashes, "SF201226001" or "SF1226001": the date part may be
	// 6 digits (current) or 4 (before 20 Dec 2026), so look for both shapes.
	$patterns = array( $text );
	if ( preg_match( '/^([A-Z]+)-?(\d+)$/', $text, $m ) ) {
		$patterns = array();
		foreach ( SAFESTORE_ORDER_NUMBER_DATE_LENGTHS as $date_len ) {
			$patterns[] = strlen( $m[2] ) > $date_len
				? $m[1] . '-' . substr( $m[2], 0, $date_len ) . '-' . substr( $m[2], $date_len )
				: $m[1] . '-' . $m[2];
		}
		$patterns = array_values( array_unique( $patterns ) );
	}
	if ( preg_match( '/^[A-Z0-9-]+$/', $text ) ) {
		$meta_query = array( 'relation' => 'OR' );
		foreach ( $patterns as $pattern ) {
			$meta_query[] = array(
				'key'     => SAFESTORE_ORDER_NUMBER_META,
				'value'   => $pattern,
				'compare' => 'LIKE',
			);
		}
		$ids = array_merge(
			$ids,
			wc_get_orders(
				array(
					'type'       => 'shop_order',
					'status'     => safestore_order_number_statuses( false ),
					'limit'      => $limit,
					'orderby'    => 'ID',
					'order'      => 'DESC',
					'return'     => 'ids',
					'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			)
		);
	}

	return array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, $limit );
}

// Before WooCommerce's wc_sanitize_order_id (priority 10), which turns "SF-201226-001375" into -201226.
add_filter(
	'woocommerce_shortcode_order_tracking_order_id',
	static function ( $order_id ) {
		return safestore_order_number_find( $order_id );
	},
	5
);

/** Track order form labels; added around the shortcode in page-track-order.php. */
function safestore_order_number_tracking_gettext( $translation, $text ) {
	if ( 'Order ID' === $text ) {
		return __( 'Order number', 'safestore-minimal' );
	}
	if ( 'Found in your order confirmation email.' === $text ) {
		/* translators: 1: full order number, 2: its last digits */
		return sprintf( __( 'e.g. %1$s or just %2$s', 'safestore-minimal' ), safestore_order_number_format( 1354 ), '1354' );
	}
	return $translation;
}

$safestore_order_number_search_keys = static function ( $keys ) {
	$keys[] = SAFESTORE_ORDER_NUMBER_META;
	return $keys;
};
add_filter( 'woocommerce_shop_order_search_fields', $safestore_order_number_search_keys );
add_filter( 'woocommerce_order_table_search_query_meta_keys', $safestore_order_number_search_keys );
unset( $safestore_order_number_search_keys );

add_action(
	'admin_enqueue_scripts',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$lists  = array( 'woocommerce_page_wc-orders', 'admin_page_wc-orders', 'edit-shop_order' );
		if ( ! $screen || ! in_array( $screen->id, $lists, true ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$file = '/js/admin-order-search.js';
		wp_enqueue_script( 'safestore-order-search', get_template_directory_uri() . $file, array(), (string) filemtime( get_template_directory() . $file ), true );
		wp_localize_script(
			'safestore-order-search',
			'sftOrderSearch',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'safestore_order_number_search' ),
				'none'  => __( 'No order with this number', 'safestore-minimal' ),
				'label' => __( 'Matching orders', 'safestore-minimal' ),
			)
		);
		wp_register_style( 'safestore-order-search', false, array(), '1' );
		wp_enqueue_style( 'safestore-order-search' );
		wp_add_inline_style(
			'safestore-order-search',
			'.sft-os{position:relative}'
			. '.sft-os__list{position:absolute;top:100%;right:0;z-index:1000;width:440px;max-width:90vw;margin:4px 0 0;padding:4px 0;list-style:none;background:#fff;border:1px solid #c3c4c7;border-radius:4px;box-shadow:0 4px 16px rgba(0,0,0,.12);text-align:left}'
			. '.sft-os__list[hidden]{display:none}'
			. '.sft-os__item{margin:0}'
			. '.sft-os__item a{display:grid;grid-template-columns:1fr auto;gap:2px 12px;padding:8px 12px;color:#1d2327;text-decoration:none}'
			. '.sft-os__item a:hover,.sft-os__item.is-active a{background:#f0f6fc}'
			. '.sft-os__num{font-weight:600;font-variant-numeric:tabular-nums}'
			. '.sft-os__num mark{background:#fcf0c3;color:inherit;padding:0}'
			. '.sft-os__total{text-align:right;font-weight:600}'
			. '.sft-os__meta,.sft-os__status{color:#646970;font-size:12px}'
			. '.sft-os__status{text-align:right}'
			. '.sft-os__empty{padding:8px 12px;color:#646970}'
		);
	}
);

add_action(
	'wp_ajax_safestore_order_number_search',
	static function () {
		check_ajax_referer( 'safestore_order_number_search', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( null, 403 );
		}
		$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		$rows = array();
		foreach ( safestore_order_number_search( $term ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$date   = $order->get_date_created();
			$rows[] = array(
				'number' => $order->get_order_number(),
				'name'   => trim( $order->get_formatted_billing_full_name() ),
				'phone'  => $order->get_billing_phone(),
				'date'   => $date ? $date->date_i18n( 'j M Y' ) : '',
				'total'  => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
				'status' => wc_get_order_status_name( $order->get_status() ),
				'url'    => $order->get_edit_order_url(),
			);
		}
		wp_send_json_success( $rows );
	}
);
