<?php
defined( 'ABSPATH' ) || exit;

/**
 * Połączenie z kontem Google przez RM Connect (serwer REDMUSTANG®).
 *
 * Właściciel wizytówki loguje się w Google i wyraża zgodę na ekranie Google.
 * Token Google zostaje na serwerze RM Connect (zaszyfrowany) – ta strona dostaje tylko
 * identyfikator połączenia i własny sekret, którymi może pobierać opinie swojej wizytówki.
 * Nie potrzeba klucza API, projektu w Google Cloud ani karty płatniczej.
 */
class RMGR_Connect {

	const OPT = 'rmgr_connect';

	public static function init() {
		add_action( 'admin_post_rmgr_connect_start', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_rmgr_connect_return', array( __CLASS__, 'back_from_google' ) );
		add_action( 'admin_post_rmgr_connect_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'wp_ajax_rmgr_connect_locations', array( __CLASS__, 'ajax_locations' ) );
		add_action( 'wp_ajax_rmgr_connect_select', array( __CLASS__, 'ajax_select' ) );
	}

	/* ---------- stan ---------- */

	/** Adres API serwera RM Connect (zmiana: stała RMGR_CONNECT_SERVER lub filtr rmgr_connect_server). */
	public static function server() {
		$url = defined( 'RMGR_CONNECT_SERVER' ) ? RMGR_CONNECT_SERVER : 'https://plugins.redmustang.pl';
		return untrailingslashit( (string) apply_filters( 'rmgr_connect_server', $url ) ) . '/wp-json/rmls/v1';
	}

	public static function site() {
		return home_url();
	}

	public static function data() {
		$d = get_option( self::OPT, array() );
		return wp_parse_args(
			is_array( $d ) ? $d : array(),
			array(
				'conn_id'      => '',
				'secret'       => '',
				'connected_at' => 0,
				'tier'         => '',
			)
		);
	}

	public static function is_connected() {
		$d = self::data();
		return '' !== $d['conn_id'] && '' !== $d['secret'];
	}

	/* ---------- szyfrowanie sekretu połączenia ---------- */

	private static function key() {
		$k = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' );
		return hash( 'sha256', $k ? $k : wp_salt( 'auth' ), true );
	}

	private static function encrypt( $plain ) {
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv  = random_bytes( 16 );
			$enc = openssl_encrypt( (string) $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
			if ( false !== $enc ) {
				return 'enc1:' . base64_encode( $iv . $enc ); // phpcs:ignore
			}
		}
		return 'b64:' . base64_encode( (string) $plain ); // phpcs:ignore
	}

	private static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'enc1:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $stored, 5 ) ); // phpcs:ignore
			$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
			return false === $out ? '' : $out;
		}
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			return (string) base64_decode( substr( $stored, 4 ) ); // phpcs:ignore
		}
		return $stored;
	}

	/* ---------- zapytania do serwera ---------- */

	/**
	 * Zapytanie do RM Connect w imieniu tej strony.
	 * Add-ons can add their own fields to the request with the rmgr_connect_request_body filter.
	 *
	 * @return array|WP_Error
	 */
	public static function request( $endpoint, array $body = array() ) {
		$d = self::data();
		if ( ! self::is_connected() ) {
			return new WP_Error( 'rmgr_not_connected', __( 'Connect your Google account in the plugin settings.', 'rm-local-reviews-for-google' ) );
		}
		$body = array_merge(
			$body,
			array(
				'conn_id'     => $d['conn_id'],
				'conn_secret' => self::decrypt( $d['secret'] ),
				'site'        => self::site(),
				'version'     => RMGR_VERSION,
			)
		);
		$extra = apply_filters( 'rmgr_connect_request_body', array(), $endpoint );
		if ( is_array( $extra ) ) {
			// Core fields cannot be overridden.
			$body = array_merge( array_map( 'strval', array_filter( $extra, 'is_scalar' ) ), $body );
		}
		return self::post( $endpoint, $body );
	}

	/** @return array|WP_Error */
	private static function post( $endpoint, array $body ) {
		$r = wp_remote_post(
			self::server() . '/' . ltrim( $endpoint, '/' ),
			array(
				'timeout' => 45,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $r ) ) {
			/* translators: %s: error */
			return new WP_Error( 'rmgr_http', sprintf( __( 'Cannot reach the RM Local server: %s', 'rm-local-reviews-for-google' ), $r->get_error_message() ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $data ) ) {
			/* translators: %d: HTTP status */
			return new WP_Error( 'rmgr_json', sprintf( __( 'The RM Local server is temporarily unavailable (HTTP %d). Try again later.', 'rm-local-reviews-for-google' ), (int) wp_remote_retrieve_response_code( $r ) ) );
		}
		if ( empty( $data['success'] ) && in_array( (string) ( $data['code'] ?? '' ), array( 'rest_no_route', 'rest_invalid_handler' ), true ) ) {
			// Serwer odpowiada, ale nie zna tej funkcji – serwer RM Connect jest starszy niż wtyczka.
			return new WP_Error( 'rmgr_server_old', __( 'The RM Local server does not support this plugin version yet. Your reviews stay unchanged – contact us: plugins@redmustang.pl.', 'rm-local-reviews-for-google' ) );
		}
		if ( empty( $data['success'] ) ) {
			if ( 'not_connected' === ( $data['code'] ?? '' ) ) {
				// Połączenie usunięte na serwerze albo dostęp cofnięty w koncie Google – trzeba połączyć ponownie.
				delete_option( self::OPT );
			}
			$code = sanitize_key( (string) ( $data['code'] ?? 'error' ) );
			$msgs = self::server_messages();
			return new WP_Error( 'rmgr_' . $code, $msgs[ $code ] ?? (string) ( $data['message'] ?? __( 'Unknown error.', 'rm-local-reviews-for-google' ) ) );
		}
		return $data;
	}

	/* ---------- łączenie ---------- */

	public static function start_url( $from = 'settings' ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=rmgr_connect_start&from=' . rawurlencode( $from ) ), 'rmgr_connect_start' );
	}

	private static function back_url( $from ) {
		return 'wizard' === $from ? RMGR_Wizard::url( 'firma' ) : RMGR_App::url( 'settings' );
	}

	private static function go( $from, $msg ) {
		$url = add_query_arg( 'rmgr_msg', $msg, self::back_url( $from ) );
		wp_safe_redirect( $url . ( 'wizard' === $from ? '' : '#rmgr-polaczenie' ) );
		exit;
	}

	public static function start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_connect_start' );
		$from  = ( isset( $_GET['from'] ) && 'wizard' === $_GET['from'] ) ? 'wizard' : 'settings';
		$state = wp_generate_password( 32, false );
		// PKCE: serwer wyda dane połączenia tylko temu, kto zna sekret (verifier) – kod z adresu w przeglądarce nie wystarczy.
		$verifier  = wp_generate_password( 64, false );
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore
		set_transient( 'rmgr_cn_' . get_current_user_id(), array( 'state' => $state, 'from' => $from, 'verifier' => $verifier ), 20 * MINUTE_IN_SECONDS );
		$url = add_query_arg(
			array(
				'site'      => rawurlencode( self::site() ),
				'return'    => rawurlencode( admin_url( 'admin-post.php?action=rmgr_connect_return' ) ),
				'state'     => $state,
				'challenge' => $challenge,
			),
			self::server() . '/connect/start'
		);
		wp_redirect( $url ); // phpcs:ignore -- serwer RM Connect (inna domena).
		exit;
	}

	public static function back_from_google() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		$pending = get_transient( 'rmgr_cn_' . get_current_user_id() );
		delete_transient( 'rmgr_cn_' . get_current_user_id() );
		$from   = is_array( $pending ) ? $pending['from'] : 'settings';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth callback; CSRF is protected by the state parameter verified with hash_equals() below.
		$state  = isset( $_GET['rmgr_state'] ) ? sanitize_text_field( wp_unslash( $_GET['rmgr_state'] ) ) : '';
		$result = isset( $_GET['rmgr_connect'] ) ? sanitize_key( wp_unslash( $_GET['rmgr_connect'] ) ) : '';
		$code   = isset( $_GET['rmgr_code'] ) ? sanitize_text_field( wp_unslash( $_GET['rmgr_code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! is_array( $pending ) || ! hash_equals( (string) $pending['state'], $state ) ) {
			self::go( $from, 'cn_state' );
		}
		if ( 'ok' !== $result ) {
			self::go( $from, 'denied' === $result ? 'cn_denied' : 'cn_fail' );
		}
		$res  = self::post( 'connect/claim', array( 'code' => $code, 'site' => self::site(), 'verifier' => (string) ( $pending['verifier'] ?? '' ) ) );
		if ( is_wp_error( $res ) || empty( $res['conn_id'] ) || empty( $res['conn_secret'] ) ) {
			self::go( $from, 'cn_fail' );
		}
		if ( self::is_connected() ) {
			self::request( 'connect/disconnect' ); // Poprzednie połączenie (inne konto) – cofnij na serwerze.
		}
		update_option(
			self::OPT,
			array(
				'conn_id'      => sanitize_text_field( $res['conn_id'] ),
				'secret'       => self::encrypt( (string) $res['conn_secret'] ),
				'connected_at' => time(),
				'tier'         => '',
			),
			false
		);
		self::go( $from, 'cn_ok' );
	}

	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_connect_disconnect' );
		self::request( 'connect/disconnect' );
		delete_option( self::OPT );
		self::go( 'settings', 'cn_disconnected' );
	}

	/** Przy usuwaniu wtyczki: cofnij dostęp na serwerze (bez czekania na odpowiedź). */
	public static function revoke_silently() {
		$d = self::data();
		if ( '' === $d['conn_id'] ) {
			return;
		}
		wp_remote_post(
			self::server() . '/connect/disconnect',
			array(
				'timeout'  => 5,
				'blocking' => false,
				'body'     => array(
					'conn_id'     => $d['conn_id'],
					'conn_secret' => self::decrypt( $d['secret'] ),
					'site'        => self::site(),
				),
			)
		);
	}

	/* ---------- wybór wizytówki ---------- */

	public static function ajax_locations() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You do not have permission.', 'rm-local-reviews-for-google' ), 403 );
		}
		check_ajax_referer( 'rmgr_search' );
		$res = self::request( 'gbp/locations' );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( $res->get_error_message() );
		}
		$list = array();
		foreach ( (array) ( $res['locations'] ?? array() ) as $l ) {
			if ( empty( $l['name'] ) || ! preg_match( '#^accounts/\d+/locations/\d+$#', (string) $l['name'] ) ) {
				continue;
			}
			$list[] = array(
				'name'      => (string) $l['name'],
				'title'     => sanitize_text_field( (string) ( $l['title'] ?? '' ) ),
				'address'   => sanitize_text_field( (string) ( $l['address'] ?? '' ) ),
				'place_id'  => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $l['place_id'] ?? '' ) ),
				'maps_url'  => esc_url_raw( (string) ( $l['maps_url'] ?? '' ) ),
				'write_url' => esc_url_raw( (string) ( $l['write_url'] ?? '' ) ),
				'account'   => sanitize_text_field( (string) ( $l['account'] ?? '' ) ),
			);
		}
		set_transient( 'rmgr_cn_locations', $list, HOUR_IN_SECONDS );
		wp_send_json_success( $list );
	}

	public static function ajax_select() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You do not have permission.', 'rm-local-reviews-for-google' ), 403 );
		}
		check_ajax_referer( 'rmgr_search' );
		$name = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		$list = get_transient( 'rmgr_cn_locations' );
		foreach ( is_array( $list ) ? $list : array() as $l ) {
			if ( $l['name'] !== $name ) {
				continue;
			}
			$s                      = RMGR_Plugin::settings();
			$s['source']            = 'gbp';
			$s['gbp_location']      = $l['name'];
			$s['gbp_location_meta'] = $l;
			$s['place_id']          = $l['place_id']; // Tylko identyfikator miejsca – do linku „Wystaw opinię”.
			RMGR_Plugin::save_settings( $s );
			$res = RMGR_Plugin::refresh();
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( $res->get_error_message() );
			}
			wp_send_json_success( count( RMGR_Plugin::data()['reviews'] ) );
		}
		wp_send_json_error( __( 'Business profile not found – refresh the list.', 'rm-local-reviews-for-google' ) );
	}

	/* ---------- widok (ustawienia i kreator) ---------- */

	public static function box( $from = 'settings' ) {
		$s    = RMGR_Plugin::settings();
		$meta = is_array( $s['gbp_location_meta'] ) ? $s['gbp_location_meta'] : array();
		if ( ! self::is_connected() ) {
			?>
			<p><?php esc_html_e( 'Sign in with the Google account that owns or manages your business profile. You don\'t need an API key or a Google Cloud account.', 'rm-local-reviews-for-google' ); ?></p>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( self::start_url( $from ) ); ?>"><?php esc_html_e( 'Connect with Google', 'rm-local-reviews-for-google' ); ?></a></p>
			<p class="description">
				<?php
				printf(
					wp_kses(
						/* translators: 1: privacy policy URL, 2: terms URL */
						__( 'You sign in on Google\'s page. The connection is handled by the RM Local service by REDMUSTANG – it only stores encrypted access to your business profile and does not store reviews. Details: <a href="%1$s" target="_blank" rel="noopener">privacy policy</a>, <a href="%2$s" target="_blank" rel="noopener">terms</a>. You can revoke access at any time with the “Disconnect” button or in your Google account settings.', 'rm-local-reviews-for-google' ),
						array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
					),
					esc_url( self::privacy_url() ),
					esc_url( self::terms_url() )
				);
				?>
			</p>
			<?php
			return;
		}
		?>
		<p class="rmgr-ok"><?php esc_html_e( 'Google account connected.', 'rm-local-reviews-for-google' ); ?>
			<?php if ( 'settings' === $from ) : ?>
				<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rmgr_connect_disconnect' ), 'rmgr_connect_disconnect' ) ); ?>" data-rmgr-danger data-rmgr-confirm-title="<?php esc_attr_e( 'Disconnect the Google account?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php esc_attr_e( 'Reviews will stop refreshing and replying to reviews will be unavailable. Fetched reviews will stay on the site for at most 30 days. You can reconnect the account at any time.', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Disconnect account', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Disconnect', 'rm-local-reviews-for-google' ); ?></a>
			<?php endif; ?>
		</p>
		<p>
			<?php if ( ! empty( $meta['title'] ) ) : ?>
				<?php esc_html_e( 'Selected business profile:', 'rm-local-reviews-for-google' ); ?> <strong><?php echo esc_html( $meta['title'] ); ?></strong> <?php echo esc_html( $meta['address'] ?? '' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'No business profile selected yet.', 'rm-local-reviews-for-google' ); ?>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Wybór wizytówki (K02 / U01): lista z wyszukiwaniem, zaznaczenie karty, „Zatwierdź”.
	 * Zmiana już wybranej firmy wymaga potwierdzenia skutków (rozdz. 8).
	 */
	public static function picker( $from = 'settings' ) {
		if ( ! self::is_connected() ) {
			return;
		}
		$s    = RMGR_Plugin::settings();
		$meta = is_array( $s['gbp_location_meta'] ) ? $s['gbp_location_meta'] : array();
		$cur  = (string) $s['gbp_location'];
		$wiz  = 'wizard' === $from;
		?>
		<div class="rmgr-picker" data-current="<?php echo esc_attr( $cur ); ?>" data-current-title="<?php echo esc_attr( $meta['title'] ?? '' ); ?>" data-autoload="<?php echo $wiz && '' === $cur ? '1' : '0'; ?>"
			data-after="<?php echo esc_url( $wiz ? RMGR_Wizard::url( 'firma' ) : RMGR_App::url( 'settings', array( 'rmgr_msg' => 'refreshed' ) ) ); ?>">
			<p><button type="button" class="button<?php echo '' === $cur ? ' button-primary' : ''; ?> rmgr-picker__load"><?php echo '' === $cur ? esc_html__( 'Show my business profiles', 'rm-local-reviews-for-google' ) : esc_html__( 'Change business profile', 'rm-local-reviews-for-google' ); ?></button></p>
			<div class="rmgr-picker__panel" hidden>
				<p class="rmgr-picker__search"><label for="rmgr-picker-q-<?php echo esc_attr( $from ); ?>"><?php esc_html_e( 'Search by name or address', 'rm-local-reviews-for-google' ); ?></label>
				<input type="search" id="rmgr-picker-q-<?php echo esc_attr( $from ); ?>" class="regular-text rmgr-picker__q"></p>
				<div class="rmgr-picker__list" role="radiogroup" aria-label="<?php esc_attr_e( 'Business profiles available on the Google account', 'rm-local-reviews-for-google' ); ?>"></div>
				<div class="rmgr-picker__foot">
					<span class="rmgr-picker__sum" aria-live="polite"></span>
					<button type="button" class="button button-primary rmgr-picker__ok" disabled><?php echo $wiz ? esc_html__( 'Confirm and continue', 'rm-local-reviews-for-google' ) : esc_html__( 'Confirm selection', 'rm-local-reviews-for-google' ); ?></button>
				</div>
			</div>
			<p class="rmgr-picker__msg" role="status" aria-live="polite"></p>
		</div>
		<?php
	}

	public static function privacy_url() {
		return (string) apply_filters( 'rmgr_connect_privacy_url', 'https://plugins.redmustang.pl/polityka-prywatnosci/' );
	}

	public static function terms_url() {
		return (string) apply_filters( 'rmgr_connect_terms_url', 'https://plugins.redmustang.pl/regulamin/' );
	}

	/** Komunikaty błędów serwera w języku tej strony (serwer odpowiada po polsku). */
	private static function server_messages() {
		return array(
			'not_connected' => __( 'Access to the Google account has expired or was revoked. Connect again.', 'rm-local-reviews-for-google' ),
			'wrong_site'    => __( 'This connection belongs to another site. Connect again.', 'rm-local-reviews-for-google' ),
			'invalid_code'  => __( 'The connection code has expired. Connect again.', 'rm-local-reviews-for-google' ),
			'pro_required'  => __( 'This feature requires the Pro version.', 'rm-local-reviews-for-google' ),
			'bad_location'  => __( 'Invalid business profile. Choose it again.', 'rm-local-reviews-for-google' ),
			'bad_reply'     => __( 'Invalid reply.', 'rm-local-reviews-for-google' ),
			'rate_limited'  => __( 'Too many requests. Try again in a few minutes.', 'rm-local-reviews-for-google' ),
			'google_auth'   => __( 'Could not refresh access to Google. Try again later.', 'rm-local-reviews-for-google' ),
			'google_http'   => __( 'Cannot reach Google. Try again later.', 'rm-local-reviews-for-google' ),
		);
	}

	public static function messages() {
		return array(
			'cn_ok'           => array( 'success', __( 'Google account connected. Choose your business profile.', 'rm-local-reviews-for-google' ) ),
			'cn_fail'         => array( 'error', __( 'Could not connect the Google account. Try again in a moment.', 'rm-local-reviews-for-google' ) ),
			'cn_denied'       => array( 'error', __( 'Google sign-in was cancelled.', 'rm-local-reviews-for-google' ) ),
			'cn_state'        => array( 'error', __( 'The sign-in session has expired. Please try again.', 'rm-local-reviews-for-google' ) ),
			'cn_disconnected' => array( 'success', __( 'Google account disconnected.', 'rm-local-reviews-for-google' ) ),
		);
	}
}
