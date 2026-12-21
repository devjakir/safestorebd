<?php
/**
 * Shipping method: Steadfast Courier, priced by parcel weight and delivery lane.
 *
 * Prices live in ONE place — WooCommerce → Settings → Shipping → Steadfast
 * Courier — and every shipping zone the method is added to uses them, so the
 * Dhaka zone and the rest-of-Bangladesh zone can never drift apart.
 *
 * Charge = the row of the price table the cart weight falls in (Steadfast's own
 * slabs, see safestorebd_courier_defaults()). The lane comes from District +
 * Thana: see safestorebd_courier_lane().
 *
 * Loaded on woocommerce_shipping_init (inc/shipping-courier.php).
 *
 * @package safestore-minimal
 */

defined( 'ABSPATH' ) || exit;

class SafeStoreBD_Shipping_Courier extends WC_Shipping_Method {

	/**
	 * @param int $instance_id Shipping zone instance ID (0 = global settings).
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = SAFESTOREBD_COURIER_ID;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Steadfast Courier', 'safestore-minimal' );
		$this->method_description = __( 'Delivery charge by total parcel weight and zone: Inside Dhaka, Sub-Dhaka and Outside Dhaka. Prices are set once under WooCommerce → Settings → Shipping → Steadfast Courier and apply in every zone this method is added to.', 'safestore-minimal' );
		$this->supports           = array( 'shipping-zones', 'settings' );

		$this->init();

		if ( ! $this->instance_id ) {
			add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
		}
	}

	/**
	 * Load settings. Done in the constructor (like Flat rate) so the zone's
	 * enabled flag, set right after construction, is never overwritten.
	 */
	public function init() {
		$this->init_form_fields();
		$this->init_settings();

		$title            = trim( (string) $this->get_option( 'title' ) );
		$this->title      = '' !== $title ? $title : safestorebd_courier_defaults()['title'];
		$this->tax_status = $this->get_option( 'tax_status' );
	}

	public function init_form_fields() {
		$d = safestorebd_courier_defaults();

		$this->form_fields = array(
			'title'           => array(
				'title'       => __( 'Name at checkout', 'safestore-minimal' ),
				'type'        => 'text',
				'description' => __( 'Customers see this name followed by the weight and zone, e.g. “Delivery (Steadfast) – 2.40 kg, Outside Dhaka”.', 'safestore-minimal' ),
				'default'     => $d['title'],
				'desc_tip'    => true,
			),
			'tax_status'      => array(
				'title'   => __( 'Tax status', 'safestore-minimal' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'safestore-minimal' ),
					'none'    => _x( 'None', 'Tax status', 'safestore-minimal' ),
				),
			),

			'slabs'           => array(
				'title'       => __( 'Delivery charge by weight', 'safestore-minimal' ),
				'type'        => 'slabs',
				'default'     => $d['slabs'],
				'description' => __( 'Each row is “up to this many kg”. Inside Dhaka = Dhaka district except Savar, Ashulia, Keraniganj, Dhamrai, Dohar and Nawabganj. Sub-Dhaka = those six plus Gazipur and Narayanganj. Outside Dhaka = every other district. Clear a row’s weight to remove it; use the empty rows to add one.', 'safestore-minimal' ),
			),
			'over_inside'     => array(
				'title'   => __( 'Each extra kg above the last row (৳) — Inside Dhaka', 'safestore-minimal' ),
				'type'    => 'price',
				'default' => $d['over_inside'],
			),
			'over_suburb'     => array(
				'title'   => __( 'Each extra kg above the last row (৳) — Sub-Dhaka', 'safestore-minimal' ),
				'type'    => 'price',
				'default' => $d['over_suburb'],
			),
			'over_outside'    => array(
				'title'   => __( 'Each extra kg above the last row (৳) — Outside Dhaka', 'safestore-minimal' ),
				'type'    => 'price',
				'default' => $d['over_outside'],
			),
			'fallback_weight' => array(
				'title'       => __( 'Products with no weight count as (kg)', 'safestore-minimal' ),
				'type'        => 'decimal',
				'default'     => $d['fallback_weight'],
				'description' => __( 'Per unit. Such products are listed in WooCommerce → Status → Logs (steadfast-shipping).', 'safestore-minimal' ),
			),
			'bulk_note_kg'    => array(
				'title'       => __( 'Bulk note above (kg)', 'safestore-minimal' ),
				'type'        => 'decimal',
				'default'     => $d['bulk_note_kg'],
				'description' => __( 'Heavier carts show “Bulk order – delivery charge may be confirmed by phone”. 0 = never.', 'safestore-minimal' ),
			),
			'cod_fee'         => array(
				'title'       => __( '1% COD charge', 'safestore-minimal' ),
				'type'        => 'checkbox',
				'label'       => __( 'Add Steadfast’s 1% COD charge to the customer’s bill', 'safestore-minimal' ),
				'default'     => $d['cod_fee'],
				'description' => __( 'Off: the store pays it. On: added on the checkout page for Cash on delivery (not on the landing-page order form).', 'safestore-minimal' ),
			),
		);
	}

	/**
	 * Settings field: the price table as a grid of number boxes.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field definition.
	 * @return string
	 */
	public function generate_slabs_html( $key, $data ) {
		$name = $this->get_field_key( $key );
		$rows = array_merge( $this->get_table()['slabs'], array_fill( 0, 3, array( '', '', '', '' ) ) );
		$head = array(
			__( 'Up to (kg)', 'safestore-minimal' ),
			__( 'Inside Dhaka (৳)', 'safestore-minimal' ),
			__( 'Sub-Dhaka (৳)', 'safestore-minimal' ),
			__( 'Outside Dhaka (৳)', 'safestore-minimal' ),
		);
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
			<td class="forminp">
				<table class="widefat striped" style="max-width:560px">
					<thead><tr>
						<?php foreach ( $head as $label ) : ?>
							<th style="padding:8px 10px"><?php echo esc_html( $label ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<?php foreach ( $head as $col => $label ) : ?>
									<td style="padding:4px 10px"><input type="number" min="0" step="<?php echo 0 === $col ? '0.01' : 'any'; ?>" style="width:110px" name="<?php echo esc_attr( $name . '[' . $col . '][]' ); ?>" value="<?php echo esc_attr( $row[ $col ] ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" /></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description" style="max-width:560px"><?php echo esc_html( $data['description'] ); ?></p>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Clean the posted table. A row without a weight is dropped; a row with an
	 * empty price stops the save of the table, so a slip never becomes free delivery.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted columns.
	 * @return array Rows, lightest first.
	 * @throws Exception When a price is missing or no row is left.
	 */
	public function validate_slabs_field( $key, $value ) {
		$value = is_array( $value ) ? wp_unslash( $value ) : array();
		$rows  = array();
		foreach ( isset( $value[0] ) ? (array) $value[0] : array() as $i => $max ) {
			if ( ! is_numeric( $max ) || (float) $max <= 0 ) {
				continue;
			}
			$row = array( round( (float) $max, 3 ) );
			for ( $col = 1; $col <= 3; $col++ ) {
				$price = isset( $value[ $col ][ $i ] ) ? $value[ $col ][ $i ] : '';
				if ( ! is_numeric( $price ) || (float) $price < 0 ) {
					/* translators: %s: weight in kg */
					$this->reject_table( sprintf( __( 'Delivery charge table not saved: the “up to %s kg” row has an empty price.', 'safestore-minimal' ), $max ) );
				}
				$row[] = (float) $price;
			}
			$rows[ (string) $row[0] ] = $row;
		}
		if ( ! $rows ) {
			$this->reject_table( __( 'Delivery charge table not saved: it needs at least one row.', 'safestore-minimal' ) );
		}
		$rows = array_values( $rows );
		usort(
			$rows,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		return $rows;
	}

	/**
	 * Show the reason on the settings page and keep the saved table.
	 *
	 * @param string $message Reason.
	 * @throws Exception Always; WooCommerce then leaves this field unsaved.
	 */
	protected function reject_table( $message ) {
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			WC_Admin_Settings::add_error( $message );
		}
		throw new Exception( esc_html( $message ) );
	}

	/**
	 * The price table in use: saved rows, or the defaults when none are saved.
	 *
	 * @return array{slabs: array, over: array{inside: float, suburb: float, outside: float}}
	 */
	public function get_table() {
		$slabs = $this->get_option( 'slabs' );
		$over  = array();
		foreach ( array( 'inside', 'suburb', 'outside' ) as $lane ) {
			$over[ $lane ] = max( 0.0, (float) $this->get_option( 'over_' . $lane ) );
		}
		return array(
			'slabs' => is_array( $slabs ) && $slabs ? array_values( $slabs ) : safestorebd_courier_defaults()['slabs'],
			'over'  => $over,
		);
	}

	/** Weight in kg of a product that has none; never 0. */
	public function get_fallback_weight() {
		$kg = (float) $this->get_option( 'fallback_weight' );
		return $kg > 0 ? $kg : (float) safestorebd_courier_defaults()['fallback_weight'];
	}

	/**
	 * Prices quoted in site copy, per lane.
	 *
	 * @return array<string, array{first: float, kg1: float}> first = lightest parcel, kg1 = a 1 kg parcel.
	 */
	public function get_lane_rates() {
		$table = $this->get_table();
		$rates = array();
		foreach ( array( 'inside', 'suburb', 'outside' ) as $lane ) {
			$rates[ $lane ] = array(
				'first' => safestorebd_courier_charge( 0, $lane, $table ),
				'kg1'   => safestorebd_courier_charge( 1, $lane, $table ),
			);
		}
		return $rates;
	}

	/**
	 * @param array $package WooCommerce shipping package.
	 */
	public function calculate_shipping( $package = array() ) {
		$destination = isset( $package['destination'] ) ? (array) $package['destination'] : array();
		$lane        = safestorebd_courier_lane(
			isset( $destination['state'] ) ? $destination['state'] : '',
			isset( $destination['city'] ) ? $destination['city'] : ''
		);

		$weight = safestorebd_courier_contents_kg( isset( $package['contents'] ) ? $package['contents'] : array() );
		$zone   = safestorebd_courier_lane_label( $lane );
		$kg     = safestorebd_courier_kg_text( $weight );

		$rate = array(
			'id'        => $this->get_rate_id(),
			/* translators: 1: method name, 2: parcel weight, 3: delivery zone — "Delivery (Steadfast) – 2.40 kg, Outside Dhaka" */
			'label'     => sprintf( __( '%1$s – %2$s, %3$s', 'safestore-minimal' ), $this->title, $kg, $zone ),
			'cost'      => safestorebd_courier_charge( $weight, $lane, $this->get_table() ),
			'package'   => $package,
			// Shown on the order's shipping line in admin.
			'meta_data' => array(
				__( 'Delivery zone', 'safestore-minimal' ) => $zone,
				__( 'Parcel weight', 'safestore-minimal' ) => $kg,
			),
		);

		/**
		 * Filters the courier rate before it is offered, e.g. for a free-delivery promo.
		 *
		 * @param array  $rate    Arguments for WC_Shipping_Method::add_rate().
		 * @param string $lane    inside | suburb | outside.
		 * @param float  $weight  Parcel weight in kg.
		 * @param array  $package Shipping package.
		 */
		$this->add_rate( apply_filters( 'safestorebd_courier_rate', $rate, $lane, $weight, $package ) );
	}
}
