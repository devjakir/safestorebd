<?php
// Product versions — shows separate products that are the same item (origin, rating) as options on the product page.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SAFESTORE_VERSION_GROUP = '_sft_version_group';
const SAFESTORE_VERSION_LABEL = '_sft_version_label';

// Published, visible products of one group, cheapest first.
function safestore_versions_in_group( $group ) {
	if ( '' === $group ) {
		return array();
	}

	$ids = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'has_password'   => false,
			'fields'         => 'ids',
			'posts_per_page' => 8,
			'no_found_rows'  => true,
			'meta_key'       => SAFESTORE_VERSION_GROUP,
			'meta_value'     => $group,
		)
	);

	$products = array_filter(
		array_map( 'wc_get_product', $ids ),
		static function ( $item ) {
			return $item && $item->is_visible();
		}
	);
	usort(
		$products,
		static function ( $a, $b ) {
			return array( (float) $a->get_price(), $a->get_id() ) <=> array( (float) $b->get_price(), $b->get_id() );
		}
	);

	return $products;
}

// Version links under the price; nothing is printed unless the group has two or more products.
function safestore_versions_render() {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$versions = safestore_versions_in_group( (string) $product->get_meta( SAFESTORE_VERSION_GROUP ) );
	if ( count( $versions ) < 2 ) {
		return;
	}

	echo '<nav class="sft-versions" aria-label="' . esc_attr__( 'Product versions', 'safestore-minimal' ) . '">';
	echo '<p class="sft-versions__title">' . esc_html__( 'Choose version', 'safestore-minimal' ) . '</p><ul class="sft-versions__list">';

	foreach ( $versions as $item ) {
		do_action( 'litespeed_tag_add_post', $item->get_id() );

		$label = (string) $item->get_meta( SAFESTORE_VERSION_LABEL );
		$label = '' !== $label ? $label : $item->get_name();
		$note  = $item->is_in_stock() ? '' : __( 'Out of stock', 'safestore-minimal' );
		if ( '' === $note && '' !== $item->get_price() ) {
			$note = wc_price( wc_get_price_to_display( $item ) );
		}

		printf(
			'<li><a class="sft-versions__item" href="%1$s"%2$s><span class="sft-versions__label">%3$s</span> <span class="sft-versions__price">%4$s</span></a></li>',
			esc_url( $item->get_permalink() ),
			$item->get_id() === $product->get_id() ? ' aria-current="page"' : '',
			esc_html( $label ),
			wp_kses_post( $note )
		);
	}

	echo '</ul></nav>';
}
add_action( 'woocommerce_single_product_summary', 'safestore_versions_render', 12 );

// Product data → Linked Products: group key and option name.
function safestore_versions_admin_fields() {
	echo '<div class="options_group">';
	woocommerce_wp_text_input(
		array(
			'id'          => SAFESTORE_VERSION_GROUP,
			'label'       => __( 'Version group', 'safestore-minimal' ),
			'placeholder' => 'solex-super',
			'description' => __( 'Give the same group name to every version of one product. Leave empty for none.', 'safestore-minimal' ),
			'desc_tip'    => true,
		)
	);
	woocommerce_wp_text_input(
		array(
			'id'          => SAFESTORE_VERSION_LABEL,
			'label'       => __( 'Version name', 'safestore-minimal' ),
			'placeholder' => 'Made in Bangladesh',
			'description' => __( 'Shown on the option customers tap.', 'safestore-minimal' ),
			'desc_tip'    => true,
		)
	);
	echo '</div>';
}
add_action( 'woocommerce_product_options_related', 'safestore_versions_admin_fields' );

// Saves the two fields; WooCommerce has already checked the nonce and edit_post capability here.
function safestore_versions_save( $product ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	if ( ! isset( $_POST[ SAFESTORE_VERSION_GROUP ], $_POST[ SAFESTORE_VERSION_LABEL ] ) ) {
		return;
	}
	$group = sanitize_title( sanitize_text_field( wp_unslash( $_POST[ SAFESTORE_VERSION_GROUP ] ) ) );
	$label = sanitize_text_field( wp_unslash( $_POST[ SAFESTORE_VERSION_LABEL ] ) );
	// phpcs:enable

	$product->update_meta_data( SAFESTORE_VERSION_GROUP, $group );
	$product->update_meta_data( SAFESTORE_VERSION_LABEL, $label );

	foreach ( safestore_versions_in_group( $group ) as $item ) {
		do_action( 'litespeed_purge_post', $item->get_id() );
	}
}
add_action( 'woocommerce_admin_process_product_object', 'safestore_versions_save' );
