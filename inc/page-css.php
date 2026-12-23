<?php
function safestore_page_css( $handle, $file ) {
	static $done = array();
	if ( isset( $done[ $file ] ) ) {
		return;                       // never enqueue the same sheet twice
	}
	$path = get_template_directory() . '/css/' . $file;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$done[ $file ] = true;
	wp_enqueue_style(
		'safestore-' . $handle,
		get_template_directory_uri() . '/css/' . $file,
		array( 'safestore-minimal-style' ),   // always after the global shell
		(string) filemtime( $path )
	);
}

/**
 * A normal page that lists products through a WooCommerce shortcode (/deals/).
 * is_woocommerce() is false there, so the shop sheet and the .sft-shop wrapper
 * (index.php) have to be asked for: without them the grid is one column with
 * the browser's list indent and the pagination is a bulleted list.
 */
function safestore_is_product_list_page() {
	if ( ! function_exists( 'is_woocommerce' ) || ! is_page() || is_front_page() || is_page_template() ) {
		return false;
	}
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post ) {
		return false;
	}
	$shortcodes = array( 'products', 'sale_products', 'recent_products', 'featured_products', 'best_selling_products', 'top_rated_products', 'product_category' );
	foreach ( $shortcodes as $shortcode ) {
		if ( has_shortcode( $post->post_content, $shortcode ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'wp_enqueue_scripts', function () {

	$wc = function_exists( 'is_woocommerce' );

	// --- commerce ---------------------------------------------------------
	if ( $wc && is_product() ) {
		safestore_page_css( 'product', 'page-product.css' );
	}

	// Shop chrome. woocommerce.php wraps EVERY WooCommerce page — shop,
	// taxonomy archives AND single products — in .sft-shop-main > .sft-shop,
	// so single products need this sheet too: the related-products grid and
	// the PDP's own container are both styled through .sft-shop selectors.
	// is_woocommerce() = is_shop() || is_product_taxonomy() || is_product().
	if ( $wc && is_woocommerce() ) {
		safestore_page_css( 'shop', 'page-shop.css' );
	} elseif ( ( is_search() && 'post' !== get_query_var( 'post_type' ) ) || is_post_type_archive( 'product' ) ) {
		safestore_page_css( 'shop', 'page-shop.css' );
	} elseif ( safestore_is_product_list_page() ) {
		safestore_page_css( 'shop', 'page-shop.css' );
	}

	// Cart holds the generic WooCommerce table / form styling, so it is also
	// needed on checkout and on the My Account screens (orders, addresses).
	if ( $wc && ( is_cart() || is_checkout() || is_account_page() ) ) {
		safestore_page_css( 'cart', 'page-cart.css' );
	}
	if ( $wc && is_checkout() ) {
		safestore_page_css( 'checkout', 'page-checkout.css' );
	}

	// --- homepage ---------------------------------------------------------
	// Not is_home(): with a static front page that is the blog (/blog/),
	// which has its own sheet (css/page-blog.css via inc/blog.php).
	if ( is_front_page() || is_page_template( 'page-home.php' ) ) {
		safestore_page_css( 'home', 'page-home.css' );
	}

	// --- content pages ----------------------------------------------------
	// Bulk orders: the page is matched by slug (page-bulk-orders.php in the
	// template hierarchy) as well as by an assigned template.
	// is_page( 'bulk-orders' ) also matches the Bangla child /bn/bulk-orders/,
	// which uses the Bulk Landing template and its own sheets.
	$is_bulk_landing = function_exists( 'safestore_bl_is_landing' ) && safestore_bl_is_landing();
	if ( ! $is_bulk_landing && ( is_page_template( 'page-bulk-orders.php' ) || is_page( 'bulk-orders' ) ) ) {
		safestore_page_css( 'pages-shared', 'page-pages-shared.css' );
		safestore_page_css( 'bulk', 'page-bulk.css' );
	}

	$map = array(
		'page-about.php'            => 'about',
		'page-contact.php'          => 'contact',
		'page-faq.php'              => 'faq',
		'page-careers.php'          => 'careers',
		'page-shipping.php'         => 'shipping',
		'page-track-order.php'      => 'track-order',
		'page-sitemap.php'          => 'sitemap',
		'page-legal.php'            => 'policy',
		'page-privacy-policy.php'   => 'policy',
		'page-refund-policy.php'    => 'policy',
		'page-terms-of-service.php' => 'policy',
	);
	foreach ( $map as $template => $module ) {
		if ( is_page_template( $template ) ) {
			safestore_page_css( 'pages-shared', 'page-pages-shared.css' );
			safestore_page_css( $module, 'page-' . $module . '.css' );
			break;
		}
	}
}, 20 );
