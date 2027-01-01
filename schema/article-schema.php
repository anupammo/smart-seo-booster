<?php
/**
 * The current post as an Article, credited to its real author.
 *
 * @package SmartSEOBooster
 */

defined( 'ABSPATH' ) || exit;

$smart_seo_post = get_post();
if ( ! $smart_seo_post instanceof WP_Post ) {
	return null;
}
$smart_seo_article = array(
	'@context'         => 'https://schema.org',
	'@type'            => 'Article',
	'headline'         => wp_strip_all_tags( get_the_title( $smart_seo_post ) ),
	'datePublished'    => get_the_date( 'c', $smart_seo_post ),
	'dateModified'     => get_the_modified_date( 'c', $smart_seo_post ),
	'mainEntityOfPage' => array(
		'@type' => 'WebPage',
		'@id'   => get_permalink( $smart_seo_post ),
	),
	'publisher'        => array(
		'@type' => 'Organization',
		'name'  => get_bloginfo( 'name' ),
	),
);
$smart_seo_author = get_the_author_meta( 'display_name', (int) $smart_seo_post->post_author );
if ( $smart_seo_author ) {
	$smart_seo_article['author'] = array(
		'@type' => 'Person',
		'name'  => $smart_seo_author,
		'url'   => get_author_posts_url( (int) $smart_seo_post->post_author ),
	);
}
$smart_seo_image = get_the_post_thumbnail_url( $smart_seo_post, 'full' );
if ( $smart_seo_image ) {
	$smart_seo_article['image'] = $smart_seo_image;
}
$smart_seo_logo = get_site_icon_url( 512 );
if ( $smart_seo_logo ) {
	$smart_seo_article['publisher']['logo'] = array(
		'@type' => 'ImageObject',
		'url'   => $smart_seo_logo,
	);
}
return $smart_seo_article;
