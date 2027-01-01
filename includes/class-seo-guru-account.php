<?php
/**
 * Connect this site to an SEO Guru account.
 *
 * OAuth 2.1 with PKCE: the site owner presses "Connect to SEO Guru", approves on seoguru.anupammondal.in and comes
 * back here with a one-time code. The plugin exchanges it for an access token (1 hour) and a refresh token (90 days,
 * replaced on every use), then registers this site with SEO Guru together with a random secret. SEO Guru signs its
 * requests to this site with that secret (see class-seo-guru-rest.php).
 *
 * Nothing is sent to SEO Guru until the owner presses Connect.
 *
 * @package SmartSEOBooster
 * @since 2.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO Guru account connection.
 */
class Smart_SEO_Guru_Account {

	const OPTION       = 'smart_seo_guru_account';
	const SCORE_CACHE  = 'smart_seo_guru_score';
	const CLIENT_ID    = 'wordpress';
	const NOTICE_QUERY = 'smart_seo_guru';
	const SCOPES       = 'sites:read sites:write audits:read audits:write';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_smart_seo_guru_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_smart_seo_guru_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_callback' ) );
	}

	/**
	 * SEO Guru's address (filterable for testing against a staging server).
	 *
	 * @return string
	 */
	public static function app_url() {
		return untrailingslashit( (string) apply_filters( 'smart_seo_guru_app_url', Smart_SEO_SEO_Guru::APP_URL ) );
	}

	/**
	 * The stored connection, or null.
	 *
	 * @return array|null
	 */
	public static function get() {
		$a = get_option( self::OPTION );
		return ( is_array( $a ) && ! empty( $a['refresh_token'] ) && ! empty( $a['secret'] ) ) ? $a : null;
	}

	/**
	 * Whether the site is connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return null !== self::get();
	}

	/**
	 * Forget the connection here.
	 */
	public static function forget() {
		delete_option( self::OPTION );
		delete_transient( self::SCORE_CACHE );
	}

	/**
	 * The address SEO Guru sends the owner back to. It must be https.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin.php?page=' . Smart_SEO_SEO_Guru::PAGE_SLUG );
	}

	/**
	 * SEO Guru only accepts https addresses.
	 *
	 * @return bool
	 */
	public static function can_connect() {
		return 'https' === wp_parse_url( self::redirect_uri(), PHP_URL_SCHEME );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private static function b64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE encoding
	}

	/**
	 * The SEO plugin that owns the title and description on this site.
	 *
	 * @return string yoast|rank-math|aioseo|seopress|smart-seo-booster
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rank-math';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		return 'smart-seo-booster';
	}

	/**
	 * Back to the SEO Guru page with a message.
	 *
	 * @param string $status  connected|disconnected|error.
	 * @param string $message Message.
	 */
	private static function back( $status, $message = '' ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => Smart_SEO_SEO_Guru::PAGE_SLUG,
					self::NOTICE_QUERY => $status,
					'msg'              => rawurlencode( $message ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * "Connect to SEO Guru": send the owner to SEO Guru's approval page.
	 */
	public static function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smart-seo-booster' ) );
		}
		check_admin_referer( 'smart_seo_guru_connect' );
		if ( ! self::can_connect() ) {
			self::back( 'error', __( 'Your site must use HTTPS to connect to SEO Guru.', 'smart-seo-booster' ) );
		}
		$verifier  = self::b64url( random_bytes( 32 ) );
		$challenge = self::b64url( hash( 'sha256', $verifier, true ) );
		$state     = bin2hex( random_bytes( 16 ) );
		set_transient(
			'ssb_sg_oauth_' . $state,
			array(
				'verifier' => $verifier,
				'user_id'  => get_current_user_id(),
			),
			10 * MINUTE_IN_SECONDS
		);
		$url = self::app_url() . '/connect?' . http_build_query(
			array(
				'client_id'             => self::CLIENT_ID,
				'redirect_uri'          => self::redirect_uri(),
				'response_type'         => 'code',
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
				'state'                 => $state,
				'scope'                 => self::SCOPES,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$host = wp_parse_url( self::app_url(), PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Back from SEO Guru with ?code=…&state=… (or ?error=…).
	 */
	public static function handle_callback() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the OAuth state (checked below) is the nonce
		if ( ! isset( $_GET['page'], $_GET['state'] ) || Smart_SEO_SEO_Guru::PAGE_SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = sanitize_key( wp_unslash( $_GET['state'] ) );
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable
		$saved = get_transient( 'ssb_sg_oauth_' . $state );
		delete_transient( 'ssb_sg_oauth_' . $state );
		if ( ! is_array( $saved ) || (int) $saved['user_id'] !== get_current_user_id() ) {
			self::back( 'error', __( 'That answer from SEO Guru did not match a connection started here. Press Connect again.', 'smart-seo-booster' ) );
		}
		if ( $error ) {
			self::back( 'error', 'access_denied' === $error ? __( 'You chose not to connect.', 'smart-seo-booster' ) : __( 'Connecting did not finish. Try again.', 'smart-seo-booster' ) );
		}
		$tokens = self::token_request(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'code_verifier' => $saved['verifier'],
				'redirect_uri'  => self::redirect_uri(),
			)
		);
		if ( is_wp_error( $tokens ) ) {
			self::back( 'error', $tokens->get_error_message() );
		}
		global $wp_version;
		$secret   = bin2hex( random_bytes( 32 ) );
		$response = self::send(
			'POST',
			'/api/v1/wordpress/connect',
			array(
				'siteUrl'       => home_url( '/' ),
				'restUrl'       => rest_url( 'seo-guru/v1/' ),
				'secret'        => $secret,
				'wpVersion'     => $wp_version,
				'pluginVersion' => SMART_SEO_VERSION,
				'seoPlugin'     => self::seo_plugin(),
				'multisite'     => is_multisite(),
			),
			$tokens['access_token']
		);
		if ( is_wp_error( $response ) || ! in_array( $response['code'], array( 200, 201 ), true ) || empty( $response['data']['connection']['id'] ) ) {
			self::revoke( $tokens['refresh_token'] );
			$why = is_wp_error( $response ) ? $response->get_error_message() : self::error_text( $response['data'], __( 'SEO Guru did not accept this site.', 'smart-seo-booster' ) );
			self::back( 'error', $why );
		}
		$data = $response['data'];
		update_option(
			self::OPTION,
			array_merge(
				$tokens,
				array(
					'connection_id' => (string) $data['connection']['id'],
					'site_id'       => (string) ( $data['connection']['siteId'] ?? ( $data['site']['id'] ?? '' ) ),
					'email'         => isset( $data['account']['email'] ) ? (string) $data['account']['email'] : '',
					'workspace'     => isset( $data['account']['workspace'] ) ? (string) $data['account']['workspace'] : '',
					'secret'        => $secret,
					'user_id'       => get_current_user_id(),
					'connected_at'  => time(),
				)
			),
			false
		);
		if ( isset( $data['site'] ) && is_array( $data['site'] ) ) {
			set_transient( self::SCORE_CACHE, self::score_from_site( $data['site'] ), HOUR_IN_SECONDS );
		}
		self::back( 'connected' );
	}

	/**
	 * A readable message from an error answer.
	 *
	 * @param mixed  $data     Decoded body.
	 * @param string $fallback Default.
	 * @return string
	 */
	private static function error_text( $data, $fallback ) {
		if ( is_array( $data ) ) {
			if ( ! empty( $data['error_description'] ) && is_string( $data['error_description'] ) ) {
				return $data['error_description'];
			}
			if ( ! empty( $data['error'] ) && is_string( $data['error'] ) ) {
				return $data['error'];
			}
		}
		return $fallback;
	}

	/**
	 * POST to the token endpoint.
	 *
	 * @param array $params Form fields (client_id is added).
	 * @return array|WP_Error {access_token, refresh_token, expires_at}
	 */
	private static function token_request( array $params ) {
		$response = wp_remote_post(
			self::app_url() . '/api/oauth/token',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array_merge( array( 'client_id' => self::CLIENT_ID ), $params ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'smart_seo_guru_network', __( 'Could not reach SEO Guru. Try again in a minute.', 'smart-seo-booster' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) || empty( $data['access_token'] ) || empty( $data['refresh_token'] ) ) {
			$error = is_array( $data ) && isset( $data['error'] ) ? (string) $data['error'] : '';
			return new WP_Error( 'invalid_grant' === $error ? 'smart_seo_guru_ended' : 'smart_seo_guru_token', self::error_text( $data, __( 'SEO Guru did not accept the sign-in. Try again.', 'smart-seo-booster' ) ) );
		}
		return array(
			'access_token'  => (string) $data['access_token'],
			'refresh_token' => (string) $data['refresh_token'],
			'expires_at'    => time() + ( isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600 ),
		);
	}

	/**
	 * A working access token, refreshed (and the rotated pair saved) when it expires within a minute.
	 *
	 * @return string|WP_Error
	 */
	public static function access_token() {
		$a = self::get();
		if ( ! $a ) {
			return new WP_Error( 'smart_seo_guru_not_connected', __( 'Not connected to SEO Guru.', 'smart-seo-booster' ) );
		}
		if ( (int) $a['expires_at'] - 60 > time() ) {
			return $a['access_token'];
		}
		$fresh = self::token_request(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $a['refresh_token'],
			)
		);
		if ( is_wp_error( $fresh ) ) {
			if ( 'smart_seo_guru_ended' === $fresh->get_error_code() ) {
				self::forget();
				return new WP_Error( 'smart_seo_guru_ended', __( 'The connection to SEO Guru has ended. Connect again.', 'smart-seo-booster' ) );
			}
			return $fresh;
		}
		update_option( self::OPTION, array_merge( $a, $fresh ), false );
		return $fresh['access_token'];
	}

	/**
	 * A JSON request to SEO Guru.
	 *
	 * @param string      $method GET|POST|DELETE.
	 * @param string      $path   Path on SEO Guru.
	 * @param array|null  $body   JSON body.
	 * @param string|null $token  Access token (default: the stored one, refreshed if needed).
	 * @return array|WP_Error {code, data}
	 */
	public static function send( $method, $path, $body = null, $token = null ) {
		if ( null === $token ) {
			$token = self::access_token();
			if ( is_wp_error( $token ) ) {
				return $token;
			}
		}
		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::app_url() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'smart_seo_guru_network', __( 'Could not reach SEO Guru. Try again in a minute.', 'smart-seo-booster' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code && self::is_connected() ) {
			// Disconnected on SEO Guru (Connected apps): forget it here too
			self::forget();
		}
		return array(
			'code' => $code,
			'data' => json_decode( wp_remote_retrieve_body( $response ), true ),
		);
	}

	/**
	 * Revoke a refresh token on SEO Guru (RFC 7009). Errors are ignored.
	 *
	 * @param string $refresh_token Token.
	 */
	private static function revoke( $refresh_token ) {
		wp_remote_post(
			self::app_url() . '/api/oauth/revoke',
			array(
				'timeout' => 15,
				'body'    => array(
					'token'     => $refresh_token,
					'client_id' => self::CLIENT_ID,
				),
			)
		);
	}

	/**
	 * "Disconnect": end the connection on SEO Guru, then forget it here.
	 */
	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smart-seo-booster' ) );
		}
		check_admin_referer( 'smart_seo_guru_disconnect' );
		$a = self::get();
		if ( $a ) {
			self::send( 'DELETE', '/api/v1/wordpress/connect' );
			self::revoke( $a['refresh_token'] );
		}
		self::forget();
		self::back( 'disconnected' );
	}

	/**
	 * Score fields from an API site object.
	 *
	 * @param array $site Site.
	 * @return array{score: int|null, at: string|null}
	 */
	private static function score_from_site( array $site ) {
		return array(
			'score' => isset( $site['lastScore'] ) && is_numeric( $site['lastScore'] ) ? (int) $site['lastScore'] : null,
			'at'    => isset( $site['lastAuditAt'] ) && is_string( $site['lastAuditAt'] ) ? $site['lastAuditAt'] : null,
		);
	}

	/**
	 * The site's saved score in SEO Guru (cached for an hour), or null.
	 *
	 * @return array{score: int|null, at: string|null}|null
	 */
	public static function saved_score() {
		$a = self::get();
		if ( ! $a || empty( $a['site_id'] ) ) {
			return null;
		}
		$cached = get_transient( self::SCORE_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$response = self::send( 'GET', '/api/v1/sites/' . rawurlencode( $a['site_id'] ) );
		if ( is_wp_error( $response ) || 200 !== $response['code'] || empty( $response['data']['site'] ) || ! is_array( $response['data']['site'] ) ) {
			return null;
		}
		$score = self::score_from_site( $response['data']['site'] );
		set_transient( self::SCORE_CACHE, $score, HOUR_IN_SECONDS );
		return $score;
	}

	/**
	 * Tell SEO Guru that a change it made was undone in wp-admin. Errors are ignored.
	 *
	 * @param string $change_id SEO Guru's change id.
	 */
	public static function report_undone( $change_id ) {
		if ( self::is_connected() ) {
			self::send( 'POST', '/api/v1/wordpress/changes/' . rawurlencode( $change_id ) . '/undone', array() );
		}
	}

	/**
	 * "Saved score 82 · 3 Jan 2027" line, or ''.
	 *
	 * @return string Plain text.
	 */
	public static function score_line() {
		$s = self::saved_score();
		if ( ! $s || null === $s['score'] ) {
			return '';
		}
		$when = $s['at'] ? strtotime( $s['at'] ) : false;
		return $when
			/* translators: 1: score out of 100, 2: date */
			? sprintf( __( 'Saved score %1$d/100 · %2$s', 'smart-seo-booster' ), $s['score'], wp_date( get_option( 'date_format' ), $when ) )
			/* translators: %d: score out of 100 */
			: sprintf( __( 'Saved score %d/100', 'smart-seo-booster' ), $s['score'] );
	}

	/**
	 * The account card on the SEO Guru page.
	 */
	public static function render_card() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display of a redirect result
		$status  = isset( $_GET[ self::NOTICE_QUERY ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_QUERY ] ) ) : '';
		$message = isset( $_GET['msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['msg'] ) ) ) : '';
		// phpcs:enable
		$a = self::get();
		if ( 'connected' === $status ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Connected to SEO Guru.', 'smart-seo-booster' ) . '</p></div>';
		} elseif ( 'disconnected' === $status ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Disconnected from SEO Guru.', 'smart-seo-booster' ) . '</p></div>';
		} elseif ( 'error' === $status ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
		?>
		<div class="card" style="max-width: 760px;">
			<h2><?php esc_html_e( 'Your SEO Guru account', 'smart-seo-booster' ); ?></h2>
			<?php if ( $a ) : ?>
				<p>
					<?php
					$who = trim( $a['email'] . ( $a['workspace'] ? ' · ' . $a['workspace'] : '' ) );
					if ( $who ) {
						/* translators: %s: account email and workspace */
						echo esc_html( sprintf( __( 'Connected to SEO Guru as %s.', 'smart-seo-booster' ), $who ) );
					} else {
						esc_html_e( 'Connected to SEO Guru.', 'smart-seo-booster' );
					}
					?>
				</p>
				<?php $line = self::score_line(); ?>
				<?php if ( $line ) : ?>
					<p><strong><?php echo esc_html( $line ); ?></strong></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Fixes you approve in SEO Guru (page titles and descriptions) are written to this site and listed below, each with Undo.', 'smart-seo-booster' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'smart_seo_guru_disconnect' ); ?>
					<input type="hidden" name="action" value="smart_seo_guru_disconnect" />
					<?php submit_button( __( 'Disconnect', 'smart-seo-booster' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php elseif ( ! self::can_connect() ) : ?>
				<p><?php esc_html_e( 'Your site must use HTTPS to connect to SEO Guru. Once it does, you can connect here to keep the site’s score in your account and apply fixes from SEO Guru.', 'smart-seo-booster' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Connect to keep this site’s score and history in your SEO Guru account, and to apply the fixes you approve in SEO Guru (page titles and descriptions) straight to this site, with Undo.', 'smart-seo-booster' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'smart_seo_guru_connect' ); ?>
					<input type="hidden" name="action" value="smart_seo_guru_connect" />
					<?php submit_button( __( 'Connect to SEO Guru', 'smart-seo-booster' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="description"><?php esc_html_e( 'Opens SEO Guru to sign in and approve. Nothing is sent before you do.', 'smart-seo-booster' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
