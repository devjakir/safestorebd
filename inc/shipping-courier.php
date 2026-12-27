<?php
/**
 * Steadfast Courier delivery charge — weight-based, by delivery lane.
 *
 * Lanes follow Steadfast's own rate card (pickup from Dhaka City):
 *   inside  — District Dhaka, any thana except the six suburban upazilas
 *   suburb  — Savar, Ashulia, Keraniganj, Dhamrai, Dohar, Nawabganj, and all
 *             of Gazipur and Narayanganj
 *   outside — every other district
 *
 * District is billing_state (BD-xx); the thana is billing_city, which the
 * checkout Thana / Upazila field (inc/checkout-thana.php) fills.
 *
 * The method class is in inc/class-safestorebd-shipping-courier.php; setup
 * steps for WooCommerce admin are in SHIPPING-SETUP.md.
 *
 * @package safestore-minimal
 */

defined( 'ABSPATH' ) || exit;

const SAFESTOREBD_COURIER_ID = 'safestorebd_courier';

/** Compare weights with this tolerance (kg) so float sums (3 × 0.2) stay in their slab. */
const SAFESTOREBD_COURIER_EPSILON = 0.001;

/**
 * Default settings.
 *
 * `slabs` is Steadfast's own price list (Regular, home delivery, pickup Dhaka),
 * measured on the steadfast.com.bd/pricing calculator on 22 Dec 2026 to 0.01 kg.
 * Each kg step is allowed about 15% extra weight (2 kg rate up to 2.31 kg). The
 * calculator bills 7.00, 14.00 and 20.00 kg one step higher than the weights
 * just above them; those rows are copied as they are. It is a table, not a formula. The live table is edited in WooCommerce → Settings →
 * Shipping → Steadfast Courier; this is only what a fresh install starts with.
 *
 * Row: highest weight in kg, then the price Inside Dhaka / Sub-Dhaka / Outside Dhaka.
 * `over_*`: added per started kg above the last row.
 *
 * @return array<string, mixed>
 */
function safestorebd_courier_defaults() {
	return array(
		'title'           => __( 'Delivery (Steadfast)', 'safestore-minimal' ),
		'slabs'           => array(
			array( 0.20, 55, 105, 115 ),
			array( 0.60, 65, 105, 115 ),
			array( 1.21, 75, 105, 135 ),
			array( 2.31, 95, 125, 155 ),
			array( 3.46, 115, 145, 175 ),
			array( 4.60, 135, 165, 195 ),
			array( 5.76, 155, 185, 215 ),
			array( 6.91, 175, 205, 235 ),
			array( 7.00, 195, 225, 255 ),
			array( 7.06, 175, 205, 235 ),
			array( 8.20, 195, 225, 255 ),
			array( 9.36, 215, 245, 275 ),
			array( 9.99, 235, 265, 295 ),
			array( 10.51, 280, 265, 295 ),
			array( 11.66, 280, 285, 315 ),
			array( 12.81, 280, 305, 335 ),
			array( 13.96, 280, 325, 355 ),
			array( 14.00, 280, 345, 375 ),
			array( 14.11, 280, 325, 355 ),
			array( 15.26, 280, 345, 375 ),
			array( 16.41, 280, 365, 395 ),
			array( 17.56, 280, 385, 415 ),
			array( 18.71, 280, 405, 435 ),
			array( 19.86, 280, 425, 455 ),
			array( 20.00, 280, 445, 475 ),
			array( 20.01, 280, 425, 455 ),
			array( 21.16, 280, 445, 475 ),
			array( 22.00, 280, 465, 495 ),
			array( 22.31, 400, 465, 495 ),
			array( 23.46, 400, 485, 515 ),
			array( 24.61, 400, 505, 535 ),
			array( 25.76, 400, 525, 555 ),
		),
		'over_inside'     => '0',
		'over_suburb'     => '20',
		'over_outside'    => '20',
		'fallback_weight' => '1',
		'bulk_note_kg'    => '10',
		'cod_fee'         => 'no',
	);
}

/** Lane => column of a slab row. */
function safestorebd_courier_lane_column( $lane ) {
	$columns = array( 'inside' => 1, 'suburb' => 2, 'outside' => 3 );
	return isset( $columns[ $lane ] ) ? $columns[ $lane ] : 3;
}

/**
 * Charge for a parcel weight in one lane: the first row whose limit is not
 * exceeded; above the last row, its price + `over` for every started kg.
 *
 * js/landing-order.js repeats this for the landing pages' live total.
 *
 * @param float  $kg    Parcel weight in kg.
 * @param string $lane  inside | suburb | outside.
 * @param array  $table array( 'slabs' => rows, 'over' => array( lane => price ) ).
 * @return float
 */
function safestorebd_courier_charge( $kg, $lane, $table ) {
	$column = safestorebd_courier_lane_column( $lane );
	$kg     = (float) $kg;
	$last   = null;
	foreach ( $table['slabs'] as $row ) {
		if ( $kg <= (float) $row[0] + SAFESTOREBD_COURIER_EPSILON ) {
			return (float) $row[ $column ];
		}
		$last = $row;
	}
	if ( null === $last ) {
		return 0.0;
	}
	$extra_kg = (int) ceil( $kg - (float) $last[0] - SAFESTOREBD_COURIER_EPSILON );
	return (float) $last[ $column ] + $extra_kg * (float) $table['over'][ $lane ];
}

/** "2.40 kg" */
function safestorebd_courier_kg_text( $kg ) {
	return number_format( (float) $kg, 2, '.', '' ) . ' kg';
}

/**
 * Weight of one unit in kg. A product with no weight counts as the fallback
 * (1 kg unless changed), so nothing is priced as a 0 kg parcel.
 *
 * @param WC_Product $product Product or variation (inherits its parent's weight).
 * @param bool       $log     Note a missing weight in WooCommerce → Status → Logs (once a day per product).
 * @return float
 */
function safestorebd_courier_unit_kg( $product, $log = false ) {
	$weight = (float) $product->get_weight();
	if ( $weight > 0 ) {
		return (float) wc_get_weight( $weight, 'kg' );
	}
	safestorebd_courier_load_class();
	$fallback = class_exists( 'SafeStoreBD_Shipping_Courier' )
		? ( new SafeStoreBD_Shipping_Courier() )->get_fallback_weight()
		: (float) safestorebd_courier_defaults()['fallback_weight'];

	$key = 'sft_noweight_' . $product->get_id();
	if ( $log && ! get_transient( $key ) ) {
		set_transient( $key, 1, DAY_IN_SECONDS );
		wc_get_logger()->warning(
			sprintf( 'Product #%1$d "%2$s" has no weight; counted as %3$s for the delivery charge.', $product->get_id(), $product->get_name(), safestorebd_courier_kg_text( $fallback ) ),
			array( 'source' => 'steadfast-shipping' )
		);
	}
	return $fallback;
}

/**
 * Total weight of cart lines or package contents, in kg: Σ unit weight × quantity.
 *
 * @param array $contents Cart lines (`data`, `quantity`).
 * @return float
 */
function safestorebd_courier_contents_kg( $contents ) {
	$total = 0.0;
	foreach ( (array) $contents as $item ) {
		$product = isset( $item['data'] ) ? $item['data'] : null;
		if ( $product instanceof WC_Product && $product->needs_shipping() ) {
			$total += safestorebd_courier_unit_kg( $product, true ) * max( 0, (float) $item['quantity'] );
		}
	}
	return round( $total, 3 );
}

/**
 * Whether a Dhaka-district thana is one of the six upazilas outside the city
 * (Steadfast's "Dhaka sub-urban"). Spelling-tolerant, so "Keranigonj",
 * "South Keraniganj" or "Savar Upazila" all match.
 *
 * @param string $thana Thana name.
 * @return bool
 */
function safestorebd_courier_is_dhaka_suburb( $thana ) {
	$key = str_replace( 'gonj', 'ganj', strtolower( (string) preg_replace( '/[^a-z]/i', '', (string) $thana ) ) );
	if ( '' === $key ) {
		return false;
	}
	foreach ( array( 'savar', 'ashulia', 'keraniganj', 'dhamrai', 'dohar', 'nawabganj' ) as $suburb ) {
		if ( false !== strpos( $key, $suburb ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Delivery lane for a District (WooCommerce state code) and Thana.
 *
 * In Dhaka district every thana except the six suburban upazilas is Inside
 * Dhaka City — including "not picked yet", so the first price a Dhaka
 * customer sees is the city price.
 *
 * @param string $state WooCommerce state code, e.g. BD-13.
 * @param string $thana Thana as stored in billing_city / shipping city.
 * @return string inside | suburb | outside
 */
function safestorebd_courier_lane( $state, $thana ) {
	$state = strtoupper( trim( (string) $state ) );

	if ( 'BD-13' === $state ) {
		return safestorebd_courier_is_dhaka_suburb( $thana ) ? 'suburb' : 'inside';
	}
	if ( 'BD-18' === $state || 'BD-40' === $state ) { // Gazipur, Narayanganj.
		return 'suburb';
	}
	return 'outside';
}

/**
 * Customer-facing name of a lane.
 *
 * @param string $lane inside | suburb | outside.
 * @return string
 */
function safestorebd_courier_lane_label( $lane ) {
	switch ( $lane ) {
		case 'inside':
			return __( 'Inside Dhaka', 'safestore-minimal' );
		case 'suburb':
			return __( 'Dhaka Sub-urban', 'safestore-minimal' );
		default:
			return __( 'Outside Dhaka', 'safestore-minimal' );
	}
}

function safestorebd_courier_load_class() {
	if ( ! class_exists( 'SafeStoreBD_Shipping_Courier' ) && class_exists( 'WC_Shipping_Method' ) ) {
		require_once __DIR__ . '/class-safestorebd-shipping-courier.php';
	}
}
add_action( 'woocommerce_shipping_init', 'safestorebd_courier_load_class' );

add_filter(
	'woocommerce_shipping_methods',
	static function ( $methods ) {
		safestorebd_courier_load_class();
		if ( class_exists( 'SafeStoreBD_Shipping_Courier' ) ) {
			$methods[ SAFESTOREBD_COURIER_ID ] = 'SafeStoreBD_Shipping_Courier';
		}
		return $methods;
	}
);

/**
 * Give a checkout field WooCommerce's own update_totals_on_change class, so a
 * change re-prices the order straight away.
 *
 * @param array  $fields Checkout fields.
 * @param string $key    Billing field key.
 * @return array
 */
function safestorebd_courier_refresh_on_change( $fields, $key ) {
	if ( ! isset( $fields['billing'][ $key ] ) ) {
		return $fields;
	}
	$class = isset( $fields['billing'][ $key ]['class'] ) ? (array) $fields['billing'][ $key ]['class'] : array();
	if ( ! in_array( 'update_totals_on_change', $class, true ) ) {
		$class[] = 'update_totals_on_change';
	}
	$fields['billing'][ $key ]['class'] = $class;
	return $fields;
}

/**
 * Re-price the order the moment the delivery area changes.
 *
 * - District: WooCommerce only refreshes totals for an address field once
 *   every required address input is filled, so while Full Address was empty
 *   the summary kept the previous district's charge (Cumilla showing Dhaka's
 *   ৳80). Applies with any shipping method.
 * - Thana: decides Inside Dhaka City vs suburbs, so only once the courier is
 *   live. Runs after inc/checkout-thana.php builds the field (priority 30).
 */
add_filter(
	'woocommerce_checkout_fields',
	static function ( $fields ) {
		$fields = safestorebd_courier_refresh_on_change( $fields, 'billing_state' );
		if ( safestorebd_courier_is_live() ) {
			$fields = safestorebd_courier_refresh_on_change( $fields, 'billing_city' );
		}
		return $fields;
	},
	40
);

/*
 * ---------------------------------------------------------------------------
 * Site copy (shipping page, product page, meta description)
 * ---------------------------------------------------------------------------
 * Prices in copy are read from the courier settings, but only once the method
 * is switched on in a shipping zone. Until then every caller keeps its old
 * wording, so the site never advertises a price checkout does not charge.
 */

/**
 * Whether the courier method is enabled in at least one shipping zone.
 * Cached; the cache follows WooCommerce's shipping version and is cleared
 * whenever a zone method is added, removed or toggled.
 *
 * @return bool
 */
function safestorebd_courier_is_live() {
	static $live = null;
	if ( null !== $live ) {
		return $live;
	}
	if ( ! class_exists( 'WC_Shipping_Zones' ) || ! class_exists( 'WC_Cache_Helper' ) ) {
		return $live = false;
	}

	$version = WC_Cache_Helper::get_transient_version( 'shipping' );
	$cached  = get_transient( 'safestorebd_courier_live' );
	if ( is_array( $cached ) && isset( $cached['v'], $cached['live'] ) && $cached['v'] === $version ) {
		return $live = (bool) $cached['live'];
	}

	$live    = false;
	$zones   = WC_Shipping_Zones::get_zones( 'admin' );
	$zones[] = array( 'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( false, 'admin' ) );

	foreach ( $zones as $zone ) {
		foreach ( (array) $zone['shipping_methods'] as $method ) {
			if ( SAFESTOREBD_COURIER_ID === $method->id && $method->is_enabled() ) {
				$live = true;
				break 2;
			}
		}
	}

	set_transient( 'safestorebd_courier_live', array( 'v' => $version, 'live' => $live ), DAY_IN_SECONDS );
	return $live;
}

function safestorebd_courier_flush_live_cache() {
	delete_transient( 'safestorebd_courier_live' );
}
add_action( 'woocommerce_shipping_zone_method_added', 'safestorebd_courier_flush_live_cache' );
add_action( 'woocommerce_shipping_zone_method_deleted', 'safestorebd_courier_flush_live_cache' );
add_action( 'woocommerce_shipping_zone_method_status_toggled', 'safestorebd_courier_flush_live_cache' );
add_action( 'woocommerce_delete_shipping_zone', 'safestorebd_courier_flush_live_cache' );

/**
 * Courier prices for site copy, or null while the method is not live.
 *
 * @return array|null lane => array( first => lowest price, kg1 => price of a 1 kg parcel ).
 */
function safestorebd_courier_public_rates() {
	if ( ! safestorebd_courier_is_live() ) {
		return null;
	}
	safestorebd_courier_load_class();
	if ( ! class_exists( 'SafeStoreBD_Shipping_Courier' ) ) {
		return null;
	}
	return ( new SafeStoreBD_Shipping_Courier() )->get_lane_rates();
}

/**
 * What checkout charges to deliver ONE of this product, per lane; null while the
 * method is not live. Variations of different weight: the lightest one counts,
 * and `kg` is then the lightest weight.
 *
 * @param WC_Product $product Product, variable product or variation.
 * @return array{inside: float, suburb: float, outside: float, kg: float}|null
 */
function safestorebd_courier_product_rates( $product ) {
	if ( ! $product instanceof WC_Product || $product->is_virtual() || ! safestorebd_courier_is_live() ) {
		return null;
	}
	safestorebd_courier_load_class();
	if ( ! class_exists( 'SafeStoreBD_Shipping_Courier' ) ) {
		return null;
	}
	$kgs = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_visible_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child ) {
				$kgs[] = safestorebd_courier_unit_kg( $child );
			}
		}
	}
	$kg    = $kgs ? min( $kgs ) : safestorebd_courier_unit_kg( $product );
	$table = ( new SafeStoreBD_Shipping_Courier() )->get_table();
	$rates = array( 'kg' => $kg );
	foreach ( array( 'inside', 'suburb', 'outside' ) as $lane ) {
		$rates[ $lane ] = safestorebd_courier_charge( $kg, $lane, $table );
	}
	return $rates;
}

/**
 * "৳70" — whole taka without decimals, as in the rest of the site copy.
 *
 * @param float $amount Amount in taka.
 * @return string
 */
function safestorebd_courier_money( $amount ) {
	$amount = (float) $amount;
	return '৳' . number_format_i18n( $amount, floor( $amount ) === $amount ? 0 : 2 );
}

/**
 * "From ৳55 · 1 kg ৳75" for one lane.
 *
 * @param array{first: float, kg1: float} $rate Lane prices.
 * @return string
 */
function safestorebd_courier_from_text( $rate ) {
	/* translators: 1: lowest price, 2: price of a 1 kg parcel */
	return sprintf( __( 'From %1$s · 1 kg %2$s', 'safestore-minimal' ), safestorebd_courier_money( $rate['first'] ), safestorebd_courier_money( $rate['kg1'] ) );
}

/**
 * Shipping & Delivery page table (safestore_minimal_get_shipping_zones()).
 * Rows are matched by their label; anything else is left as it is.
 */
add_filter(
	'safestore_minimal_shipping_zones',
	static function ( $zones ) {
		$rates = safestorebd_courier_public_rates();
		if ( ! $rates || ! is_array( $zones ) ) {
			return $zones;
		}
		$rows = array();
		foreach ( $zones as $row ) {
			$label = isset( $row['zone'] ) ? $row['zone'] : '';
			if ( __( 'Inside Dhaka', 'safestore-minimal' ) === $label ) {
				$row['cost']    = safestorebd_courier_from_text( $rates['inside'] );
				$rows[]         = $row;
				$rows[]         = array(
					'zone' => __( 'Dhaka Sub-urban (Savar, Ashulia, Keraniganj, Dhamrai, Dohar, Nawabganj), Gazipur, Narayanganj', 'safestore-minimal' ),
					'time' => __( '2–3 business days after dispatch', 'safestore-minimal' ),
					'cost' => safestorebd_courier_from_text( $rates['suburb'] ),
				);
				continue;
			}
			if ( __( 'Outside Dhaka', 'safestore-minimal' ) === $label ) {
				$row['cost'] = safestorebd_courier_from_text( $rates['outside'] );
			}
			$rows[] = $row;
		}
		return $rows;
	}
);

/**
 * Product page delivery options (inc/pdp-fulfillment.php): the "Dhaka" and
 * "Nationwide" chips and their detail lines, with the price checkout charges
 * for one of the product on the page. "From": more units weigh more.
 */
add_filter(
	'safestore_minimal_pdp_fulfillment_items',
	static function ( $items ) {
		global $product;
		$rates = safestorebd_courier_product_rates( $product );
		if ( ! $rates || ! is_array( $items ) ) {
			return $items;
		}
		foreach ( $items as $i => $item ) {
			$id = isset( $item['id'] ) ? $item['id'] : '';
			if ( 'dhaka' === $id ) {
				$items[ $i ]['hint']   = sprintf( __( 'From %s', 'safestore-minimal' ), safestorebd_courier_money( $rates['inside'] ) );
				/* translators: 1: Inside Dhaka price for one unit, 2: suburb price for one unit */
				$items[ $i ]['detail'] = sprintf( __( 'Typical handover within ~24 hours. %1$s for one; Savar, Keraniganj, Gazipur and Narayanganj %2$s. More units are charged by parcel weight.', 'safestore-minimal' ), safestorebd_courier_money( $rates['inside'] ), safestorebd_courier_money( $rates['suburb'] ) );
			} elseif ( 'nationwide' === $id ) {
				$items[ $i ]['hint']   = sprintf( __( 'From %s', 'safestore-minimal' ), safestorebd_courier_money( $rates['outside'] ) );
				/* translators: %s: Outside Dhaka price for one unit */
				$items[ $i ]['detail'] = sprintf( __( '2–3 days typical. %s for one; more units are charged by parcel weight.', 'safestore-minimal' ), safestorebd_courier_money( $rates['outside'] ) );
			}
		}
		return $items;
	}
);

/*
 * ---------------------------------------------------------------------------
 * Admin: say what the Weight field is used for, right next to it.
 * ---------------------------------------------------------------------------
 */
add_action(
	'woocommerce_product_options_dimensions',
	static function () {
		if ( ! safestorebd_courier_is_live() ) {
			return; // Flat rates ignore weight; don't claim otherwise.
		}
		safestorebd_courier_load_class();
		if ( ! class_exists( 'SafeStoreBD_Shipping_Courier' ) ) {
			return;
		}
		$method = new SafeStoreBD_Shipping_Courier();
		$text   = sprintf(
			/* translators: 1: weight unit, 2: fallback weight, e.g. 1.00 kg */
			__( 'Delivery charge uses this weight: packed weight of one unit, in %1$s. Left empty, each unit counts as %2$s. A weight on a variation overrides this one.', 'safestore-minimal' ),
			get_option( 'woocommerce_weight_unit', 'kg' ),
			safestorebd_courier_kg_text( $method->get_fallback_weight() )
		);

		printf( '<p class="form-field"><span class="description">%s</span></p>', esc_html( $text ) );
	}
);

/*
 * ---------------------------------------------------------------------------
 * Cart, checkout and orders
 * ---------------------------------------------------------------------------
 */

/**
 * WooCommerce caches a package's rates in the session and leaves product data
 * out of the cache key, so an edited product weight would keep the old charge
 * for open carts. Carrying the weight in the package makes it part of the key.
 */
add_filter(
	'woocommerce_cart_shipping_packages',
	static function ( $packages ) {
		if ( ! safestorebd_courier_is_live() ) {
			return $packages;
		}
		foreach ( $packages as $i => $package ) {
			$packages[ $i ]['sft_kg'] = safestorebd_courier_contents_kg( isset( $package['contents'] ) ? $package['contents'] : array() );
		}
		return $packages;
	}
);

/** Note under the courier rate for heavy (bulk) carts. */
add_action(
	'woocommerce_after_shipping_rate',
	static function ( $rate ) {
		if ( ! $rate instanceof WC_Shipping_Rate || SAFESTOREBD_COURIER_ID !== $rate->get_method_id() || ! WC()->cart ) {
			return;
		}
		$limit = (float) ( new SafeStoreBD_Shipping_Courier() )->get_option( 'bulk_note_kg' );
		if ( $limit > 0 && safestorebd_courier_contents_kg( WC()->cart->get_cart() ) > $limit + SAFESTOREBD_COURIER_EPSILON ) {
			echo '<small class="sft-ship-bulk-note" style="display:block">' . esc_html__( 'Bulk order – delivery charge may be confirmed by phone.', 'safestore-minimal' ) . '</small>';
		}
	}
);

/** Save the parcel weight on the order, so staff book the same weight on Steadfast. */
add_action(
	'woocommerce_checkout_create_order',
	static function ( $order ) {
		foreach ( $order->get_shipping_methods() as $line ) {
			if ( SAFESTOREBD_COURIER_ID === $line->get_method_id() && WC()->cart ) {
				$order->update_meta_data( '_steadfast_weight_kg', number_format( safestorebd_courier_contents_kg( WC()->cart->get_cart() ), 2, '.', '' ) );
				$order->update_meta_data( '_steadfast_zone', safestorebd_courier_lane( $order->get_billing_state(), $order->get_billing_city() ) );
				return;
			}
		}
	}
);

/** Admin order screen: the weight and zone to enter on Steadfast. */
add_action(
	'woocommerce_admin_order_data_after_shipping_address',
	static function ( $order ) {
		$kg = $order->get_meta( '_steadfast_weight_kg' );
		if ( '' === (string) $kg ) {
			return;
		}
		printf(
			'<p class="sft-steadfast-parcel"><strong>%1$s</strong><br>%2$s · %3$s</p>',
			esc_html__( 'Steadfast parcel:', 'safestore-minimal' ),
			esc_html( safestorebd_courier_kg_text( $kg ) ),
			esc_html( safestorebd_courier_lane_label( $order->get_meta( '_steadfast_zone' ) ) )
		);
	}
);

/**
 * Optional 1% COD charge (Steadfast's fee on collected cash). Off by default:
 * the store pays it. When on, it applies on /checkout/ only; the landing
 * pages' one-step form shows its total before this fee, so it is not added there.
 */
add_action(
	'woocommerce_cart_calculate_fees',
	static function ( $cart ) {
		if ( ! is_checkout() || isset( $_POST['spl_payment'] ) || ! WC()->session || 'cod' !== WC()->session->get( 'chosen_payment_method' ) || ! safestorebd_courier_is_live() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		safestorebd_courier_load_class();
		if ( 'yes' !== ( new SafeStoreBD_Shipping_Courier() )->get_option( 'cod_fee' ) ) {
			return;
		}
		$base = (float) $cart->get_cart_contents_total() + (float) $cart->get_shipping_total();
		$cart->add_fee( __( 'COD charge (1%)', 'safestore-minimal' ), ceil( $base * 0.01 ) );
	}
);
