<?php
/**
 * Shop / category archive SEO.
 *
 * 1. Filtered and sorted archive URLs (HUSKY /swoof/…, ?swoof=1, ?orderby=,
 *    ?min_price=, ?filter_color=, ?pa_size=, ?stock=…) get "noindex, follow"
 *    and a canonical that points at the clean category (or shop) URL.
 *    Before this, /swoof/ pages were indexable with a canonical to the home
 *    page, and ?swoof=1 pages had a canonical to /shop/.
 *
 * 2. Category / brand descriptions can be split with <!--more-->:
 *    the part before it stays in the header above the products (short intro),
 *    the part after it renders below the sidebar + grid as a buying guide.
 *    Descriptions without <!--more--> behave exactly as before.
 *
 * @package safestore-minimal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Query-string keys that only filter or re-order an archive.
 *
 * @return string[]
 */
function safestore_seo_archive_filter_keys() {
	return (array) apply_filters(
		'safestore_seo_archive_filter_keys',
		array( 'swoof', 'orderby', 'order', 'min_price', 'max_price', 'rating_filter', 'stock', 'onsales', 'product_visibility', 'woof_text', 'woof_author', 'really_curr_tax', 'paged_swoof' )
	);
}

/**
 * True when the current request is a filtered or sorted shop / category view.
 */
function safestore_seo_is_filtered_archive() {
	static $result = null;
	if ( null !== $result ) {
		return $result;
	}
	$result = false;

	if ( is_admin() || ! function_exists( 'is_shop' ) ) {
		return $result;
	}

	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( false !== strpos( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/swoof/' ) ) {
		$result = true;
		return $result;
	}

	if ( ! ( is_shop() || is_product_taxonomy() ) ) {
		return $result;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the URL.
	foreach ( array_keys( $_GET ) as $key ) {
		$key = strtolower( (string) $key );
		if ( in_array( $key, safestore_seo_archive_filter_keys(), true )
			|| 0 === strpos( $key, 'filter_' )
			|| 0 === strpos( $key, 'query_type_' )
			|| 0 === strpos( $key, 'pa_' ) ) {
			$result = true;
			break;
		}
	}

	return $result;
}

/**
 * Clean URL of the archive behind a filtered view: the category / brand
 * (HUSKY knows the term on /swoof/ URLs), otherwise the shop page.
 */
function safestore_seo_filtered_archive_canonical() {
	$term = function_exists( 'safestore_minimal_shop_current_term' ) ? safestore_minimal_shop_current_term() : null;
	if ( $term instanceof WP_Term ) {
		$link = get_term_link( $term );
		if ( ! is_wp_error( $link ) ) {
			return $link;
		}
	}
	return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
}

function safestore_seo_archive_rank_math_robots( $robots ) {
	if ( safestore_seo_is_filtered_archive() ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
	}
	return $robots;
}
add_filter( 'rank_math/frontend/robots', 'safestore_seo_archive_rank_math_robots', 20 );

function safestore_seo_archive_wp_robots( $robots ) {
	if ( safestore_seo_is_filtered_archive() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['index'] );
	}
	return $robots;
}
add_filter( 'wp_robots', 'safestore_seo_archive_wp_robots', 20 );

function safestore_seo_archive_canonical( $canonical ) {
	if ( safestore_seo_is_filtered_archive() ) {
		return safestore_seo_filtered_archive_canonical();
	}
	return $canonical;
}
add_filter( 'rank_math/frontend/canonical', 'safestore_seo_archive_canonical', 20 );

/**
 * Header for crawlers that skip HTML (and for LiteSpeed-cached copies).
 */
function safestore_seo_archive_robots_header() {
	if ( ! headers_sent() && safestore_seo_is_filtered_archive() ) {
		header( 'X-Robots-Tag: noindex, follow', false );
	}
}
add_action( 'template_redirect', 'safestore_seo_archive_robots_header', 5 );

/**
 * Split a term description at <!--more-->.
 *
 * @param int $term_id Term ID.
 * @return array{0:string,1:string} Intro HTML, guide HTML (guide may be '').
 */
function safestore_seo_term_description_parts( $term_id ) {
	$raw = (string) term_description( (int) $term_id );
	if ( '' === trim( $raw ) ) {
		return array( '', '' );
	}

	$parts = preg_split( '/<!--\s*more\s*-->/i', $raw, 2 );
	if ( count( $parts ) < 2 ) {
		return array( $raw, '' );
	}

	// wpautop() may leave a dangling <p> / </p> on either side of the marker.
	$intro = preg_replace( '#<p>\s*$#i', '', trim( $parts[0] ) );
	$guide = preg_replace( '#^\s*</p>#i', '', trim( $parts[1] ) );
	$intro = force_balance_tags( (string) $intro );
	$guide = force_balance_tags( (string) $guide );

	return array( trim( $intro ), trim( $guide ) );
}

/**
 * Buying guide below the product grid on category / brand pages
 * (first page only, never on filtered views).
 */
function safestore_seo_archive_guide() {
	if ( ! function_exists( 'is_product_taxonomy' ) || ! is_product_taxonomy() || is_paged() || is_search() || safestore_seo_is_filtered_archive() ) {
		return;
	}

	$term = function_exists( 'safestore_minimal_shop_current_term' ) ? safestore_minimal_shop_current_term() : null;
	if ( ! ( $term instanceof WP_Term ) ) {
		return;
	}

	list( , $guide ) = safestore_seo_term_description_parts( $term->term_id );
	if ( '' === $guide ) {
		return;
	}

	echo '<section class="sft-shop-seo sft-shop-guide" aria-label="' . esc_attr( sprintf( /* translators: %s: category name */ __( '%s buying guide', 'safestore-minimal' ), $term->name ) ) . '"><div class="sft-shop-seo__inner">' . wp_kses_post( $guide ) . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'safestore_after_shop_layout', 'safestore_seo_archive_guide', 25 );

/**
 * Allow post-level HTML (h2/h3, tables, lists) in product category and brand
 * descriptions so the buying guides keep their structure. WordPress strips
 * term descriptions down to inline tags (wp_filter_kses on
 * pre_term_description) by default; for these taxonomies we run
 * wp_filter_post_kses instead — the same sanitiser used for post content.
 *
 * @param string $value    Slashed description.
 * @param string $taxonomy Taxonomy.
 * @return string
 */
function safestore_seo_term_description_kses( $value, $taxonomy = '' ) {
	$taxonomies = (array) apply_filters( 'safestore_seo_html_description_taxonomies', array( 'product_cat', 'product_brand' ) );
	if ( in_array( $taxonomy, $taxonomies, true ) && false !== has_filter( 'pre_term_description', 'wp_filter_kses' ) ) {
		remove_filter( 'pre_term_description', 'wp_filter_kses' );
		add_filter( 'pre_term_description', 'safestore_seo_restore_term_description_kses', 11 );
		return wp_filter_post_kses( $value );
	}
	return $value;
}
add_filter( 'pre_term_description', 'safestore_seo_term_description_kses', 5, 2 );

/** Put the core filter back after our save so other taxonomies keep the default. */
function safestore_seo_restore_term_description_kses( $value ) {
	remove_filter( 'pre_term_description', 'safestore_seo_restore_term_description_kses', 11 );
	add_filter( 'pre_term_description', 'wp_filter_kses' );
	return $value;
}
