<?php
/**
 * Signed REST routes SEO Guru calls to read and apply approved fixes, and the undo log.
 *
 * Routes (POST, JSON) under /wp-json/seo-guru/v1/: status, meta/get, meta/set, undo. Every request must carry
 * X-SEO-Guru-Timestamp, X-SEO-Guru-Nonce and X-SEO-Guru-Signature = HMAC-SHA256 with the secret this site gave
 * SEO Guru when it connected. Only the page title and meta description of published posts, pages and products
 * can be written, into the SEO plugin the site already uses, and every change is logged with Undo.
 *
 * @package SmartSEOBooster
 * @since 2.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO Guru REST routes and change log.
 */
class Smart_SEO_Guru_Rest {

	const NS         = 'seo-guru/v1';
	const TABLE      = 'ssb_seo_guru_changes';
	const DB_OPTION  = 'smart_seo_guru_db';
	const DB_VERSION = '1';
	const WINDOW     = 300;
	const MAX_LENGTH = array(
		'title'       => 200,
		'description' => 500,
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'admin_post_smart_seo_guru_undo', array( __CLASS__, 'handle_admin_undo' ) );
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
	 * Create or upgrade the change log table.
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
  before_value text NOT NULL,
  after_value text NOT NULL,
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
	 * The four routes.
	 */
	public static function register_routes() {
		$routes = array(
			'status'   => 'route_status',
			'meta/get' => 'route_meta_get',
			'meta/set' => 'route_meta_set',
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
	 * Post meta keys per SEO plugin.
	 *
	 * @param string $source SEO plugin.
	 * @param string $field  title|description.
	 * @return string|null Meta key, or null for AIOSEO (its own table).
	 */
	private static function meta_key( $source, $field ) {
		$keys = array(
			'yoast'             => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' ),
			'rank-math'         => array( 'rank_math_title', 'rank_math_description' ),
			'seopress'          => array( '_seopress_titles_title', '_seopress_titles_desc' ),
			'smart-seo-booster' => array( '_smart_seo_title', '_smart_seo_description' ),
		);
		if ( ! isset( $keys[ $source ] ) ) {
			return null;
		}
		return $keys[ $source ][ 'title' === $field ? 0 : 1 ];
	}

	/**
	 * Read a field where the site keeps it.
	 *
	 * @param int    $post_id Post.
	 * @param string $field   title|description.
	 * @param string $source  SEO plugin.
	 * @return string
	 */
	public static function read_field( $post_id, $field, $source ) {
		$key = self::meta_key( $source, $field );
		if ( $key ) {
			return (string) get_post_meta( $post_id, $key, true );
		}
		global $wpdb;
		$column = 'title' === $field ? 'title' : 'description';
		$table  = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- AIOSEO keeps SEO fields in its own table; column is one of two fixed names
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT $column FROM $table WHERE post_id = %d", $post_id ) );
		return (string) $value;
	}

	/**
	 * Write a field where the site keeps it ('' clears it so the SEO plugin's default applies again).
	 *
	 * @param int    $post_id Post.
	 * @param string $field   title|description.
	 * @param string $source  SEO plugin.
	 * @param string $value   Value.
	 */
	public static function write_field( $post_id, $field, $source, $value ) {
		$key = self::meta_key( $source, $field );
		if ( $key ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
			return;
		}
		global $wpdb;
		$table  = $wpdb->prefix . 'aioseo_posts';
		$column = 'title' === $field ? 'title' : 'description';
		$now    = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE post_id = %d", $post_id ) );
		if ( $exists ) {
			$wpdb->update(
				$table,
				array(
					$column   => '' === $value ? null : $value,
					'updated' => $now,
				),
				array( 'post_id' => $post_id )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'post_id' => $post_id,
					$column   => $value,
					'created' => $now,
					'updated' => $now,
				)
			);
		}
		// phpcs:enable
		clean_post_cache( $post_id );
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
				'fields'        => array( 'title', 'description' ),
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
		return rest_ensure_response(
			array(
				'postId'      => $post->ID,
				'postType'    => $post->post_type,
				'editUrl'     => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
				'title'       => array(
					'value'  => self::read_field( $post->ID, 'title', $source ),
					'source' => $source,
				),
				'description' => array(
					'value'  => self::read_field( $post->ID, 'description', $source ),
					'source' => $source,
				),
			)
		);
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
	 * The `meta/set` route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_meta_set( WP_REST_Request $request ) {
		$field     = $request->get_param( 'field' );
		$value     = $request->get_param( 'value' );
		$change_id = $request->get_param( 'changeId' );
		if ( ! is_string( $field ) || ! isset( self::MAX_LENGTH[ $field ] ) ) {
			return self::error( 'seo_guru_bad_field', __( 'Only the title and description can be changed.', 'smart-seo-booster' ), 400 );
		}
		if ( ! self::valid_change_id( $change_id ) ) {
			return self::error( 'seo_guru_bad_change', __( 'Missing change id.', 'smart-seo-booster' ), 400 );
		}
		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
		if ( '' === $value || mb_strlen( $value ) > self::MAX_LENGTH[ $field ] ) {
			return self::error( 'seo_guru_bad_value', __( 'The new text is empty or too long.', 'smart-seo-booster' ), 400 );
		}
		$post = self::post_for_url( $request->get_param( 'url' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$account = Smart_SEO_Guru_Account::get();
		if ( empty( $account['user_id'] ) || ! user_can( (int) $account['user_id'], 'edit_post', $post->ID ) ) {
			return self::error( 'seo_guru_forbidden', __( 'The person who connected this site can no longer edit this page.', 'smart-seo-booster' ), 403 );
		}
		self::maybe_install();
		if ( self::find_change( $change_id ) ) {
			return self::error( 'seo_guru_already_applied', __( 'This change was already applied.', 'smart-seo-booster' ), 409 );
		}
		$source = Smart_SEO_Guru_Account::seo_plugin();
		$before = self::read_field( $post->ID, $field, $source );
		self::write_field( $post->ID, $field, $source, $value );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			self::table(),
			array(
				'change_id'    => strtolower( $change_id ),
				'post_id'      => $post->ID,
				'field'        => $field,
				'meta_source'  => $source,
				'before_value' => $before,
				'after_value'  => $value,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		return rest_ensure_response(
			array(
				'changeId' => strtolower( $change_id ),
				'postId'   => $post->ID,
				'field'    => $field,
				'before'   => $before,
				'after'    => $value,
				'source'   => $source,
			)
		);
	}

	/**
	 * Restore a logged change if the field still holds what SEO Guru wrote.
	 *
	 * @param object $row Log row.
	 * @param string $by  seo-guru|wp-admin.
	 * @return string|WP_Error The restored value.
	 */
	private static function restore( $row, $by ) {
		if ( $row->undone_at ) {
			return self::error( 'seo_guru_already_undone', __( 'This change was already undone.', 'smart-seo-booster' ), 409 );
		}
		$current = self::read_field( (int) $row->post_id, $row->field, $row->meta_source );
		if ( $current !== $row->after_value ) {
			return self::error( 'seo_guru_changed_since', __( 'This field was edited after the change, so it was left as it is.', 'smart-seo-booster' ), 409 );
		}
		self::write_field( (int) $row->post_id, $row->field, $row->meta_source, $row->before_value );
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
		$row       = self::valid_change_id( $change_id ) ? self::find_change( $change_id ) : null;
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
	 * Undo from wp-admin, then tell SEO Guru.
	 */
	public static function handle_admin_undo() {
		$id = isset( $_POST['change'] ) ? absint( $_POST['change'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next
		check_admin_referer( 'smart_seo_guru_undo_' . $id );
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
		if ( ! $row || ! current_user_can( 'edit_post', (int) $row->post_id ) ) {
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
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Not undone: the field was edited after the change, so it was left as it is.', 'smart-seo-booster' ) . '</p></div>';
		} elseif ( $undo ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'That change was already undone.', 'smart-seo-booster' ) . '</p></div>';
		}
		if ( ! $rows && ! Smart_SEO_Guru_Account::is_connected() ) {
			return;
		}
		$labels = array(
			'title'       => __( 'Title', 'smart-seo-booster' ),
			'description' => __( 'Description', 'smart-seo-booster' ),
		);
		?>
		<div class="card" style="max-width: 960px;">
			<h2><?php esc_html_e( 'Changes made from SEO Guru', 'smart-seo-booster' ); ?></h2>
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
								<?php if ( current_user_can( 'edit_post', (int) $row->post_id ) ) : ?>
									<a href="<?php echo esc_url( get_edit_post_link( (int) $row->post_id ) ); ?>"><?php echo esc_html( get_the_title( (int) $row->post_id ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( get_the_title( (int) $row->post_id ) ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( isset( $labels[ $row->field ] ) ? $labels[ $row->field ] : $row->field ); ?></td>
							<td><?php echo '' === $row->before_value ? '<em>' . esc_html__( '(default)', 'smart-seo-booster' ) . '</em>' : esc_html( $row->before_value ); ?></td>
							<td><?php echo esc_html( $row->after_value ); ?></td>
							<td><?php echo esc_html( human_time_diff( strtotime( $row->created_at . ' UTC' ) ) ); ?></td>
							<td>
								<?php if ( $row->undone_at ) : ?>
									<?php echo 'seo-guru' === $row->undone_by ? esc_html__( 'Undone in SEO Guru', 'smart-seo-booster' ) : esc_html__( 'Undone', 'smart-seo-booster' ); ?>
								<?php elseif ( current_user_can( 'edit_post', (int) $row->post_id ) ) : ?>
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
