<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function safestore_seo_utility_page_ids() {
	$ids = array();
	if ( ! function_exists( 'wc_get_page_id' ) ) {
		return $ids;
	}

	foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
		$id = (int) wc_get_page_id( $page );
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}

	$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );
	if ( $hello instanceof WP_Post ) {
		$ids[] = (int) $hello->ID;
	}

	$compare = get_page_by_path( 'compare' );
	if ( $compare instanceof WP_Post ) {
		$ids[] = (int) $compare->ID;
	}

	return array_values( array_unique( array_filter( array_map( 'intval', apply_filters( 'safestore_seo_utility_page_ids', $ids ) ) ) ) );
}

function safestore_seo_rank_math_posts_to_exclude( $exclude ) {
	if ( ! is_array( $exclude ) ) {
		$exclude = array();
	}
	return array_values( array_unique( array_merge( array_map( 'intval', $exclude ), safestore_seo_utility_page_ids() ) ) );
}
add_filter( 'rank_math/sitemap/posts_to_exclude', 'safestore_seo_rank_math_posts_to_exclude' );
add_filter( 'rank_math/sitemap/exclude_post_ids', 'safestore_seo_rank_math_posts_to_exclude' );

function safestore_seo_rank_math_sitemap_entry( $url, $type, $object ) {
	if ( false === $url || 'post' !== $type || empty( $object->ID ) ) {
		return $url;
	}
	if ( in_array( (int) $object->ID, safestore_seo_utility_page_ids(), true ) ) {
		return false;
	}
	return $url;
}
add_filter( 'rank_math/sitemap/entry', 'safestore_seo_rank_math_sitemap_entry', 10, 3 );

function safestore_seo_should_noindex_request() {
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
		return true;
	}
	if ( function_exists( 'is_search' ) && is_search() ) {
		return true;
	}
	if ( function_exists( 'is_product_tag' ) && is_product_tag() ) {
		return true;
	}
	if ( is_page( 'compare' ) ) {
		return true;
	}
	if ( is_singular( 'post' ) ) {
		$slug = get_post_field( 'post_name', get_queried_object_id() );
		if ( 'hello-world' === $slug ) {
			return true;
		}
	}
	return false;
}

function safestore_seo_rank_math_robots( $robots ) {
	if ( safestore_seo_should_noindex_request() ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
	}
	return $robots;
}
add_filter( 'rank_math/frontend/robots', 'safestore_seo_rank_math_robots' );

function safestore_seo_wp_robots( $robots ) {
	if ( safestore_seo_should_noindex_request() ) {
		$robots['noindex'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'safestore_seo_wp_robots' );

function safestore_seo_is_junk_items_request() {
	$qs = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
	if ( '' === $qs ) {
		return false;
	}

	// Decode twice so single- and double-encoded slashes (%2F, %252F) both surface.
	$decoded = rawurldecode( rawurldecode( $qs ) );

	// Original campaign prefix — kept explicit for clarity in logs/greps.
	if ( preg_match( '#(?:^|&)items/#i', $decoded ) ) {
		return true;
	}

	// Generic junk: a slash anywhere in the query string with no "=" at all.
	if ( false === strpos( $decoded, '=' ) && false !== strpos( $decoded, '/' ) ) {
		return true;
	}

	// "?cate-4" / "?cate-1-108" spam: bare word-number key with no "=".
	if ( false === strpos( $decoded, '=' ) && preg_match( '#^[a-z]{2,20}(?:-\d+)+/?$#i', $decoded ) ) {
		return true;
	}

	return false;
}

// Path-style crawl spam like /shop/pg/58602333-4, answered with 410.
function safestore_seo_is_junk_path_request() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( '' !== $base && '/' !== $base && 0 === strpos( $path, $base ) ) {
		$path = '/' . ltrim( substr( $path, strlen( $base ) ), '/' );
	}

	return (bool) preg_match( '#^/shop/pg/\d+-\d+/?$#i', $path );
}

function safestore_seo_disable_canonical_for_junk_items( $redirect_url ) {
	if ( safestore_seo_is_junk_items_request() ) {
		return false;
	}
	return $redirect_url;
}
add_filter( 'redirect_canonical', 'safestore_seo_disable_canonical_for_junk_items', 0 );

function safestore_seo_gone_junk_item_urls() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! safestore_seo_is_junk_items_request() && ! safestore_seo_is_junk_path_request() ) {
		return;
	}

	status_header( 410 );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	header( 'Content-Type: text/plain; charset=UTF-8', true );
	echo 'Gone';
	exit;
}
add_action( 'init', 'safestore_seo_gone_junk_item_urls', 0 );

function safestore_seo_robots_txt( $output, $public ) {
	if ( ! $public ) {
		return $output;
	}

	// Robots.txt Disallow rules for /*?items/ removed (2026-08-20).
	// Blocking crawl prevented Googlebot from seeing the 410 responses,
	// so the spam URLs could never drop out of the index (GSC validation
	// kept failing). The 410 handler above is the real fix - crawling of
	// these URLs must remain allowed until they fall out of the index.

	return $output;
}
add_filter( 'robots_txt', 'safestore_seo_robots_txt', 99, 2 );

function safestore_seo_sitemap_nocache_headers() {
	if ( is_admin() || headers_sent() ) {
		return;
	}

	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( ! preg_match( '#/(sitemap_index\.xml|[a-z0-9_-]+-sitemap([0-9]+)?\.xml|wp-sitemap(-[a-z0-9_-]+)?\.xml)/?(\?|$)#i', $request_uri ) ) {
		return;
	}

	nocache_headers();
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
	header( 'Pragma: no-cache', true );
	header( 'X-LiteSpeed-Cache-Control: no-cache', true );
}
add_action( 'template_redirect', 'safestore_seo_sitemap_nocache_headers', 0 );

/**
 * Page cache purging.
 *
 * Until 2026-12 every product save and every stock movement ran "purge all", so
 * one order or one API sync emptied the cache of the whole site and the next
 * visitor of every page waited for PHP. Now:
 *  - someone edits a product or page in wp-admin            -> purge all (as before);
 *  - an order / API sync changes something shoppers see on
 *    other pages (price, stock status, name, image, ...)    -> purge all (as before);
 *  - only the stock quantity moved, or nothing changed      -> that product page only.
 */
function safestore_seo_purge_everything() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	if ( function_exists( 'rank_math_clear_cache' ) ) {
		rank_math_clear_cache();
	} elseif ( class_exists( '\\RankMath\\Helper' ) && method_exists( '\\RankMath\\Helper', 'clear_cache' ) ) {
		\RankMath\Helper::clear_cache();
	}

	// Response already on its way: let LiteSpeed queue the purge instead of losing it.
	if ( headers_sent() ) {
		add_filter( 'litespeed_delay_purge', '__return_true' );
	}
	do_action( 'litespeed_purge_all' );
}

/**
 * Fingerprint of everything a product shows outside its own stock quantity.
 *
 * @param WC_Product $product Parent (non-variation) product.
 * @return string
 */
function safestore_seo_product_fingerprint( $product ) {
	$one = static function ( $p ) {
		$from = $p->get_date_on_sale_from();
		$to   = $p->get_date_on_sale_to();
		return array(
			$p->get_status(),
			(string) $p->get_regular_price(),
			(string) $p->get_sale_price(),
			(string) $p->get_price(),
			$from ? $from->getTimestamp() : 0,
			$to ? $to->getTimestamp() : 0,
			$p->get_stock_status(),
			(int) $p->get_image_id(),
			$p->get_sku(),
		);
	};

	$data = array(
		$one( $product ),
		$product->get_type(),
		$product->get_name(),
		$product->get_slug(),
		$product->get_catalog_visibility(),
		$product->get_featured(),
		$product->get_menu_order(),
		$product->get_short_description(),
		$product->get_description(),
		$product->get_gallery_image_ids(),
		$product->get_category_ids(),
		$product->get_tag_ids(),
		taxonomy_exists( 'product_brand' ) ? wp_get_object_terms( $product->get_id(), 'product_brand', array( 'fields' => 'ids' ) ) : array(),
		(string) $product->get_average_rating(),
		(int) $product->get_review_count(),
		get_post_meta( $product->get_id(), '_sft_bulk_tiers', true ),
		get_post_meta( $product->get_id(), 'rank_math_title', true ),
		get_post_meta( $product->get_id(), 'rank_math_description', true ),
	);
	foreach ( $product->get_attributes() as $key => $attribute ) {
		$data[] = array( $key, is_object( $attribute ) ? $attribute->get_data() : $attribute );
	}
	foreach ( $product->get_children() as $child_id ) {
		$child  = wc_get_product( $child_id );
		$data[] = $child ? array( $child_id, $one( $child ), $child->get_attributes() ) : array( $child_id );
	}

	return md5( (string) wp_json_encode( $data ) );
}

function safestore_seo_purge_caches_on_content_change( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}

	$post_type = get_post_type( $post_id );
	if ( ! in_array( $post_type, array( 'product', 'page', 'post', 'product_variation' ), true ) ) {
		return;
	}

	// Pages, and any edit made by a person in wp-admin (including quick / bulk edit).
	$is_product = in_array( $post_type, array( 'product', 'product_variation' ), true );
	if ( ! $is_product || ! function_exists( 'wc_get_product' ) || ( is_admin() && current_user_can( 'edit_products' ) ) ) {
		safestore_seo_purge_everything();
		return;
	}

	// Orders, REST API and cron: decide once the request has written everything.
	$parent_id = 'product_variation' === $post_type ? (int) wp_get_post_parent_id( $post_id ) : $post_id;
	if ( $parent_id <= 0 ) {
		return;
	}
	do_action( 'litespeed_purge_post', $parent_id );

	if ( empty( $GLOBALS['safestore_seo_changed_products'] ) ) {
		$GLOBALS['safestore_seo_changed_products'] = array();
		// Before LiteSpeed sends its headers (shutdown, priority 0).
		add_action( 'shutdown', 'safestore_seo_purge_if_products_changed', -10 );
	}
	$GLOBALS['safestore_seo_changed_products'][ $parent_id ] = true;
}

function safestore_seo_purge_if_products_changed() {
	$ids = isset( $GLOBALS['safestore_seo_changed_products'] ) ? array_keys( (array) $GLOBALS['safestore_seo_changed_products'] ) : array();
	foreach ( $ids as $id ) {
		clean_post_cache( $id );
		$product = wc_get_product( $id );
		$new     = $product ? safestore_seo_product_fingerprint( $product ) : 'gone';
		if ( (string) get_post_meta( $id, '_sft_cache_fingerprint', true ) !== $new ) {
			// First sight of a product also lands here: one extra purge, never a stale page.
			if ( $product ) {
				update_post_meta( $id, '_sft_cache_fingerprint', $new );
			}
			safestore_seo_purge_everything();
		}
	}
}
add_action( 'save_post_product', 'safestore_seo_purge_caches_on_content_change', 20 );
add_action( 'save_post_page', 'safestore_seo_purge_caches_on_content_change', 20 );
add_action( 'woocommerce_update_product', 'safestore_seo_purge_caches_on_content_change', 20 );
foreach ( array( 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ) as $safestore_seo_stock_hook ) {
	add_action(
		$safestore_seo_stock_hook,
		function ( $product ) {
			if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
				safestore_seo_purge_caches_on_content_change( $product->get_id() );
			}
		},
		20
	);
}
unset( $safestore_seo_stock_hook );

function safestore_seo_home_structured_data() {
	if ( is_admin() || ! ( is_front_page() || is_page_template( 'page-home.php' ) ) ) {
		return;
	}

	if ( defined( 'RANK_MATH_VERSION' ) && ! apply_filters( 'safestore_seo_force_home_schema', false ) ) {
		// Rank Math typically owns Organization / WebSite when configured.
		return;
	}

	$site_name = wp_strip_all_tags( get_bloginfo( 'name' ) );
	$site_url  = home_url( '/' );
	$logo      = safestore_brand_logo_png();

	$graph = array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			array(
				'@type' => 'Organization',
				'@id'   => trailingslashit( $site_url ) . '#organization',
				'name'  => $site_name,
				'url'   => $site_url,
				'logo'  => array(
					'@type'  => 'ImageObject',
					'url'    => $logo['url'],
					'width'  => $logo['width'],
					'height' => $logo['height'],
				),
				'sameAs' => function_exists( 'safestore_social_urls' )
					? array_values( array_filter( array_intersect_key( safestore_social_urls(), array_flip( array( 'facebook', 'instagram', 'linkedin', 'youtube' ) ) ) ) )
					: array( 'https://www.facebook.com/safestorebd', 'https://www.instagram.com/safestorebd/', 'https://www.linkedin.com/company/safestorebd/', 'https://www.youtube.com/@SafeStoreBD' ),
			),
			array(
				'@type'           => 'WebSite',
				'@id'             => trailingslashit( $site_url ) . '#website',
				'url'             => $site_url,
				'name'            => $site_name,
				'publisher'       => array( '@id' => trailingslashit( $site_url ) . '#organization' ),
				'potentialAction' => array(
					'@type'       => 'SearchAction',
					'target'      => array(
						'@type'       => 'EntryPoint',
						'urlTemplate' => home_url( '/?s={search_term_string}&post_type=product' ),
					),
					'query-input' => 'required name=search_term_string',
				),
			),
		),
	);

	printf(
		'<script type="application/ld+json">%s</script>' . "\n",
		wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
	);
}
add_action( 'wp_head', 'safestore_seo_home_structured_data', 20 );

// Archive/term/post feeds waste crawl budget: unlink them and 301 to their page; /feed/ and /comments/feed/ stay.
remove_action( 'wp_head', 'feed_links_extra', 3 );

function safestore_seo_redirect_secondary_feeds() {
	if ( ! is_feed() || is_admin() ) {
		return;
	}
	if ( ! ( is_archive() || is_singular() || is_search() ) ) {
		return;
	}

	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$clean = preg_replace( '#/feed(?:/(?:rss2?|atom|rdf))?/?$#i', '/', $path );
	if ( null === $clean || $clean === $path ) {
		return;
	}

	$home   = wp_parse_url( home_url( '/' ) );
	$origin = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

	wp_safe_redirect( $origin . $clean, 301, 'SafeStoreBD SEO' );
	exit;
}
add_action( 'template_redirect', 'safestore_seo_redirect_secondary_feeds', 1 );
