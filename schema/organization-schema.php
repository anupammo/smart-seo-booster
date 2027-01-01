<?php
/**
 * The site as an Organization: only what WordPress knows about it.
 *
 * @package SmartSEOBooster
 */

defined( 'ABSPATH' ) || exit;

$smart_seo_org = array(
	'@context' => 'https://schema.org',
	'@type'    => 'Organization',
	'name'     => get_bloginfo( 'name' ),
	'url'      => home_url( '/' ),
);
$smart_seo_logo = get_site_icon_url( 512 );
if ( $smart_seo_logo ) {
	$smart_seo_org['logo'] = $smart_seo_logo;
}
return $smart_seo_org;
