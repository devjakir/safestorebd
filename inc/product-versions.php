<?php
// Product versions — shows separate products that are the same item (origin, rating) as options on the product page.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SAFESTORE_VERSION_GROUP = '_sft_version_group';
const SAFESTORE_VERSION_LABEL = '_sft_version_label';

// Published products of one group, cheapest first; "Hidden" ones count too, they are sold only through this option.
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

	$products = array_filter( array_map( 'wc_get_product', $ids ) );
	usort(
		$products,
		static function ( $a, $b ) {
			return array( (float) $a->get_price(), $a->get_id() ) <=> array( (float) $b->get_price(), $b->get_id() );
		}
	);

	return $products;
}

// True for a version that is left out of shop lists (catalog visibility "Hidden").
function safestore_version_is_hidden( $product ) {
	return $product instanceof WC_Product
		&& 'hidden' === $product->get_catalog_visibility()
		&& '' !== (string) $product->get_meta( SAFESTORE_VERSION_GROUP );
}

// Link of the listed product when a hidden version's page is open, otherwise ''.
function safestore_version_main_link() {
	$product = is_singular( 'product' ) ? wc_get_product( get_queried_object_id() ) : null;
	if ( ! safestore_version_is_hidden( $product ) ) {
		return '';
	}
	foreach ( safestore_versions_in_group( (string) $product->get_meta( SAFESTORE_VERSION_GROUP ) ) as $item ) {
		if ( 'hidden' !== $item->get_catalog_visibility() ) {
			return $item->get_permalink();
		}
	}
	return '';
}

// Google: a hidden version points to the listed product as the main page.
function safestore_version_canonical( $canonical ) {
	$main = safestore_version_main_link();
	return '' !== $main ? $main : $canonical;
}
add_filter( 'rank_math/frontend/canonical', 'safestore_version_canonical', 20 );

// Leaves hidden versions out of the XML sitemap.
function safestore_version_sitemap_entry( $url, $type, $object ) {
	$is_product = 'post' === $type && ! empty( $object->ID ) && 'product' === get_post_type( $object->ID );
	return $is_product && safestore_version_is_hidden( wc_get_product( $object->ID ) ) ? false : $url;
}
add_filter( 'rank_math/sitemap/entry', 'safestore_version_sitemap_entry', 20, 3 );

// Leaves hidden versions out of llms.txt.
function safestore_version_llms_posts( $posts ) {
	return array_values(
		array_filter(
			(array) $posts,
			static function ( $post ) {
				return ! ( $post instanceof WP_Post && 'product' === $post->post_type && safestore_version_is_hidden( wc_get_product( $post->ID ) ) );
			}
		)
	);
}
add_filter( 'rank_math/llms_txt/posts', 'safestore_version_llms_posts', 20 );

// WooCommerce drops the cart link of hidden products; put it back for versions.
function safestore_version_cart_link( $url, $cart_item ) {
	if ( '' === $url && safestore_version_is_hidden( wc_get_product( $cart_item['product_id'] ) ) ) {
		return $cart_item['data']->get_permalink( $cart_item );
	}
	return $url;
}
add_filter( 'woocommerce_cart_item_permalink', 'safestore_version_cart_link', 10, 2 );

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
			'description' => __( 'Give the same group name to every version of one product. Leave empty for none. Set catalog visibility to Hidden to sell a version only through this option, without its own card in the shop.', 'safestore-minimal' ),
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
