<?php
/**
 * A business needs its real address, so without one the site is described as an Organization. Add a full
 * LocalBusiness (address, phone, hours) from SEO Guru (Structured data).
 *
 * @package SmartSEOBooster
 */

defined( 'ABSPATH' ) || exit;

return require __DIR__ . '/organization-schema.php';
