<?php
/**
 * Browser cache headers for public pages.
 *
 * PixelYourSite opens a PHP session on every page view, and PHP then adds
 * "Cache-Control: no-store" to the response. LiteSpeed stores that header with
 * the cached copy, so phones could never use the back/forward cache: each tap on
 * "Back" loaded the page again. The session (and the tracking that uses it) is
 * left alone; only the header is replaced, and only on public pages for visitors
 * who are not logged in. Cart, checkout, account and order pages keep no-store.
 *
 * @package safestore-minimal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function safestore_is_public_cacheable_page() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$public = in_array( $method, array( 'GET', 'HEAD' ), true )
		&& ! is_user_logged_in()
		&& ! is_admin()
		&& ! is_404()
		&& ! is_feed()
		&& ! is_preview()
		&& ! is_customize_preview()
		&& ! post_password_required()
		&& ! ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE )
		&& ! is_page( array( 'track-order' ) );

	if ( $public && function_exists( 'is_cart' ) ) {
		$public = ! is_cart() && ! is_checkout() && ! is_account_page() && ! is_wc_endpoint_url();
	}

	return (bool) apply_filters( 'safestore_is_public_cacheable_page', $public );
}

function safestore_replace_session_nostore_header() {
	if ( headers_sent() || ! safestore_is_public_cacheable_page() ) {
		return;
	}

	// Only undo what PHP's session code added (its fixed 1981 Expires date).
	if ( false === strpos( implode( "\n", headers_list() ), 'Expires: Thu, 19 Nov 1981' ) ) {
		return;
	}

	header( 'Cache-Control: no-cache, must-revalidate, max-age=0', true );
	header_remove( 'Expires' );
	header_remove( 'Pragma' );
}
add_action( 'template_redirect', 'safestore_replace_session_nostore_header', 99 );

/**
 * On "Back" the browser shows its own copy: either the frozen page (bfcache) or
 * the HTML it stored earlier. If the cart (or, for a frozen page, the wishlist /
 * compare list) changed on another page meanwhile, reload once so the header
 * counts and the account link are right. A reload is not a back/forward navigation, so it cannot loop.
 */
function safestore_bfcache_freshness_script() {
	if ( ! safestore_is_public_cacheable_page() ) {
		// Account / cart / logged-in pages: remember the login state for the check below.
		echo '<script id="sft-login-state">try{sessionStorage.setItem("sft_in","' . ( is_user_logged_in() ? '1' : '0' ) . '")}catch(e){}</script>' . "\n";
		return;
	}
	?>
<script id="sft-bfcache">(function(){
var key='sft_html_cart:'+location.pathname+location.search,left=null;
function login(){try{return sessionStorage.getItem('sft_in')==='1'?'in':''}catch(e){return ''}}
function cart(){return login()+(document.cookie.match(/(?:^|; )woocommerce_(?:cart_hash|items_in_cart)=[^;]*/g)||[]).map(function(c){return c.replace(/^; /,'')}).sort().join()}
function lists(){try{return localStorage.getItem('sft_wishlist')+'|'+localStorage.getItem('sft_compare')}catch(e){return ''}}
function state(){return cart()+'|'+lists()}
var nav=performance.getEntriesByType?performance.getEntriesByType('navigation')[0]:null,old=null;
try{
if(nav&&nav.type==='back_forward'){old=sessionStorage.getItem(key);if(old!==null&&old!==cart()){sessionStorage.setItem(key,cart());location.reload();return}}
else{sessionStorage.setItem(key,cart())}
}catch(e){}
addEventListener('pagehide',function(){left=state()});
addEventListener('pageshow',function(e){if(e.persisted&&left!==null&&left!==state())location.reload()});
})();</script>
	<?php
}
add_action( 'wp_footer', 'safestore_bfcache_freshness_script', 99 );
