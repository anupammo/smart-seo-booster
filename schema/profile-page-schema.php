<?php
/**
 * An about page, about the site's organization (not a made-up person).
 *
 * @package SmartSEOBooster
 */

defined( 'ABSPATH' ) || exit;

$smart_seo_post = get_post();
return array(
	'@context' => 'https://schema.org',
	'@type'    => 'AboutPage',
	'name'     => $smart_seo_post instanceof WP_Post ? wp_strip_all_tags( get_the_title( $smart_seo_post ) ) : get_bloginfo( 'name' ),
	'url'      => $smart_seo_post instanceof WP_Post ? get_permalink( $smart_seo_post ) : home_url( '/' ),
	'about'    => array(
		'@type' => 'Organization',
		'name'  => get_bloginfo( 'name' ),
		'url'   => home_url( '/' ),
	),
);
