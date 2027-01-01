<?php
/**
 * SEO Guru gateway and IndexNow.
 *
 * - Serves this site's IndexNow key at /smart-seo-booster-indexnow.txt (and at /{key}.txt), so SEO Guru
 *   (https://seoguru.anupammondal.in) and the IndexNow search engines can verify the site with no setup.
 * - Optionally tells IndexNow search engines (Bing, Yandex, Seznam, Naver) when a post or page is published
 *   or updated. Off until the site owner switches it on.
 * - Links from wp-admin into SEO Guru: a dashboard widget, a page under Smart SEO Booster, and a
 *   "Check in SEO Guru" link on each published post and page.
 *
 * @package SmartSEOBooster
 * @since 2.2.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO Guru gateway and IndexNow support.
 */
class Smart_SEO_SEO_Guru {

	const APP_URL      = 'https://seoguru.anupammondal.in';
	const KEY_PATH     = 'smart-seo-booster-indexnow.txt';
	const OPTION       = 'smart_seo_indexnow';
	const ENDPOINT     = 'https://api.indexnow.org/indexnow';
	const PAGE_SLUG    = 'smart-seo-guru';
	const NOTICE_QUERY = 'smart_seo_indexnow';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_key_file' ), 0 );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 20 );
		add_action( 'admin_post_smart_seo_indexnow_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_smart_seo_indexnow_send', array( __CLASS__, 'handle_send' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'add_dashboard_widget' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * Settings with defaults. The key is created on first use.
	 *
	 * @return array{key: string, auto_submit: int, last: array}
	 */
	public static function settings() {
		$saved    = get_option( self::OPTION, array() );
		$settings = wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'key'         => '',
				'auto_submit' => 0,
				'last'        => array(),
			)
		);
		if ( ! preg_match( '/^[a-zA-Z0-9]{32}$/', (string) $settings['key'] ) ) {
			$settings['key'] = wp_generate_password( 32, false, false );
			update_option( self::OPTION, $settings, false );
		}
		return $settings;
	}

	/**
	 * Address of SEO Guru with a page filled in.
	 *
	 * @param string $url Page to audit.
	 * @return string
	 */
	public static function audit_url( $url ) {
		return add_query_arg( 'url', rawurlencode( $url ), self::APP_URL . '/' );
	}

	/**
	 * Answer requests for the key file before WordPress routes them.
	 */
	public static function serve_key_file() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return;
		}
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base = trailingslashit( is_string( $home ) ? $home : '/' );
		$file = substr( $path, strlen( $base ) );
		if ( 0 !== strpos( $path, $base ) || '' === $file || false !== strpos( $file, '/' ) ) {
			return;
		}
		$key = self::settings()['key'];
		if ( self::KEY_PATH !== $file && $key . '.txt' !== $file ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=86400' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * Send page addresses to IndexNow.
	 *
	 * @param string[] $urls     Pages on this site.
	 * @param bool     $blocking Wait for the answer (manual send) or not (on publish).
	 * @return array{ok: bool, code: int, message: string}
	 */
	public static function submit( array $urls, $blocking = true ) {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_values(
			array_unique(
				array_filter(
					array_map( 'esc_url_raw', $urls ),
					function ( $u ) use ( $host ) {
						return wp_parse_url( $u, PHP_URL_HOST ) === $host;
					}
				)
			)
		);
		if ( empty( $urls ) ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				'message' => __( 'No pages on this site to send.', 'smart-seo-booster' ),
			);
		}
		$key      = self::settings()['key'];
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'  => $blocking ? 10 : 1,
				'blocking' => $blocking,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => home_url( '/' . self::KEY_PATH ),
						'urlList'     => array_slice( $urls, 0, 100 ),
					)
				),
			)
		);
		if ( ! $blocking ) {
			return array(
				'ok'      => true,
				'code'    => 0,
				'message' => '',
			);
		}
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				'message' => $response->get_error_message(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return array(
			'ok'      => in_array( $code, array( 200, 202 ), true ),
			'code'    => $code,
			'message' => self::describe( $code ),
		);
	}

	/**
	 * Plain-language result for an IndexNow response code.
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	public static function describe( $code ) {
		switch ( $code ) {
			case 200:
				return __( 'Sent. Bing and the other IndexNow search engines usually visit within minutes to a few hours.', 'smart-seo-booster' );
			case 202:
				return __( 'Received. The search engines are still checking your key; later submissions go through straight away.', 'smart-seo-booster' );
			case 403:
				return __( 'The search engines could not read your key file. Check that the key file link below opens.', 'smart-seo-booster' );
			case 422:
				return __( 'The search engines say these pages do not belong to this site.', 'smart-seo-booster' );
			case 429:
				return __( 'Too many submissions. Try again later.', 'smart-seo-booster' );
			default:
				/* translators: %d: HTTP status code */
				return sprintf( __( 'The search engines did not accept the request (code %d). Try again later.', 'smart-seo-booster' ), $code );
		}
	}

	/**
	 * Tell IndexNow when a public post or page is published or updated (if switched on).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_status_change( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || ! $post instanceof WP_Post ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		if ( ! empty( $post->post_password ) || ( function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) ) {
			return;
		}
		if ( empty( self::settings()['auto_submit'] ) ) {
			return;
		}
		// The block editor saves twice; send once a minute per post at most
		$throttle = 'smart_seo_indexnow_' . $post->ID;
		if ( get_transient( $throttle ) ) {
			return;
		}
		set_transient( $throttle, 1, MINUTE_IN_SECONDS );
		$url = get_permalink( $post );
		if ( $url ) {
			self::submit( array( $url ), false );
		}
	}

	/**
	 * Page under Smart SEO Booster.
	 */
	public static function add_menu() {
		add_submenu_page(
			'smart-seo',
			esc_html__( 'SEO Guru and IndexNow', 'smart-seo-booster' ),
			esc_html__( 'SEO Guru', 'smart-seo-booster' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Back to the page with a result message.
	 *
	 * @param string $status ok|error|saved.
	 * @param string $message Message.
	 */
	private static function back( $status, $message = '' ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => self::PAGE_SLUG,
					self::NOTICE_QUERY => $status,
					'msg'              => rawurlencode( $message ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Save the automatic-submission setting.
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this.', 'smart-seo-booster' ) );
		}
		check_admin_referer( 'smart_seo_indexnow_save' );
		$settings                = self::settings();
		$settings['auto_submit'] = empty( $_POST['auto_submit'] ) ? 0 : 1;
		update_option( self::OPTION, $settings, false );
		self::back( 'saved' );
	}

	/**
	 * Send pages now.
	 */
	public static function handle_send() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smart-seo-booster' ) );
		}
		check_admin_referer( 'smart_seo_indexnow_send' );
		$raw    = isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '';
		$urls   = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		$result = self::submit( $urls ? $urls : array( home_url( '/' ) ) );

		$settings         = self::settings();
		$settings['last'] = array(
			'time' => time(),
			'ok'   => $result['ok'],
			'code' => $result['code'],
		);
		update_option( self::OPTION, $settings, false );
		self::back( $result['ok'] ? 'ok' : 'error', $result['message'] );
	}

	/**
	 * The SEO Guru page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$key_url  = home_url( '/' . self::KEY_PATH );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display of a redirect result
		$status  = isset( $_GET[ self::NOTICE_QUERY ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_QUERY ] ) ) : '';
		$message = isset( $_GET['msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['msg'] ) ) ) : '';
		// phpcs:enable
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SEO Guru and IndexNow', 'smart-seo-booster' ); ?></h1>

			<?php if ( 'saved' === $status ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'smart-seo-booster' ); ?></p></div>
			<?php elseif ( 'ok' === $status ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
			<?php elseif ( 'error' === $status ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>

			<?php Smart_SEO_Guru_Account::render_card(); ?>

			<?php Smart_SEO_Guru_Rest::render_changes(); ?>

			<div class="card" style="max-width: 760px;">
				<h2><?php esc_html_e( 'Full audit in SEO Guru', 'smart-seo-booster' ); ?></h2>
				<p><?php esc_html_e( 'SEO Guru checks any page from your phone or computer: a score out of 100, the fixes that matter most with copy-paste code, real-visitor speed over six months, and a PDF report for clients.', 'smart-seo-booster' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( self::audit_url( home_url( '/' ) ) ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Audit this site in SEO Guru', 'smart-seo-booster' ); ?>
					</a>
				</p>
				<p class="description"><?php esc_html_e( 'Tip: each published post and page also has a “Check in SEO Guru” link in the list of posts.', 'smart-seo-booster' ); ?></p>
			</div>

			<div class="card" style="max-width: 760px;">
				<h2><?php esc_html_e( 'Tell search engines about changes (IndexNow)', 'smart-seo-booster' ); ?></h2>
				<p><?php esc_html_e( 'IndexNow asks Bing, Yandex, Seznam and Naver to visit a page again within minutes instead of days. Google does not use IndexNow.', 'smart-seo-booster' ); ?></p>
				<p>
					<?php esc_html_e( 'Your key file:', 'smart-seo-booster' ); ?>
					<a href="<?php echo esc_url( $key_url ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $key_url ); ?></code></a>
					<br /><span class="description"><?php esc_html_e( 'Served by this plugin; nothing to upload. SEO Guru finds it too, so its “Tell search engines” button works with no setup.', 'smart-seo-booster' ); ?></span>
				</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'smart_seo_indexnow_save' ); ?>
					<input type="hidden" name="action" value="smart_seo_indexnow_save" />
					<p>
						<label>
							<input type="checkbox" name="auto_submit" value="1" <?php checked( ! empty( $settings['auto_submit'] ) ); ?> />
							<?php esc_html_e( 'Tell IndexNow search engines automatically when I publish or update a post or page', 'smart-seo-booster' ); ?>
						</label>
						<br /><span class="description"><?php esc_html_e( 'Sends only the page address to api.indexnow.org. Password-protected and draft posts are never sent.', 'smart-seo-booster' ); ?></span>
					</p>
					<?php submit_button( __( 'Save', 'smart-seo-booster' ), 'secondary', 'submit', false ); ?>
				</form>

				<hr />
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'smart_seo_indexnow_send' ); ?>
					<input type="hidden" name="action" value="smart_seo_indexnow_send" />
					<p>
						<label for="smart-seo-indexnow-urls"><strong><?php esc_html_e( 'Send pages now', 'smart-seo-booster' ); ?></strong> <?php esc_html_e( '(one address per line, up to 100; empty sends the home page)', 'smart-seo-booster' ); ?></label><br />
						<textarea id="smart-seo-indexnow-urls" name="urls" rows="4" class="large-text code" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"></textarea>
					</p>
					<?php submit_button( __( 'Tell search engines', 'smart-seo-booster' ), 'primary', 'submit', false ); ?>
				</form>
				<?php if ( ! empty( $settings['last']['time'] ) ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: 1: time ago, 2: result */
							esc_html__( 'Last manual send: %1$s ago (%2$s).', 'smart-seo-booster' ),
							esc_html( human_time_diff( (int) $settings['last']['time'] ) ),
							$settings['last']['ok'] ? esc_html__( 'accepted', 'smart-seo-booster' ) : esc_html__( 'not accepted', 'smart-seo-booster' )
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Dashboard widget with a link into SEO Guru.
	 */
	public static function add_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'smart_seo_guru_widget',
			esc_html__( 'SEO Guru', 'smart-seo-booster' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Dashboard widget body.
	 */
	public static function render_dashboard_widget() {
		$line = Smart_SEO_Guru_Account::is_connected() ? Smart_SEO_Guru_Account::score_line() : '';
		?>
		<?php if ( $line ) : ?>
			<p><strong><?php echo esc_html( $line ); ?></strong> <?php esc_html_e( 'in your SEO Guru account.', 'smart-seo-booster' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'See your site’s SEO score, the fixes that matter most and real-visitor speed in SEO Guru.', 'smart-seo-booster' ); ?></p>
		<?php endif; ?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( self::audit_url( home_url( '/' ) ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Audit this site', 'smart-seo-booster' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>"><?php echo Smart_SEO_Guru_Account::is_connected() ? esc_html__( 'SEO Guru settings', 'smart-seo-booster' ) : esc_html__( 'Connect and IndexNow', 'smart-seo-booster' ); ?></a>
		</p>
		<?php
	}

	/**
	 * "Check in SEO Guru" under each published post and page.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		if ( 'publish' === $post->post_status && empty( $post->post_password ) && is_post_type_viewable( $post->post_type ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['smart_seo_guru'] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( self::audit_url( get_permalink( $post ) ) ),
				esc_html__( 'Check in SEO Guru', 'smart-seo-booster' )
			);
		}
		return $actions;
	}
}
