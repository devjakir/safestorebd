<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Homepage hero artwork: one theme-shipped group shot per slide
 * (assets/images/hero/hero-{key}-{480,640,800,960,1200}w.webp, 5:3 transparent cutouts
 * with a soft amber glow for the dark slide). No product price or rating is
 * shown on the hero.
 */

/** Intrinsic size of the largest file; every width shares the 5:3 ratio. */
const SAFESTORE_HERO_IMAGE_W = 1200;
const SAFESTORE_HERO_IMAGE_H = 720;

/**
 * Rendered width of the hero stage (css/page-home.css):
 * phones min(88vw, 360px), ≤900px min(76vw, 460px), desktop up to ~640px.
 */
const SAFESTORE_HERO_IMAGE_SIZES = '(max-width: 480px) 88vw, (max-width: 900px) 460px, 640px';

/**
 * URL of one hero file with its content hash as ?ver=, so replacing the artwork under
 * the same file name also replaces it in the Cloudflare and browser caches.
 */
function safestore_hero_image_url( $key, $width ) {
	$rel  = '/assets/images/hero/hero-' . sanitize_key( (string) $key ) . '-' . (int) $width . 'w.webp';
	$file = get_template_directory() . $rel;
	$url  = get_template_directory_uri() . $rel;

	return file_exists( $file ) ? $url . '?ver=' . safestore_file_ver( $file ) : $url;
}

/**
 * Hero image for a slide key ('safety-helmets', 'safety-vests', 'safety-shoes').
 */
function safestore_hero_slide_image( $key, $alt ) {
	// 640w fits phones with a 2x screen, 960w phones with a 3x screen.
	$srcset = array();
	foreach ( array( 480, 640, 800, 960, 1200 ) as $w ) {
		if ( file_exists( get_template_directory() . '/assets/images/hero/hero-' . sanitize_key( (string) $key ) . '-' . $w . 'w.webp' ) ) {
			$srcset[] = safestore_hero_image_url( $key, $w ) . ' ' . $w . 'w';
		}
	}

	return array(
		'src'    => safestore_hero_image_url( $key, 800 ),
		'srcset' => implode( ', ', $srcset ),
		'sizes'  => SAFESTORE_HERO_IMAGE_SIZES,
		'alt'    => (string) $alt,
		'width'  => SAFESTORE_HERO_IMAGE_W,
		'height' => SAFESTORE_HERO_IMAGE_H,
	);
}

/**
 * Image config of the first (LCP) slide. The template and the <head> preload
 * both read it from here so the preloaded file can never differ from the rendered one.
 */
function safestore_hero_first_slide_config() {
	return array(
		'image' => 'safety-helmets',
		'alt'   => 'White, red and yellow safety helmets, including Vaultex and Udyogi hard hats',
	);
}

/** Image of the first (LCP) hero slide — used by the template and by the preload. */
function safestore_hero_first_slide_image() {
	$cfg = safestore_hero_first_slide_config();
	return safestore_hero_slide_image( $cfg['image'], $cfg['alt'] );
}
