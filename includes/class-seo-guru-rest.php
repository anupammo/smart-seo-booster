<?php
/**
 * Signed REST routes SEO Guru calls to read and apply approved fixes, and the undo log.
 *
 * Routes (POST, JSON) under /wp-json/seo-guru/v1/: status, meta/get, meta/set, alt/set, site/get, site/set,
 * schema/get, schema/set, undo.
 * Every request must carry X-SEO-Guru-Timestamp, X-SEO-Guru-Nonce and X-SEO-Guru-Signature = HMAC-SHA256 with the
 * secret this site gave SEO Guru when it connected. Only these can be written: the SEO title, meta description,
 * canonical URL, social (Open Graph) title, description and image, and indexing of published posts, pages and
 * products (into the SEO plugin the site already uses); missing image alt text; a page's structured data (JSON-LD,
 * schema.org only); and the site's llms.txt. Every
 * change is logged with the exact previous state, for Undo.
 *
 * @package SmartSEOBooster
 * @since 2.3.0 (more fields in 2.4.0, structured data in 2.5.0)
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO Guru REST routes and change log.
 */
class Smart_SEO_Guru_Rest {

	const NS         = 'seo-guru/v1';
	const TABLE      = 'ssb_seo_guru_changes';
	const DB_OPTION  = 'smart_seo_guru_db';
	const DB_VERSION = '2';
	const WINDOW     = 300;
	const LLMS       = 'smart_seo_llms_txt';
	const LLMS_MAX   = 20000;
	const ALT_MAX    = 300;
	const SCHEMA_KEY = '_seo_guru_schema';
	const SCHEMA_HOME = 'smart_seo_home_schema';
	const SCHEMA_MAX = 20000;

	/** Post fields SEO Guru can write, with the longest value allowed (robots is index|noindex). */
	const POST_FIELDS = array(
		'title'         => 200,
		'description'   => 500,
		'canonical'     => 2000,
		'ogTitle'       => 200,
		'ogDescription' => 500,
		'ogImage'       => 2000,
		'robots'        => 7,
	);

	/** Where each SEO plugin keeps each field (post meta keys). */
	const META = array(
		'yoast'             => array(
			'title'         => '_yoast_wpseo_title',
			'description'   => '_yoast_wpseo_metadesc',
			'canonical'     => '_yoast_wpseo_canonical',
			'ogTitle'       => '_yoast_wpseo_opengraph-title',
			'ogDescription' => '_yoast_wpseo_opengraph-description',
			'ogImage'       => '_yoast_wpseo_opengraph-image',
			'robots'        => '_yoast_wpseo_meta-robots-noindex',
		),
		'rank-math'         => array(
			'title'         => 'rank_math_title',
			'description'   => 'rank_math_description',
			'canonical'     => 'rank_math_canonical_url',
			'ogTitle'       => 'rank_math_facebook_title',
			'ogDescription' => 'rank_math_facebook_description',
			'ogImage'       => 'rank_math_facebook_image',
			'robots'        => 'rank_math_robots',
		),
		'seopress'          => array(
			'title'         => '_seopress_titles_title',
			'description'   => '_seopress_titles_desc',
			'canonical'     => '_seopress_robots_canonical',
			'ogTitle'       => '_seopress_social_fb_title',
			'ogDescription' => '_seopress_social_fb_desc',
			'ogImage'       => '_seopress_social_fb_img',
			'robots'        => '_seopress_robots_index',
		),
		'smart-seo-booster' => array(
			'title'         => '_smart_seo_title',
			'description'   => '_smart_seo_description',
			'canonical'     => '_smart_seo_canonical',
			'ogTitle'       => '_smart_seo_og_title',
			'ogDescription' => '_smart_seo_og_description',
			'ogImage'       => '_smart_seo_og_image',
			'robots'        => '_smart_seo_robots',
		),
	);

	/** All in One SEO keeps the fields in its own table, {prefix}aioseo_posts. */
	const AIOSEO = array(
		'title'         => 'title',
		'description'   => 'description',
		'canonical'     => 'canonical_url',
		'ogTitle'       => 'og_title',
		'ogDescription' => 'og_description',
		'ogImage'       => 'og_image_custom_url',
		'robots'        => 'robots_noindex',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'admin_post_smart_seo_guru_undo', array( __CLASS__, 'handle_admin_undo' ) );
		add_action( 'init', array( __CLASS__, 'serve_llms_txt' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'output_schema' ), 20 );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create or upgrade the change log table (2: longer values, the raw previous state, a detail label).
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  change_id varchar(36) NOT NULL,
  post_id bigint(20) unsigned NOT NULL,
  field varchar(20) NOT NULL,
  meta_source varchar(30) NOT NULL,
  before_value longtext NOT NULL,
  after_value longtext NOT NULL,
  before_raw longtext NULL,
  after_raw longtext NULL,
  detail varchar(255) NULL,
  created_at datetime NOT NULL,
  undone_at datetime NULL,
  undone_by varchar(20) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY change_id (change_id),
  KEY post_id (post_id)
) $charset;"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Install on first admin load after an update.
	 */
	public static function maybe_install() {
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * The routes.
	 */
	public static function register_routes() {
		$routes = array(
			'status'   => 'route_status',
			'meta/get' => 'route_meta_get',
			'meta/set' => 'route_meta_set',
			'alt/set'  => 'route_alt_set',
			'site/get' => 'route_site_get',
			'site/set' => 'route_site_set',
			'schema/get' => 'route_schema_get',
			'schema/set' => 'route_schema_set',
			'undo'     => 'route_undo',
		);
		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				self::NS,
				'/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $callback ),
					'permission_callback' => array( __CLASS__, 'verify' ),
				)
			);
		}
	}

	/**
	 * An error answer.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Check the request is signed by SEO Guru with this site's secret, recently, and only once.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function verify( WP_REST_Request $request ) {
		$bad     = self::error( 'seo_guru_bad_signature', __( 'This request is not signed by SEO Guru for this site.', 'smart-seo-booster' ), 401 );
		$account = Smart_SEO_Guru_Account::get();
		if ( ! $account ) {
			return $bad;
		}
		$ts    = (string) $request->get_header( 'x_seo_guru_timestamp' );
		$nonce = (string) $request->get_header( 'x_seo_guru_nonce' );
		$sig   = strtolower( (string) $request->get_header( 'x_seo_guru_signature' ) );
		if ( ! ctype_digit( $ts ) || ! preg_match( '/^[0-9a-f]{32}$/', $nonce ) || ! preg_match( '/^[0-9a-f]{64}$/', $sig ) ) {
			return $bad;
		}
		if ( abs( time() - (int) $ts ) > self::WINDOW ) {
			return $bad;
		}
		$payload  = $ts . "\n" . $nonce . "\nPOST\n" . $request->get_route() . "\n" . hash( 'sha256', $request->get_body() );
		$expected = hash_hmac( 'sha256', $payload, $account['secret'] );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $bad;
		}
		$seen = 'ssb_sg_n_' . $nonce;
		if ( get_transient( $seen ) ) {
			return $bad;
		}
		set_transient( $seen, 1, 2 * self::WINDOW );
		return true;
	}

	/**
	 * Host without www, for comparing addresses.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function host( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * The published post, page or product at an address on this site.
	 *
	 * @param string $url Address.
	 * @return WP_Post|WP_Error
	 */
	private static function post_for_url( $url ) {
		$not_found = self::error( 'seo_guru_not_found', __( 'That address is not a published post, page or product on this site.', 'smart-seo-booster' ), 404 );
		if ( ! is_string( $url ) || '' === $url || self::host( $url ) !== self::host( home_url( '/' ) ) ) {
			return $not_found;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( untrailingslashit( $path ) === untrailingslashit( $home ) && ! wp_parse_url( $url, PHP_URL_QUERY ) ) {
			$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		} else {
			$id = url_to_postid( $url );
		}
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
			return $not_found;
		}
		return $post;
	}

	/**
	 * The admin who connected the site may edit this post (SEO Guru acts on their behalf).
	 *
	 * @param WP_Post $post Post.
	 * @return true|WP_Error
	 */
	private static function can_edit( WP_Post $post ) {
		$account = Smart_SEO_Guru_Account::get();
		if ( empty( $account['user_id'] ) || ! user_can( (int) $account['user_id'], 'edit_post', $post->ID ) ) {
			return self::error( 'seo_guru_forbidden', __( 'The person who connected this site can no longer edit this page.', 'smart-seo-booster' ), 403 );
		}
		return true;
	}

	/**
	 * Meta keys (or AIOSEO columns) a field touches, the main one first.
	 *
	 * @param string $source SEO plugin.
	 * @param string $field  Field.
	 * @return string[]
	 */
	private static function keys( $source, $field ) {
		if ( 'aioseo' === $source ) {
			$keys = array( self::AIOSEO[ $field ] );
			if ( 'ogImage' === $field ) {
				$keys[] = 'og_image_type';
			} elseif ( 'robots' === $field ) {
				$keys[] = 'robots_default';
			}
			return $keys;
		}
		$map  = isset( self::META[ $source ] ) ? self::META[ $source ] : self::META['smart-seo-booster'];
		$keys = array( $map[ $field ] );
		if ( 'yoast' === $source && 'ogImage' === $field ) {
			$keys[] = '_yoast_wpseo_opengraph-image-id';
		}
		return $keys;
	}

	/**
	 * The AIOSEO row for a post, or null.
	 *
	 * @param int $post_id Post.
	 * @return array|null
	 */
	private static function aioseo_row( $post_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- AIOSEO keeps SEO fields in its own table
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE post_id = %d", $post_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Set AIOSEO columns for a post (the row is created if missing).
	 *
	 * @param int   $post_id Post.
	 * @param array $values  Column => value (null clears).
	 */
	private static function aioseo_write( $post_id, array $values ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_posts';
		$now   = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( self::aioseo_row( $post_id ) ) {
			$wpdb->update( $table, $values + array( 'updated' => $now ), array( 'post_id' => $post_id ) );
		} else {
			$wpdb->insert(
				$table,
				$values + array(
					'post_id' => $post_id,
					'created' => $now,
					'updated' => $now,
				)
			);
		}
		// phpcs:enable
		clean_post_cache( $post_id );
	}

	/**
	 * The exact stored state of a field (every key it touches), for Undo.
	 *
	 * @param int    $post_id Post.
	 * @param string $field   Field.
	 * @param string $source  SEO plugin.
	 * @return array Key => value, null where nothing is stored.
	 */
	private static function raw_state( $post_id, $field, $source ) {
		$state = array();
		if ( 'aioseo' === $source ) {
			$row = self::aioseo_row( $post_id );
			foreach ( self::keys( $source, $field ) as $col ) {
				$state[ $col ] = ( $row && isset( $row[ $col ] ) ) ? $row[ $col ] : null;
			}
			return $state;
		}
		foreach ( self::keys( $source, $field ) as $key ) {
			$state[ $key ] = metadata_exists( 'post', $post_id, $key ) ? get_post_meta( $post_id, $key, true ) : null;
		}
		return $state;
	}

	/**
	 * Put back a state saved by raw_state().
	 *
	 * @param int    $post_id Post.
	 * @param string $source  SEO plugin.
	 * @param array  $state   Key => value.
	 */
	private static function restore_state( $post_id, $source, array $state ) {
		if ( 'aioseo' === $source ) {
			$defaults = array(
				'og_image_type'  => 'default',
				'robots_default' => 1,
				'robots_noindex' => 0,
			);
			foreach ( $state as $col => $value ) {
				if ( null === $value && isset( $defaults[ $col ] ) ) {
					$state[ $col ] = $defaults[ $col ];
				}
			}
			self::aioseo_write( $post_id, $state );
			return;
		}
		foreach ( $state as $key => $value ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * Whether a post is set to noindex in the active SEO plugin.
	 *
	 * @param int    $post_id Post.
	 * @param string $source  SEO plugin.
	 * @return bool
	 */
	private static function is_noindex( $post_id, $source ) {
		$key = self::keys( $source, 'robots' )[0];
		if ( 'aioseo' === $source ) {
			$row = self::aioseo_row( $post_id );
			return $row && (int) $row[ $key ] === 1;
		}
		$value = get_post_meta( $post_id, $key, true );
		switch ( $source ) {
			case 'yoast':
				return '1' === (string) $value;
			case 'rank-math':
				return is_array( $value ) && in_array( 'noindex', $value, true );
			case 'seopress':
				return 'yes' === (string) $value;
			default:
				return in_array( 'noindex', self::robots_tokens( (string) $value ), true );
		}
	}

	/**
	 * Smart SEO Booster's robots string ("noindex,follow") as tokens.
	 *
	 * @param string $value Value.
	 * @return string[]
	 */
	private static function robots_tokens( $value ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $value ) ) ) ) );
	}

	/**
	 * Read a field where the site keeps it, as the simple value SEO Guru shows.
	 *
	 * @param int    $post_id Post.
	 * @param string $field   Field.
	 * @param string $source  SEO plugin.
	 * @return string
	 */
	public static function read_field( $post_id, $field, $source ) {
		if ( 'robots' === $field ) {
			return self::is_noindex( $post_id, $source ) ? 'noindex' : 'index';
		}
		$key = self::keys( $source, $field )[0];
		if ( 'aioseo' === $source ) {
			$row = self::aioseo_row( $post_id );
			return ( $row && null !== $row[ $key ] ) ? (string) $row[ $key ] : '';
		}
		$value = get_post_meta( $post_id, $key, true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Write a field where the site keeps it ('' clears it so the SEO plugin's default applies again).
	 *
	 * @param int    $post_id Post.
	 * @param string $field   Field.
	 * @param string $source  SEO plugin.
	 * @param string $value   Value (index|noindex for robots).
	 */
	public static function write_field( $post_id, $field, $source, $value ) {
		if ( 'robots' === $field ) {
			self::write_robots( $post_id, $source, 'noindex' === $value );
			return;
		}
		if ( 'aioseo' === $source ) {
			$values = array( self::AIOSEO[ $field ] => '' === $value ? null : $value );
			if ( 'ogImage' === $field ) {
				$values['og_image_type'] = '' === $value ? 'default' : 'custom_image';
			}
			self::aioseo_write( $post_id, $values );
			return;
		}
		$keys = self::keys( $source, $field );
		if ( '' === $value ) {
			delete_post_meta( $post_id, $keys[0] );
		} else {
			update_post_meta( $post_id, $keys[0], wp_slash( $value ) );
		}
		if ( 'yoast' === $source && 'ogImage' === $field ) {
			delete_post_meta( $post_id, '_yoast_wpseo_opengraph-image-id' ); // the id would win over the new address
		}
	}

	/**
	 * Set a post to index or noindex in the active SEO plugin.
	 *
	 * @param int    $post_id Post.
	 * @param string $source  SEO plugin.
	 * @param bool   $noindex Noindex.
	 */
	private static function write_robots( $post_id, $source, $noindex ) {
		$key = self::keys( $source, 'robots' )[0];
		switch ( $source ) {
			case 'aioseo':
				self::aioseo_write(
					$post_id,
					array(
						'robots_noindex' => $noindex ? 1 : 0,
						'robots_default' => 0,
					)
				);
				return;
			case 'yoast':
				update_post_meta( $post_id, $key, $noindex ? '1' : '2' );
				return;
			case 'rank-math':
				$list = get_post_meta( $post_id, $key, true );
				$list = is_array( $list ) ? array_values( array_diff( $list, array( 'index', 'noindex' ) ) ) : array();
				array_unshift( $list, $noindex ? 'noindex' : 'index' );
				update_post_meta( $post_id, $key, $list );
				return;
			case 'seopress':
				if ( $noindex ) {
					update_post_meta( $post_id, $key, 'yes' );
				} else {
					delete_post_meta( $post_id, $key );
				}
				return;
			default:
				$tokens = self::robots_tokens( (string) get_post_meta( $post_id, $key, true ) );
				$tokens = array_values( array_diff( $tokens, array( 'index', 'noindex' ) ) );
				if ( $noindex ) {
					array_unshift( $tokens, 'noindex' );
					if ( ! in_array( 'follow', $tokens, true ) && ! in_array( 'nofollow', $tokens, true ) ) {
						$tokens[] = 'follow';
					}
				} elseif ( $tokens ) {
					array_unshift( $tokens, 'index' );
				}
				if ( $tokens ) {
					update_post_meta( $post_id, $key, implode( ',', $tokens ) );
				} else {
					delete_post_meta( $post_id, $key );
				}
		}
	}

	/**
	 * Check and clean a new value for a post field.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Raw value.
	 * @return string|WP_Error
	 */
	private static function clean_value( $field, $value ) {
		$bad = self::error( 'seo_guru_bad_value', __( 'The new value is empty, too long or not allowed for this field.', 'smart-seo-booster' ), 400 );
		if ( ! is_string( $value ) ) {
			return $bad;
		}
		if ( 'robots' === $field ) {
			return in_array( $value, array( 'index', 'noindex' ), true ) ? $value : $bad;
		}
		if ( 'canonical' === $field || 'ogImage' === $field ) {
			$value = trim( $value );
			if ( '' === $value ) {
				return '';
			}
			$clean  = esc_url_raw( $value, array( 'http', 'https' ) );
			$scheme = strtolower( (string) wp_parse_url( $clean, PHP_URL_SCHEME ) );
			if ( '' === $clean || ! in_array( $scheme, array( 'http', 'https' ), true ) || ! wp_parse_url( $clean, PHP_URL_HOST ) || strlen( $clean ) > self::POST_FIELDS[ $field ] ) {
				return $bad;
			}
			return $clean;
		}
		$value = sanitize_text_field( $value );
		if ( '' === $value || mb_strlen( $value ) > self::POST_FIELDS[ $field ] ) {
			return $bad;
		}
		return $value;
	}

	/**
	 * The `status` route.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_status() {
		global $wp_version;
		return rest_ensure_response(
			array(
				'wpVersion'     => $wp_version,
				'pluginVersion' => SMART_SEO_VERSION,
				'seoPlugin'     => Smart_SEO_Guru_Account::seo_plugin(),
				'siteUrl'       => home_url( '/' ),
				'fields'        => array_merge( array_keys( self::POST_FIELDS ), array( 'alt', 'llmsTxt', 'schema' ) ),
			)
		);
	}

	/**
	 * The `meta/get` route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_meta_get( WP_REST_Request $request ) {
		$post = self::post_for_url( $request->get_param( 'url' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$source = Smart_SEO_Guru_Account::seo_plugin();
		$out    = array(
			'postId'   => $post->ID,
			'postType' => $post->post_type,
			'editUrl'  => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		);
		foreach ( array_keys( self::POST_FIELDS ) as $field ) {
			$out[ $field ] = array(
				'value'  => self::read_field( $post->ID, $field, $source ),
				'source' => $source,
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * A server change id (UUID).
	 *
	 * @param mixed $id Value.
	 * @return bool
	 */
	private static function valid_change_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id );
	}

	/**
	 * A logged change.
	 *
	 * @param string $change_id Server change id.
	 * @return object|null
	 */
	private static function find_change( $change_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE change_id = %s", strtolower( $change_id ) ) );
	}

	/**
	 * Checks shared by the write routes: a change id not used before, and the table ready.
	 *
	 * @param mixed $change_id Change id.
	 * @return true|WP_Error
	 */
	private static function check_change_id( $change_id ) {
		if ( ! self::valid_change_id( $change_id ) ) {
			return self::error( 'seo_guru_bad_change', __( 'Missing change id.', 'smart-seo-booster' ), 400 );
		}
		self::maybe_install();
		if ( self::find_change( $change_id ) ) {
			return self::error( 'seo_guru_already_applied', __( 'This change was already applied.', 'smart-seo-booster' ), 409 );
		}
		return true;
	}

	/**
	 * Add a row to the change log.
	 *
	 * @param array $row Columns.
	 */
	private static function log( array $row ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( self::table(), $row + array( 'created_at' => current_time( 'mysql', true ) ) );
	}

	/**
	 * The `meta/set` route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_meta_set( WP_REST_Request $request ) {
		$field     = $request->get_param( 'field' );
		$change_id = $request->get_param( 'changeId' );
		if ( ! is_string( $field ) || ! isset( self::POST_FIELDS[ $field ] ) ) {
			return self::error( 'seo_guru_bad_field', __( 'That field can’t be changed from SEO Guru.', 'smart-seo-booster' ), 400 );
		}
		$value = self::clean_value( $field, $request->get_param( 'value' ) );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		$ok = self::check_change_id( $change_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$post = self::post_for_url( $request->get_param( 'url' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$ok = self::can_edit( $post );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$source = Smart_SEO_Guru_Account::seo_plugin();
		$before = self::read_field( $post->ID, $field, $source );
		$raw    = self::raw_state( $post->ID, $field, $source );
		self::write_field( $post->ID, $field, $source, $value );
		$after = self::read_field( $post->ID, $field, $source );
		self::log(
			array(
				'change_id'    => strtolower( $change_id ),
				'post_id'      => $post->ID,
				'field'        => $field,
				'meta_source'  => $source,
				'before_value' => $before,
				'after_value'  => $after,
				'before_raw'   => wp_json_encode( $raw ),
			)
		);
		return rest_ensure_response(
			array(
				'changeId' => strtolower( $change_id ),
				'postId'   => $post->ID,
				'field'    => $field,
				'before'   => $before,
				'after'    => $after,
				'source'   => $source,
			)
		);
	}

	/**
	 * An image address reduced to its file, without the size suffix WordPress adds ("-300x200", "-scaled").
	 *
	 * @param string $src Image address (absolute or relative).
	 * @return string
	 */
	private static function image_key( $src ) {
		$src  = html_entity_decode( (string) $src, ENT_QUOTES );
		$host = wp_parse_url( $src, PHP_URL_HOST );
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		if ( $host && self::host( 'https://' . $host ) !== self::host( home_url( '/' ) ) ) {
			return strtolower( self::host( 'https://' . $host ) . $path );
		}
		$path = preg_replace( '/-(\d+x\d+|scaled)(?=\.[a-z0-9]+$)/i', '', $path );
		return strtolower( (string) $path );
	}

	/**
	 * The media library item for an image address, or 0.
	 *
	 * @param string $src Image address.
	 * @return int
	 */
	private static function attachment_for_src( $src ) {
		$url = 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ? home_url( $src ) : $src;
		$url = strtok( $url, '?#' );
		$id  = attachment_url_to_postid( $url );
		if ( ! $id ) {
			$plain = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $url );
			if ( $plain !== $url ) {
				$id = attachment_url_to_postid( $plain );
			}
		}
		return (int) $id;
	}

	/**
	 * Give alt text to the matching images in a post's HTML that have none.
	 *
	 * @param string $content       Post content.
	 * @param string $src           Image address from the page.
	 * @param int    $attachment_id Media item, or 0.
	 * @param string $alt           Alt text.
	 * @return array{0: string, 1: int} New content and how many images changed.
	 */
	private static function set_alt_in_content( $content, $src, $attachment_id, $alt ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) || '' === $content ) {
			return array( $content, 0 );
		}
		$want = self::image_key( $src );
		$tags = new WP_HTML_Tag_Processor( $content );
		$n    = 0;
		while ( $tags->next_tag( 'img' ) ) {
			$class = (string) $tags->get_attribute( 'class' );
			$match = self::image_key( (string) $tags->get_attribute( 'src' ) ) === $want
				|| ( $attachment_id && preg_match( '/(^|\s)wp-image-' . $attachment_id . '(\s|$)/', $class ) );
			$now   = $tags->get_attribute( 'alt' );
			if ( $match && ( null === $now || true === $now || '' === trim( (string) $now ) ) ) {
				$tags->set_attribute( 'alt', $alt );
				++$n;
			}
		}
		return array( $n ? $tags->get_updated_html() : $content, $n );
	}

	/**
	 * Save post content exactly as given (no kses: only alt attributes changed, and the post may hold HTML its
	 * author was allowed to use). Returns the content as stored.
	 *
	 * @param int    $post_id Post.
	 * @param string $content Content.
	 * @return string
	 */
	private static function save_content( $post_id, $content ) {
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses ) {
			kses_remove_filters();
		}
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $content ),
			)
		);
		if ( $kses ) {
			kses_init_filters();
		}
		clean_post_cache( $post_id );
		return (string) get_post_field( 'post_content', $post_id, 'raw' );
	}

	/**
	 * The `alt/set` route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_alt_set( WP_REST_Request $request ) {
		$src       = $request->get_param( 'src' );
		$value     = $request->get_param( 'value' );
		$change_id = $request->get_param( 'changeId' );
		$value     = is_string( $value ) ? sanitize_text_field( $value ) : '';
		if ( '' === $value || mb_strlen( $value ) > self::ALT_MAX || ! is_string( $src ) || '' === $src || strlen( $src ) > 2000 ) {
			return self::error( 'seo_guru_bad_value', __( 'The alt text is empty or too long, or the image address is missing.', 'smart-seo-booster' ), 400 );
		}
		$ok = self::check_change_id( $change_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$post = self::post_for_url( $request->get_param( 'url' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$ok = self::can_edit( $post );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$attachment = self::attachment_for_src( $src );
		$content    = (string) $post->post_content;
		list( $new_content, $replaced ) = self::set_alt_in_content( $content, $src, $attachment, $value );
		if ( ! $attachment && ! $replaced ) {
			return self::error( 'seo_guru_not_found', __( 'That image is not in the media library or in this page’s content.', 'smart-seo-booster' ), 404 );
		}
		$alt_key = '_wp_attachment_image_alt';
		$raw     = array(
			'content'      => $replaced ? $content : null,
			'attachmentId' => $attachment ? $attachment : null,
			'alt'          => ( $attachment && metadata_exists( 'post', $attachment, $alt_key ) ) ? get_post_meta( $attachment, $alt_key, true ) : null,
		);
		$before  = null === $raw['alt'] ? '' : (string) $raw['alt'];
		if ( $attachment ) {
			update_post_meta( $attachment, $alt_key, wp_slash( $value ) );
		}
		$stored = $replaced ? self::save_content( $post->ID, $new_content ) : null;
		self::log(
			array(
				'change_id'    => strtolower( $change_id ),
				'post_id'      => $post->ID,
				'field'        => 'alt',
				'meta_source'  => 'media',
				'before_value' => $before,
				'after_value'  => $value,
				'before_raw'   => wp_json_encode( $raw ),
				'after_raw'    => null === $stored ? null : $stored,
				'detail'       => substr( wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ), 0, 255 ),
			)
		);
		return rest_ensure_response(
			array(
				'changeId'     => strtolower( $change_id ),
				'postId'       => $post->ID,
				'attachmentId' => $attachment ? $attachment : null,
				'field'        => 'alt',
				'before'       => $before,
				'after'        => $value,
				'replaced'     => $replaced,
				'source'       => 'media',
			)
		);
	}

	/**
	 * A real llms.txt file in the site's root, which WordPress must not override.
	 *
	 * @return string|null Its path, or null.
	 */
	private static function llms_file() {
		$path = ABSPATH . 'llms.txt';
		return is_file( $path ) ? $path : null;
	}

	/**
	 * The `site/get` route.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_site_get() {
		$file = self::llms_file();
		if ( $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file in the site root
			$value  = (string) file_get_contents( $file, false, null, 0, self::LLMS_MAX );
			$source = 'file';
		} else {
			$value  = (string) get_option( self::LLMS, '' );
			$source = '' === $value ? 'none' : 'smart-seo-booster';
		}
		return rest_ensure_response(
			array(
				'llmsTxt' => array(
					'value'  => $value,
					'source' => $source,
				),
			)
		);
	}

	/**
	 * The `site/set` route (llms.txt).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_site_set( WP_REST_Request $request ) {
		$value     = $request->get_param( 'value' );
		$change_id = $request->get_param( 'changeId' );
		if ( 'llmsTxt' !== $request->get_param( 'field' ) ) {
			return self::error( 'seo_guru_bad_field', __( 'That field can’t be changed from SEO Guru.', 'smart-seo-booster' ), 400 );
		}
		if ( ! is_string( $value ) ) {
			return self::error( 'seo_guru_bad_value', __( 'Send the llms.txt text.', 'smart-seo-booster' ), 400 );
		}
		$value = wp_kses_no_null( str_replace( array( "\r\n", "\r" ), "\n", $value ) );
		if ( mb_strlen( $value ) > self::LLMS_MAX ) {
			return self::error( 'seo_guru_bad_value', __( 'llms.txt is too long (20,000 characters at most).', 'smart-seo-booster' ), 400 );
		}
		$account = Smart_SEO_Guru_Account::get();
		if ( empty( $account['user_id'] ) || ! user_can( (int) $account['user_id'], 'manage_options' ) ) {
			return self::error( 'seo_guru_forbidden', __( 'The person who connected this site can no longer change its settings.', 'smart-seo-booster' ), 403 );
		}
		if ( self::llms_file() ) {
			return self::error( 'seo_guru_file_exists', __( 'This site already has an llms.txt file, which is left as it is.', 'smart-seo-booster' ), 409 );
		}
		$ok = self::check_change_id( $change_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$before = (string) get_option( self::LLMS, '' );
		update_option( self::LLMS, $value, false );
		self::log(
			array(
				'change_id'    => strtolower( $change_id ),
				'post_id'      => 0,
				'field'        => 'llmsTxt',
				'meta_source'  => 'smart-seo-booster',
				'before_value' => $before,
				'after_value'  => $value,
			)
		);
		return rest_ensure_response(
			array(
				'changeId' => strtolower( $change_id ),
				'field'    => 'llmsTxt',
				'before'   => $before,
				'after'    => $value,
				'source'   => 'smart-seo-booster',
			)
		);
	}

	/**
	 * Where a page's structured data is kept: post meta, or an option for a home page that lists posts.
	 *
	 * @param string $url Address.
	 * @return array{post_id:int,post:?WP_Post}|WP_Error
	 */
	private static function schema_target( $url ) {
		if ( is_string( $url ) && self::host( $url ) === self::host( home_url( '/' ) ) && 'page' !== get_option( 'show_on_front' ) ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			if ( untrailingslashit( $path ) === untrailingslashit( $home ) && ! wp_parse_url( $url, PHP_URL_QUERY ) ) {
				return array(
					'post_id' => 0,
					'post'    => null,
				);
			}
		}
		$post = self::post_for_url( $url );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return array(
			'post_id' => $post->ID,
			'post'    => $post,
		);
	}

	/**
	 * The stored JSON-LD ('' when none).
	 *
	 * @param int $post_id Post id, or 0 for the home page that lists posts.
	 * @return string
	 */
	public static function read_schema( $post_id ) {
		return $post_id ? (string) get_post_meta( $post_id, self::SCHEMA_KEY, true ) : (string) get_option( self::SCHEMA_HOME, '' );
	}

	/**
	 * Store or remove JSON-LD.
	 *
	 * @param int    $post_id Post id, or 0.
	 * @param string $value   Normalised JSON, or '' to remove.
	 */
	private static function write_schema( $post_id, $value ) {
		if ( $post_id ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, self::SCHEMA_KEY );
			} else {
				update_post_meta( $post_id, self::SCHEMA_KEY, wp_slash( $value ) );
			}
		} elseif ( '' === $value ) {
			delete_option( self::SCHEMA_HOME );
		} else {
			update_option( self::SCHEMA_HOME, $value, false );
		}
	}

	/**
	 * Whether an array is a list (0, 1, 2 … keys). array_is_list() needs PHP 8.1; this plugin supports 7.4.
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private static function is_list( array $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 ) || array() === $value;
	}

	/**
	 * Check one JSON-LD node: an object with a schema.org @context and an @type or @graph.
	 *
	 * @param mixed $node Decoded JSON.
	 * @return bool
	 */
	private static function valid_schema_node( $node ) {
		if ( ! is_array( $node ) || self::is_list( $node ) ) {
			return false;
		}
		$context = isset( $node['@context'] ) ? $node['@context'] : null;
		if ( ! is_string( $context ) || ! preg_match( '#^https?://schema\.org/?$#', $context ) ) {
			return false;
		}
		if ( isset( $node['@graph'] ) ) {
			return is_array( $node['@graph'] ) && self::is_list( $node['@graph'] ) && count( $node['@graph'] ) > 0;
		}
		return isset( $node['@type'] ) && ( is_string( $node['@type'] ) || ( is_array( $node['@type'] ) && self::is_list( $node['@type'] ) ) );
	}

	/**
	 * Validate and normalise JSON-LD from SEO Guru: an object, or a list of objects, each with a schema.org
	 * @context. '' removes it.
	 *
	 * @param mixed $value JSON text.
	 * @return string|WP_Error
	 */
	private static function clean_schema( $value ) {
		if ( ! is_string( $value ) ) {
			return self::error( 'seo_guru_bad_value', __( 'Send the structured data as JSON text.', 'smart-seo-booster' ), 400 );
		}
		if ( '' === trim( $value ) ) {
			return '';
		}
		if ( strlen( $value ) > self::SCHEMA_MAX ) {
			return self::error( 'seo_guru_bad_value', __( 'The structured data is too long (20,000 characters at most).', 'smart-seo-booster' ), 400 );
		}
		$data  = json_decode( $value, true, 64 );
		$nodes = is_array( $data ) && self::is_list( $data ) ? $data : array( $data );
		if ( ! $nodes || count( $nodes ) !== count( array_filter( $nodes, array( __CLASS__, 'valid_schema_node' ) ) ) ) {
			return self::error( 'seo_guru_bad_value', __( 'That isn’t schema.org JSON-LD.', 'smart-seo-booster' ), 400 );
		}
		return (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * A short description of stored JSON-LD for the change log: its types.
	 *
	 * @param string $value JSON.
	 * @return string
	 */
	private static function schema_summary( $value ) {
		$data = json_decode( (string) $value, true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$types = array();
		$walk  = function ( $node ) use ( &$walk, &$types ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( isset( $node['@type'] ) ) {
				foreach ( (array) $node['@type'] as $type ) {
					if ( is_string( $type ) ) {
						$types[] = $type;
					}
				}
			}
			$list = self::is_list( $node ) ? $node : ( isset( $node['@graph'] ) && is_array( $node['@graph'] ) ? $node['@graph'] : array() );
			foreach ( $list as $child ) {
				$walk( $child );
			}
		};
		$walk( $data );
		return implode( ', ', array_unique( $types ) );
	}

	/**
	 * The `schema/get` route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_schema_get( WP_REST_Request $request ) {
		$target = self::schema_target( $request->get_param( 'url' ) );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$value = self::read_schema( $target['post_id'] );
		return rest_ensure_response(
			array(
				'postId' => $target['post_id'],
				'schema' => array(
					'value'  => $value,
					'source' => '' === $value ? 'none' : 'smart-seo-booster',
				),
			)
		);
	}

	/**
	 * The `schema/set` route: the page's own JSON-LD, shown in its head in place of the automatic markup.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_schema_set( WP_REST_Request $request ) {
		$value = self::clean_schema( $request->get_param( 'value' ) );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		$ok = self::check_change_id( $request->get_param( 'changeId' ) );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$target = self::schema_target( $request->get_param( 'url' ) );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		if ( $target['post'] ) {
			$ok = self::can_edit( $target['post'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		} else {
			$account = Smart_SEO_Guru_Account::get();
			if ( empty( $account['user_id'] ) || ! user_can( (int) $account['user_id'], 'manage_options' ) ) {
				return self::error( 'seo_guru_forbidden', __( 'The person who connected this site can no longer change its settings.', 'smart-seo-booster' ), 403 );
			}
		}
		$change_id = strtolower( $request->get_param( 'changeId' ) );
		$before    = self::read_schema( $target['post_id'] );
		self::write_schema( $target['post_id'], $value );
		self::log(
			array(
				'change_id'    => $change_id,
				'post_id'      => $target['post_id'],
				'field'        => 'schema',
				'meta_source'  => 'smart-seo-booster',
				'before_value' => $before,
				'after_value'  => $value,
			)
		);
		return rest_ensure_response(
			array(
				'changeId' => $change_id,
				'postId'   => $target['post_id'],
				'field'    => 'schema',
				'before'   => $before,
				'after'    => $value,
				'source'   => 'smart-seo-booster',
			)
		);
	}

	/**
	 * The structured data SEO Guru set for the page being shown ('' when none).
	 *
	 * @return string
	 */
	public static function current_schema() {
		if ( is_admin() ) {
			return '';
		}
		if ( is_front_page() && is_home() ) {
			return self::read_schema( 0 );
		}
		return is_singular() ? self::read_schema( (int) get_queried_object_id() ) : '';
	}

	/**
	 * Print the page's structured data. JSON_HEX_TAG keeps "</script>" in any value from closing the tag.
	 */
	public static function output_schema() {
		$value = self::current_schema();
		$data  = '' === $value ? null : json_decode( $value, true );
		if ( ! is_array( $data ) ) {
			return;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped
	}

	/**
	 * Serve /llms.txt from the setting, when there's no real file and the setting isn't empty.
	 */
	public static function serve_llms_txt() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base = trailingslashit( is_string( $home ) ? $home : '/' );
		if ( $base . 'llms.txt' !== $path || self::llms_file() ) {
			return;
		}
		$text = (string) get_option( self::LLMS, '' );
		if ( '' === $text ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		if ( 'HEAD' !== $method ) {
			echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text (nosniff), not HTML; escaping would break the Markdown
		}
		exit;
	}

	/**
	 * Restore a logged change if nothing was edited since SEO Guru made it.
	 *
	 * @param object $row Log row.
	 * @param string $by  seo-guru|wp-admin.
	 * @return string|WP_Error The restored value.
	 */
	private static function restore( $row, $by ) {
		if ( $row->undone_at ) {
			return self::error( 'seo_guru_already_undone', __( 'This change was already undone.', 'smart-seo-booster' ), 409 );
		}
		$changed = self::error( 'seo_guru_changed_since', __( 'This was edited after the change, so it was left as it is.', 'smart-seo-booster' ), 409 );
		$post_id = (int) $row->post_id;
		$raw     = isset( $row->before_raw ) && null !== $row->before_raw ? json_decode( $row->before_raw, true ) : null;

		if ( 'llmsTxt' === $row->field ) {
			if ( (string) get_option( self::LLMS, '' ) !== $row->after_value ) {
				return $changed;
			}
			if ( '' === $row->before_value ) {
				delete_option( self::LLMS );
			} else {
				update_option( self::LLMS, $row->before_value, false );
			}
		} elseif ( 'schema' === $row->field ) {
			$post_id = (int) $row->post_id;
			if ( self::read_schema( $post_id ) !== $row->after_value ) {
				return $changed;
			}
			self::write_schema( $post_id, $row->before_value );
		} elseif ( 'alt' === $row->field ) {
			$raw = is_array( $raw ) ? $raw : array();
			if ( null !== $row->after_raw && (string) get_post_field( 'post_content', $post_id, 'raw' ) !== $row->after_raw ) {
				return $changed;
			}
			$attachment = empty( $raw['attachmentId'] ) ? 0 : (int) $raw['attachmentId'];
			if ( $attachment && (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) !== $row->after_value ) {
				return $changed;
			}
			if ( $attachment ) {
				if ( null === $raw['alt'] ) {
					delete_post_meta( $attachment, '_wp_attachment_image_alt' );
				} else {
					update_post_meta( $attachment, '_wp_attachment_image_alt', wp_slash( $raw['alt'] ) );
				}
			}
			if ( isset( $raw['content'] ) && null !== $raw['content'] ) {
				self::save_content( $post_id, $raw['content'] );
			}
		} else {
			if ( self::read_field( $post_id, $row->field, $row->meta_source ) !== $row->after_value ) {
				return $changed;
			}
			if ( is_array( $raw ) ) {
				self::restore_state( $post_id, $row->meta_source, $raw );
			} else {
				self::write_field( $post_id, $row->field, $row->meta_source, $row->before_value ); // rows from 2.3.0
			}
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::table(),
			array(
				'undone_at' => current_time( 'mysql', true ),
				'undone_by' => $by,
			),
			array( 'id' => (int) $row->id )
		);
		return $row->before_value;
	}

	/**
	 * The `undo` route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_undo( WP_REST_Request $request ) {
		$change_id = $request->get_param( 'changeId' );
		self::maybe_install();
		$row = self::valid_change_id( $change_id ) ? self::find_change( $change_id ) : null;
		if ( ! $row ) {
			return self::error( 'seo_guru_not_found', __( 'No such change on this site.', 'smart-seo-booster' ), 404 );
		}
		$value = self::restore( $row, 'seo-guru' );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		return rest_ensure_response(
			array(
				'undone' => true,
				'value'  => $value,
			)
		);
	}

	/**
	 * Whether the current wp-admin user may undo a logged change (llms.txt is a site setting).
	 *
	 * @param object $row Log row.
	 * @return bool
	 */
	private static function can_undo( $row ) {
		if ( 'llmsTxt' === $row->field || ( 'schema' === $row->field && ! (int) $row->post_id ) ) {
			return current_user_can( 'manage_options' );
		}
		return current_user_can( 'edit_post', (int) $row->post_id );
	}

	/**
	 * A change log value as a short line: llms.txt shows its first line only.
	 *
	 * @param object $row   Log row.
	 * @param string $value Value.
	 * @return string
	 */
	private static function show_value( $row, $value ) {
		if ( 'llmsTxt' === $row->field ) {
			foreach ( explode( "\n", (string) $value ) as $line ) {
				if ( '' !== trim( $line ) ) {
					return mb_substr( trim( $line ), 0, 80 ) . ' …';
				}
			}
			return '';
		}
		if ( 'schema' === $row->field ) {
			return self::schema_summary( $value );
		}
		if ( 'robots' === $row->field ) {
			return 'noindex' === $value ? __( 'Hidden from search (noindex)', 'smart-seo-booster' ) : __( 'Can be indexed', 'smart-seo-booster' );
		}
		return (string) $value;
	}

	/**
	 * Undo from wp-admin, then tell SEO Guru.
	 */
	public static function handle_admin_undo() {
		$id = isset( $_POST['change'] ) ? absint( $_POST['change'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next
		check_admin_referer( 'smart_seo_guru_undo_' . $id );
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
		if ( ! $row || ! self::can_undo( $row ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smart-seo-booster' ) );
		}
		$result = self::restore( $row, 'wp-admin' );
		if ( ! is_wp_error( $result ) ) {
			Smart_SEO_Guru_Account::report_undone( $row->change_id );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => Smart_SEO_SEO_Guru::PAGE_SLUG,
					'smart_seo_undo' => is_wp_error( $result ) ? $result->get_error_code() : 'ok',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * "llms.txt: Served by Smart SEO Booster · View" on the SEO Guru page, when there is one to serve.
	 */
	public static function render_llms_row() {
		if ( '' === (string) get_option( self::LLMS, '' ) || self::llms_file() ) {
			return;
		}
		?>
		<p>
			<strong><?php esc_html_e( 'llms.txt', 'smart-seo-booster' ); ?>:</strong>
			<?php esc_html_e( 'Served by Smart SEO Booster', 'smart-seo-booster' ); ?> ·
			<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'smart-seo-booster' ); ?></a>
		</p>
		<?php
	}

	/**
	 * The last 50 changes from SEO Guru, with Undo.
	 */
	public static function render_changes() {
		global $wpdb;
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM $table ORDER BY id DESC LIMIT 50" );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display of a redirect result
		$undo = isset( $_GET['smart_seo_undo'] ) ? sanitize_key( wp_unslash( $_GET['smart_seo_undo'] ) ) : '';
		if ( 'ok' === $undo ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Change undone.', 'smart-seo-booster' ) . '</p></div>';
		} elseif ( 'seo_guru_changed_since' === $undo ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Not undone: it was edited after the change, so it was left as it is.', 'smart-seo-booster' ) . '</p></div>';
		} elseif ( $undo ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'That change was already undone.', 'smart-seo-booster' ) . '</p></div>';
		}
		if ( ! $rows && ! Smart_SEO_Guru_Account::is_connected() ) {
			self::render_llms_row();
			return;
		}
		$labels = array(
			'title'         => __( 'Title', 'smart-seo-booster' ),
			'description'   => __( 'Description', 'smart-seo-booster' ),
			'canonical'     => __( 'Canonical URL', 'smart-seo-booster' ),
			'ogTitle'       => __( 'Social title', 'smart-seo-booster' ),
			'ogDescription' => __( 'Social description', 'smart-seo-booster' ),
			'ogImage'       => __( 'Social image', 'smart-seo-booster' ),
			'robots'        => __( 'Indexing', 'smart-seo-booster' ),
			'alt'           => __( 'Image alt text', 'smart-seo-booster' ),
			'llmsTxt'       => __( 'llms.txt', 'smart-seo-booster' ),
			'schema'        => __( 'Structured data', 'smart-seo-booster' ),
		);
		?>
		<div class="card" style="max-width: 960px;">
			<h2><?php esc_html_e( 'Changes made from SEO Guru', 'smart-seo-booster' ); ?></h2>
			<?php self::render_llms_row(); ?>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'None yet. When you apply a fix in SEO Guru, it is listed here with Undo.', 'smart-seo-booster' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Page', 'smart-seo-booster' ); ?></th>
							<th><?php esc_html_e( 'Field', 'smart-seo-booster' ); ?></th>
							<th><?php esc_html_e( 'Before', 'smart-seo-booster' ); ?></th>
							<th><?php esc_html_e( 'After', 'smart-seo-booster' ); ?></th>
							<th><?php esc_html_e( 'When', 'smart-seo-booster' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td>
								<?php if ( ! (int) $row->post_id ) : ?>
									<?php esc_html_e( 'Whole site', 'smart-seo-booster' ); ?>
								<?php elseif ( current_user_can( 'edit_post', (int) $row->post_id ) ) : ?>
									<a href="<?php echo esc_url( get_edit_post_link( (int) $row->post_id ) ); ?>"><?php echo esc_html( get_the_title( (int) $row->post_id ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( get_the_title( (int) $row->post_id ) ); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php echo esc_html( isset( $labels[ $row->field ] ) ? $labels[ $row->field ] : $row->field ); ?>
								<?php if ( ! empty( $row->detail ) ) : ?>
									<br /><span class="description"><?php echo esc_html( $row->detail ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo '' === $row->before_value ? '<em>' . esc_html__( '(default)', 'smart-seo-booster' ) . '</em>' : esc_html( self::show_value( $row, $row->before_value ) ); ?></td>
							<td><?php echo '' === $row->after_value ? '<em>' . esc_html__( '(default)', 'smart-seo-booster' ) . '</em>' : esc_html( self::show_value( $row, $row->after_value ) ); ?></td>
							<td><?php echo esc_html( human_time_diff( strtotime( $row->created_at . ' UTC' ) ) ); ?></td>
							<td>
								<?php if ( $row->undone_at ) : ?>
									<?php echo 'seo-guru' === $row->undone_by ? esc_html__( 'Undone in SEO Guru', 'smart-seo-booster' ) : esc_html__( 'Undone', 'smart-seo-booster' ); ?>
								<?php elseif ( self::can_undo( $row ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php wp_nonce_field( 'smart_seo_guru_undo_' . (int) $row->id ); ?>
										<input type="hidden" name="action" value="smart_seo_guru_undo" />
										<input type="hidden" name="change" value="<?php echo esc_attr( (int) $row->id ); ?>" />
										<?php submit_button( __( 'Undo', 'smart-seo-booster' ), 'small', 'submit', false ); ?>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
