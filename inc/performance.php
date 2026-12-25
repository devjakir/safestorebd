<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function safestore_perf_disable_emojis() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	add_filter( 'emoji_svg_url', '__return_false' );
}
add_action( 'init', 'safestore_perf_disable_emojis' );

function safestore_perf_clean_head() {
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
}
add_action( 'after_setup_theme', 'safestore_perf_clean_head' );

function safestore_perf_dequeue_dashicons() {
	if ( is_admin() || is_user_logged_in() ) {
		return;
	}
	wp_deregister_style( 'dashicons' );
}
add_action( 'wp_enqueue_scripts', 'safestore_perf_dequeue_dashicons', 100 );

function safestore_perf_maybe_dequeue_woocommerce_styles() {
	if ( is_admin() || ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	$needs_wc_styles = is_woocommerce()
		|| is_cart()
		|| is_checkout()
		|| is_account_page()
		|| is_page_template( 'page-home.php' );

	$needs_wc_styles = (bool) apply_filters( 'safestore_perf_needs_woocommerce_styles', $needs_wc_styles );

	if ( $needs_wc_styles ) {
		return;
	}

	$style_handles = array(
		'woocommerce-general',
		'woocommerce-layout',
		'woocommerce-smallscreen',
		'woocommerce-blocktheme',
		'wc-blocks-style',
		'wc-blocks-vendors-style',
	);
	foreach ( $style_handles as $handle ) {
		wp_dequeue_style( $handle );
	}
}
add_action( 'wp_enqueue_scripts', 'safestore_perf_maybe_dequeue_woocommerce_styles', 99 );

/**
 * Short content hash of a theme file, used as ?ver=.
 *
 * Not filemtime(): the Hostinger Git deploy rewrites every file, so after any
 * deploy all mtimes are equal and new. An mtime version made every visitor
 * download every sheet, script and image again after each deploy, and an mtime
 * comparison could not tell that a .min file was older than its source.
 */
function safestore_file_ver( $path ) {
	static $seen = array();
	if ( ! isset( $seen[ $path ] ) ) {
		$hash          = is_readable( $path ) ? md5_file( $path ) : false;
		$seen[ $path ] = $hash ? substr( $hash, 0, 10 ) : '';
	}
	return $seen[ $path ];
}

/**
 * Source hash => .min hash for every built file, written by `npm run minify`
 * (tools/minify-*.mjs; the GitHub Action runs it on every push).
 */
function safestore_perf_min_manifest() {
	static $manifest = null;
	if ( null === $manifest ) {
		$file     = get_template_directory() . '/assets/min-manifest.php';
		$loaded   = is_readable( $file ) ? include $file : array();
		$manifest = is_array( $loaded ) ? $loaded : array();
	}
	return $manifest;
}

/**
 * Serve the minified twin of a theme asset: css/foo.css -> css/foo.min.css,
 * js/foo.js -> js/foo.min.js, style.css -> style.min.css. Only when the source
 * is exactly the one the .min was built from (content hash in the manifest), so
 * a CSS edit without a rebuild ships unminified rather than stale.
 * SCRIPT_DEBUG always serves the source.
 */
function safestore_perf_min_asset_src( $src, $ext ) {
	if ( ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) || ! is_string( $src ) || '' === $src ) {
		return $src;
	}

	static $theme_uri = null, $theme_dir = null;
	if ( null === $theme_uri ) {
		$theme_uri = trailingslashit( get_template_directory_uri() );
		$theme_dir = trailingslashit( get_template_directory() );
	}

	// Compare without scheme so http/https (or Cloudflare rewrites) never matter.
	$bare_uri = preg_replace( '#^https?:#i', '', $theme_uri );
	$bare_src = preg_replace( '#^https?:#i', '', $src );
	if ( 0 !== strpos( $bare_src, $bare_uri ) ) {
		return $src;
	}

	$path_q = substr( $bare_src, strlen( $bare_uri ) );
	$parts  = explode( '?', $path_q, 2 );
	$rel    = $parts[0];
	$query  = isset( $parts[1] ) ? $parts[1] : '';

	if ( substr( $rel, - strlen( '.' . $ext ) ) !== '.' . $ext || substr( $rel, - strlen( '.min.' . $ext ) ) === '.min.' . $ext ) {
		return $src;
	}

	$source_ver = safestore_file_ver( $theme_dir . $rel );
	if ( '' === $source_ver ) {
		return $src;
	}

	$serve    = $rel;
	$ver      = $source_ver;
	$min_rel  = substr( $rel, 0, - strlen( '.' . $ext ) ) . '.min.' . $ext;
	$manifest = safestore_perf_min_manifest();
	if ( isset( $manifest[ $rel ][1] ) && $manifest[ $rel ][0] === $source_ver && is_readable( $theme_dir . $min_rel ) ) {
		$serve = $min_rel;
		$ver   = $manifest[ $rel ][1];
	}

	parse_str( $query, $args );
	$args['ver'] = $ver;

	return add_query_arg( $args, $theme_uri . $serve );
}

function safestore_perf_style_loader_src( $src ) {
	return is_admin() ? $src : safestore_perf_min_asset_src( $src, 'css' );
}
add_filter( 'style_loader_src', 'safestore_perf_style_loader_src', 20 );

function safestore_perf_script_loader_src( $src ) {
	return is_admin() ? $src : safestore_perf_min_asset_src( $src, 'js' );
}
add_filter( 'script_loader_src', 'safestore_perf_script_loader_src', 20 );

function safestore_perf_async_style_handles() {
	$handles = array(
		'safestore-whatsapp-chat',
		'safestore-cart-toast',
		'safestore-copy-to-clipboard',
		'safestore-product-compare',
		// Nothing in the first screen needs these: the back-to-top button and the
		// mobile sticky bar start hidden (aria-hidden / [hidden] + style.css
		// guards), the lightbox and the desktop hover zoom only matter on
		// interaction. footer.css stays blocking on purpose: on short pages
		// (account, wishlist, 404) the footer is inside the first screen and
		// loading it async measured CLS 0.17-0.68 there.
		'safestore-back-to-top',
		'safestore-pdp-sticky-bar',
		'safestore-minimal-pdp-zoom',
		'photoswipe',
		'photoswipe-default-skin',
		'wc-blocks-style',
		'wc-blocks-vendors-style',
		'woocommerce-blocktheme',
	);

	// WooCommerce's own sheets lay out the product gallery/summary columns and
	// the archive grid; loading them async there re-flowed the whole product
	// block once they arrived (PSI desktop CLS 0.283 on single product pages).
	$needs_sync_wc = class_exists( 'WooCommerce' )
		&& ( is_cart() || is_checkout() || is_account_page()
			|| ( function_exists( 'is_product' ) && is_product() )
			|| ( function_exists( 'is_shop' ) && is_shop() )
			|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) );

	if ( ! $needs_sync_wc ) {
		$handles = array_merge(
			$handles,
			array(
				'woocommerce-general',
				'woocommerce-layout',
				'woocommerce-smallscreen',
			)
		);
	}

	return array_values( array_unique( (array) apply_filters( 'safestore_perf_async_style_handles', $handles ) ) );
}

function safestore_perf_style_loader_tag( $html, $handle, $href, $media ) {
	unset( $media );

	if ( is_admin() || is_feed() ) {
		return $html;
	}

	if ( ! in_array( $handle, safestore_perf_async_style_handles(), true ) ) {
		return $html;
	}

	if ( false !== strpos( $html, 'onload=' ) ) {
		return $html;
	}

	$async = preg_replace(
		'/\smedia=(["\'])[^"\']*\1/i',
		' media="print" onload="this.media=\'all\'"',
		$html,
		1
	);

	if ( ! is_string( $async ) || $async === $html ) {
		$async = str_replace(
			"rel='stylesheet'",
			"rel='stylesheet' media=\"print\" onload=\"this.media='all'\"",
			$html
		);
		if ( $async === $html ) {
			$async = str_replace(
				'rel="stylesheet"',
				'rel="stylesheet" media="print" onload="this.media=\'all\'"',
				$html
			);
		}
	}

	$noscript = sprintf(
		'<noscript><link rel="stylesheet" href="%s" /></noscript>' . "\n",
		esc_url( $href )
	);

	return $async . $noscript;
}
add_filter( 'style_loader_tag', 'safestore_perf_style_loader_tag', 10, 4 );

function safestore_perf_jquery_loading() {
	if ( is_admin() ) {
		return;
	}

	$scripts = wp_scripts();
	if ( isset( $scripts->registered['jquery'] ) ) {
		$scripts->registered['jquery']->deps = array_values(
			array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) )
		);
	}

	wp_dequeue_script( 'jquery-migrate' );
	wp_deregister_script( 'jquery-migrate' );

	// Filter pages: HUSKY's ~20 scripts are jQuery plugins printed blocking. They
	// cannot simply be deferred — front.js binds on jQuery ready, which can fire
	// between deferred scripts (before checkbox.js / radio.js define their
	// helpers) — so jQuery stays blocking there. Everywhere else HUSKY is
	// dequeued (inc/shop-filter.php) and jQuery really defers.
	if ( function_exists( 'safestore_minimal_husky_assets_needed' ) && safestore_minimal_husky_assets_needed() && shortcode_exists( 'woof' ) ) {
		return;
	}

	// Contact page: the template prints the Fluent Forms script late and blocking, so jQuery must be ready before it.
	if ( is_page( 'contact' ) ) {
		return;
	}

	// Only jquery-core carries a src. `jquery` is a dependency-only alias, and
	// WP 6.3+ emits a _doing_it_wrong notice if a strategy is set on it.
	if ( version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
		wp_script_add_data( 'jquery-core', 'strategy', 'defer' );
	}
}
add_action( 'wp_enqueue_scripts', 'safestore_perf_jquery_loading', 1 );

function safestore_perf_defer_script_handles() {
	return array(
		'safestore-minimal-header-search-cat',
		'safestore-minimal-hero-slider',
		'safestore-minimal-shop-cards',
		'safestore-minimal-pdp-gallery',
		'safestore-copy-to-clipboard',
		'safestore-whatsapp-chat',
		'safestore-cart-toast',
		'safestore-footwear-sizing',
		'safestore-pdp-actions',
		'safestore-product-compare',
		'cartflows-cart-abandonment-tracking',
	);
}

function safestore_perf_script_loader_tag( $tag, $handle, $src ) {
	unset( $src );

	if ( is_admin() ) {
		return $tag;
	}

	if ( ! in_array( $handle, safestore_perf_defer_script_handles(), true ) ) {
		return $tag;
	}

	if ( false !== strpos( $tag, ' defer' ) || false !== strpos( $tag, " strategy='defer'" ) || false !== strpos( $tag, 'strategy="defer"' ) ) {
		return $tag;
	}

	return str_replace( ' src', ' defer src', $tag );
}
add_filter( 'script_loader_tag', 'safestore_perf_script_loader_tag', 10, 3 );

function safestore_perf_script_args( $args = true ) {
	if ( ! is_array( $args ) ) {
		$args = array( 'in_footer' => (bool) $args );
	}
	if ( version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
		$args['strategy'] = 'defer';
	}
	return $args;
}

function safestore_perf_preload_lcp() {
	if ( is_admin() ) {
		return;
	}

	if ( is_page_template( 'page-home.php' ) || is_front_page() ) {
		// Exactly the image slide 1 renders (theme hero artwork) —
		// templates/home/hero-slider.php reads the same helper.
		$hero = function_exists( 'safestore_hero_first_slide_image' ) ? safestore_hero_first_slide_image() : null;
		if ( is_array( $hero ) && ! empty( $hero['src'] ) ) {
			printf(
				'<link rel="preload" as="image" href="%1$s" fetchpriority="high"%2$s%3$s />' . "\n",
				esc_url( $hero['src'] ),
				! empty( $hero['srcset'] ) ? ' imagesrcset="' . esc_attr( $hero['srcset'] ) . '"' : '',
				( ! empty( $hero['srcset'] ) && ! empty( $hero['sizes'] ) ) ? ' imagesizes="' . esc_attr( $hero['sizes'] ) . '"' : ''
			);
			return;
		}
	}

	// Product pages: the main gallery image is the LCP element, not the logo.
	if ( function_exists( 'is_product' ) && is_product() ) {
		$product  = wc_get_product( get_queried_object_id() );
		$image_id = $product ? (int) $product->get_image_id() : 0;
		if ( $image_id ) {
			$size   = 'woocommerce_single';
			$src    = wp_get_attachment_image_src( $image_id, $size );
			$srcset = wp_get_attachment_image_srcset( $image_id, $size );
			$sizes  = wp_get_attachment_image_sizes( $image_id, $size );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				printf(
					'<link rel="preload" as="image" href="%1$s" fetchpriority="high"%2$s%3$s />' . "\n",
					esc_url( $src[0] ),
					$srcset ? ' imagesrcset="' . esc_attr( $srcset ) . '"' : '',
					( $srcset && $sizes ) ? ' imagesizes="' . esc_attr( $sizes ) . '"' : ''
				);
				return;
			}
		}
	}

	$logo = safestore_brand_logo_svg();
	printf(
		'<link rel="preload" as="image" href="%s" type="image/svg+xml" />' . "\n",
		esc_url( $logo['url'] )
	);
}
add_action( 'wp_head', 'safestore_perf_preload_lcp', 2 );

function safestore_perf_defer_vendor_scripts() {
	if ( is_admin() || version_compare( get_bloginfo( 'version' ), '6.3', '<' ) ) {
		return;
	}

	$handles = array(
		'sourcebuster-js',
		'wc-order-attribution',
		'js-cookie',
		'jquery-blockui',
		'jquery-cookie',
		'wc-add-to-cart',
		'wc-cart-fragments',
		'woocommerce',
		// Only needed by wc-add-to-cart-variation (already deferred) on product
		// pages; they were the last render-blocking scripts in <head>. WordPress
		// keeps them blocking automatically if any dependent is blocking.
		'underscore',
		'wp-util',
	);

	$scripts = wp_scripts();
	foreach ( $handles as $handle ) {
		// Aliases (no src, e.g. WC 10+'s js-cookie / jquery-blockui shims) cannot
		// take a strategy — WordPress logs a _doing_it_wrong notice for them.
		if ( wp_script_is( $handle, 'registered' ) && ! empty( $scripts->registered[ $handle ]->src ) ) {
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'safestore_perf_defer_vendor_scripts', 100 );

/**
 * PixelYourSite ships its own js-cookie 2.1.3 (js-cookie-pys) next to
 * WooCommerce's 2.1.4 (wc-js-cookie) — same library and API (window.Cookies),
 * downloaded twice. Turn the PYS handle into an alias of WooCommerce's copy so
 * anything that depends on it still gets window.Cookies, from one file.
 */
function safestore_perf_dedupe_js_cookie() {
	if ( is_admin() ) {
		return;
	}
	$scripts = wp_scripts();
	if ( empty( $scripts->registered['js-cookie-pys'] ) || empty( $scripts->registered['wc-js-cookie'] ) ) {
		return;
	}
	$pys       = $scripts->registered['js-cookie-pys'];
	$pys->src  = false; // alias: prints nothing itself
	$pys->deps = array_values( array_unique( array_merge( array( 'wc-js-cookie' ), (array) $pys->deps ) ) );
}
add_action( 'wp_enqueue_scripts', 'safestore_perf_dedupe_js_cookie', 999 );

/**
 * PixelYourSite registers its scripts without a loading strategy. A single
 * blocking dependent makes WordPress print jQuery (and wc-js-cookie) blocking
 * in <head> for the whole page, so defer PYS too: public.js only binds on
 * DOM ready / jQuery events, and its pysOptions inline data is printed before
 * the tag regardless of strategy.
 */
function safestore_perf_defer_pys_scripts() {
	if ( is_admin() || version_compare( get_bloginfo( 'version' ), '6.3', '<' ) ) {
		return;
	}
	$scripts = wp_scripts();
	foreach ( array( 'pys', 'jquery-bind-first', 'js-sha256' ) as $handle ) {
		if ( wp_script_is( $handle, 'registered' ) && ! empty( $scripts->registered[ $handle ]->src ) ) {
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'safestore_perf_defer_pys_scripts', 100 );


function safestore_perf_is_delayed_third_party_src( $src ) {
	if ( ! is_string( $src ) || '' === $src ) {
		return false;
	}

	return (bool) preg_match(
		'#connect\.facebook\.net|fbevents\.js|facebook\.com/tr|googletagmanager\.com|google-analytics\.com|gtag/js|static\.cloudflareinsights\.com/beacon#i',
		$src
	);
}

/**
 * PixelYourSite handles that may wait for the first interaction. PYS injects
 * fbevents.js (+ config) and gtag/js itself from public.js, so the only way to
 * keep ~400 KB of pixel code out of the initial load is to delay PYS. Not on
 * cart, checkout and the thank-you page: InitiateCheckout / Purchase must fire
 * even for a visitor who leaves at once.
 */
function safestore_perf_delayed_pys_handles() {
	$delay = ! ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) );
	$delay = (bool) apply_filters( 'safestore_perf_delay_pys', $delay );

	return $delay ? array( 'jquery-bind-first', 'js-sha256', 'pys' ) : array();
}

function safestore_perf_delay_third_party_script_tag( $tag, $handle, $src ) {
	if ( is_admin() ) {
		return $tag;
	}

	if ( ! safestore_perf_is_delayed_third_party_src( $src ) && ! in_array( $handle, safestore_perf_delayed_pys_handles(), true ) ) {
		return $tag;
	}

	if ( false !== strpos( $tag, 'data-sft-delay' ) ) {
		return $tag;
	}

	// Keep WordPress' inline before/after data (e.g. pysOptions) around the stub.
	$stub = sprintf( '<script type="text/plain" data-sft-delay data-src="%s"></script>', esc_url( $src ) );
	$out  = preg_replace( '#<script\b[^>]*\ssrc=[^>]*>\s*</script>#i', $stub, $tag, 1, $count );

	return ( is_string( $out ) && $count ) ? $out : $stub . "\n";
}
add_filter( 'script_loader_tag', 'safestore_perf_delay_third_party_script_tag', 40, 3 );

function safestore_perf_delay_third_party_boot() {
	if ( is_admin() ) {
		return;
	}
	?>
<script id="sft-delay-third-party">
(function(){
	var loaded=false, queue=[];
	/* Theme code tracks through this: queued until fbq/gtag exist, then flushed. */
	window.sftTrack=function(fb,ga,params){
		params=params||{};
		if((typeof window.fbq==='function'&&window.fbq.loaded)||typeof window.gtag==='function'){
			try{if(fb){window.fbq('track',fb,params);}}catch(e){}
			try{if(ga){window.gtag('event',ga,params);}}catch(e){}
			return;
		}
		queue.push([fb,ga,params]);boot();poll();
	};
	var polling=false;
	function poll(){if(!polling){polling=true;flush(40);}}
	function flush(tries){
		if(!queue.length){polling=false;return;}
		var hasFb=typeof window.fbq==='function'&&window.fbq.loaded, hasGa=typeof window.gtag==='function';
		if(!(hasFb||hasGa)){
			if(tries>0){setTimeout(function(){flush(tries-1);},250);}else{polling=false;}
			return;
		}
		polling=false;
		var q=queue;queue=[];
		for(var i=0;i<q.length;i++){
			try{if(q[i][0]&&typeof window.fbq==='function'){window.fbq('track',q[i][0],q[i][2]);}}catch(e){}
			try{if(q[i][1]&&typeof window.gtag==='function'){window.gtag('event',q[i][1],q[i][2]);}}catch(e){}
		}
	}
	function inject(){
		var nodes=document.querySelectorAll('script[type="text/plain"][data-sft-delay]');
		for(var i=0;i<nodes.length;i++){
			var s=nodes[i], n=document.createElement('script');
			/* async=false keeps document order for dynamically added scripts (PYS needs its deps first). */
			n.async=false;
			if(s.getAttribute('data-src')){n.src=s.getAttribute('data-src');}
			else{n.text=s.textContent;}
			document.body.appendChild(n);
		}
		poll();
	}
	function boot(){
		if(loaded){return;}
		loaded=true;
		/* Deferred scripts (jQuery, js-cookie) have run once DOMContentLoaded fired. */
		if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',inject);}
		else{inject();}
	}
	var events=['scroll','pointerdown','keydown','touchstart'];
	for(var e=0;e<events.length;e++){
		window.addEventListener(events[e],boot,{once:true,passive:true});
	}
	/* Nobody interacted: load ~3 s after the page finished loading, so quick ad visitors still send PageView. */
	function later(){setTimeout(boot,3000);}
	if(document.readyState==='complete'){later();}else{window.addEventListener('load',later);}
})();
</script>
	<?php
}
add_action( 'wp_footer', 'safestore_perf_delay_third_party_boot', 1 );

/**
 * 1-based slot of the current product card inside the MAIN shop/category loop
 * while it is one of the first SAFESTORE_EAGER_CARDS cards, else 0. Related,
 * upsell and shortcode loops (wc loop name / is_shortcode) never count.
 */
function safestore_minimal_eager_card_slot() {
	static $printed = 0;

	if ( ! function_exists( 'wc_get_loop_prop' ) || ! ( is_shop() || is_product_taxonomy() ) || is_search() ) {
		return 0;
	}
	if ( wc_get_loop_prop( 'is_shortcode' ) || '' !== (string) wc_get_loop_prop( 'name' ) ) {
		return 0;
	}

	$limit = (int) apply_filters( 'safestore_eager_card_images', 2 );
	if ( $printed >= $limit ) {
		return 0;
	}

	return ++$printed;
}

function safestore_perf_attachment_image_attributes( $attr, $attachment, $size ) {
	unset( $attachment, $size );

	if ( empty( $attr['decoding'] ) ) {
		$attr['decoding'] = 'async';
	}

	// An image marked high priority is the first-screen photo (landing pages): never lazy.
	if ( empty( $attr['loading'] ) && isset( $attr['fetchpriority'] ) && 'high' === $attr['fetchpriority'] ) {
		$attr['loading'] = 'eager';
	}

	// First product image on a PDP can stay eager; loops should lazy-load.
	if ( empty( $attr['loading'] ) ) {
		if ( function_exists( 'is_product' ) && is_product() && empty( $GLOBALS['safestore_perf_pdp_main_image_done'] ) ) {
			$attr['loading']       = 'eager';
			$attr['fetchpriority'] = 'high';
			$GLOBALS['safestore_perf_pdp_main_image_done'] = true;
		} else {
			$attr['loading'] = 'lazy';
		}
	}

	if ( empty( $attr['sizes'] ) && ! empty( $attr['srcset'] ) ) {
		// Two-column shop cards on phones ≈ 50vw; single column under 480px handled by CSS.
		$attr['sizes'] = '(max-width: 480px) 92vw, (max-width: 820px) 46vw, (max-width: 1080px) 30vw, 280px';
	}

	return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'safestore_perf_attachment_image_attributes', 20, 3 );

function safestore_perf_cart_fragment_params( $params ) {
	if ( ! is_array( $params ) ) {
		return $params;
	}
	// Default WC uses a short refresh; stretching it reduces background work.
	$params['request_timeout'] = isset( $params['request_timeout'] ) ? max( (int) $params['request_timeout'], 5000 ) : 5000;
	return $params;
}
add_filter( 'woocommerce_get_script_data', function ( $params, $handle ) {
	if ( 'wc-cart-fragments' === $handle && is_array( $params ) ) {
		return safestore_perf_cart_fragment_params( $params );
	}
	return $params;
}, 20, 2 );

function safestore_perf_reduced_motion_hint() {
	echo "<style id=\"sft-perf-reduced-motion\">@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}}</style>\n";
}
add_action( 'wp_head', 'safestore_perf_reduced_motion_hint', 1 );
