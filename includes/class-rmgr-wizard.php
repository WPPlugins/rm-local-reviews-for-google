<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kreator (specyfikacja rozdz. 5, 7–11): powitanie → 1 Połącz Google → 2 Wybierz firmę →
 * 3 Dopasuj wygląd → 4 Dodaj na stronę → zakończenie z wynikami operacji.
 * Powitanie i zakończenie nie są numerowanymi krokami. Ponowne uruchomienie edytuje konfigurację.
 */
class RMGR_Wizard {

	const SLUG      = 'rmgr-kreator';
	const OPT_STATE = 'rmgr_wizard_state';
	const STEPS     = array( 'start', 'google', 'firma', 'wyglad', 'wstaw', 'gotowe' );

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_post_rmgr_wizard', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function url( $step = 'start' ) {
		return RMGR_App::url( 'wizard', array( 'krok' => $step ) );
	}

	public static function is_configured() {
		$s = RMGR_Plugin::settings();
		return 'gbp' === $s['source'] && ! empty( $s['gbp_location'] );
	}

	/** Stan kreatora: ostatni zapisany krok, identyfikator szkicu strony, wyniki zakończenia. */
	public static function state() {
		$st = get_option( self::OPT_STATE, array() );
		return wp_parse_args(
			is_array( $st ) ? $st : array(),
			array(
				'step'    => '',
				'done_at' => 0,
				'page_id' => (int) get_option( 'rmgr_wizard_page', 0 ),
				'results' => array(),
			)
		);
	}

	private static function set_state( array $changes ) {
		update_option( self::OPT_STATE, array_merge( self::state(), $changes ), false );
	}

	/** Po pierwszej aktywacji przenosi do kreatora (raz, tylko przy pojedynczej aktywacji). */
	public static function maybe_redirect() {
		if ( ! get_transient( 'rmgr_wizard_redirect' ) ) {
			return;
		}
		delete_transient( 'rmgr_wizard_redirect' );
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) || self::is_configured() ) { // phpcs:ignore
			return;
		}
		wp_safe_redirect( RMGR_App::url( 'start' ) );
		exit;
	}

	/** Ekran startowy wtyczki (menu „Opinie Google → Start”). */
	public static function start_page() {
		echo '<div class="rmgr-wiz">';
		self::step_start( RMGR_Plugin::settings() );
		echo '</div>';
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || self::is_configured() || RMGR_App::current() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
			return;
		}
		$st = self::state();
		printf(
			'<div class="notice notice-info"><p><strong>RM Local Reviews for Google:</strong> %1$s <a class="button button-primary" href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Google reviews will appear on your site after a short setup (about 3 minutes).', 'rm-local-reviews-for-google' ),
			esc_url( self::url( $st['step'] ? $st['step'] : 'start' ) ),
			$st['step'] ? esc_html__( 'Continue setup', 'rm-local-reviews-for-google' ) : esc_html__( 'Start setup', 'rm-local-reviews-for-google' )
		);
	}

	/* ---------- zapis ---------- */

	private static function save( array $changes ) {
		RMGR_Plugin::save_settings( array_merge( RMGR_Plugin::settings(), $changes ) );
	}

	private static function go( $step, $err = '', array $args = array() ) {
		if ( $err ) {
			// Treść błędu w pamięci serwera (na użytkownika), w adresie tylko znacznik – link nie podmieni komunikatu.
			set_transient( 'rmgr_wiz_err_' . get_current_user_id(), (string) $err, 5 * MINUTE_IN_SECONDS );
			$args['blad'] = 1;
		}
		wp_safe_redirect( add_query_arg( $args, self::url( $step ) ) );
		exit;
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_wizard' );
		$step = isset( $_POST['krok'] ) ? sanitize_key( wp_unslash( $_POST['krok'] ) ) : '';

		switch ( $step ) {
			case 'wyglad':
				$layout = isset( $_POST['layout'] ) ? sanitize_key( wp_unslash( $_POST['layout'] ) ) : 'panel';
				$theme  = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( $_POST['theme'] ) ) : 'light';
				$raw    = isset( $_POST['accent'] ) ? sanitize_text_field( wp_unslash( $_POST['accent'] ) ) : '';
				$accent = sanitize_hex_color( $raw );
				if ( '' !== $raw && ! $accent ) {
					self::go( 'wyglad', __( 'The button colour has an invalid format. Use #RRGGBB notation.', 'rm-local-reviews-for-google' ) );
				}
				self::save(
					array(
						'wizard_layout' => array_key_exists( $layout, RMGR_Integrations::layout_options() ) ? $layout : 'panel',
						'wizard_theme'  => array_key_exists( $theme, RMGR_Integrations::theme_options() ) ? $theme : 'light',
						'accent'        => $accent ? $accent : RMGR_Plugin::settings()['accent'],
					)
				);
				self::set_state( array( 'step' => 'wstaw' ) );
				self::go( 'wstaw' );
				break;

			case 'wstaw':
				$raw   = isset( $_POST['notify_emails'] ) ? sanitize_text_field( wp_unslash( $_POST['notify_emails'] ) ) : '';
				$parts = array_filter( array_map( 'trim', preg_split( '/[,;\s]+/', $raw ) ) );
				$bad   = array_filter(
					$parts,
					static function ( $e ) {
						return ! is_email( $e );
					}
				);
				if ( $bad ) {
					/* translators: %s: invalid e-mail addresses */
					self::go( 'wstaw', sprintf( __( 'Check the e-mail addresses: %s', 'rm-local-reviews-for-google' ), implode( ', ', $bad ) ), array( 'maile' => rawurlencode( $raw ) ) );
				}
				self::save( array( 'notify_emails' => implode( ', ', RMGR_Notify::recipients( $raw ) ) ) );

				$st              = self::state();
				$results         = self::results();
				$results['page'] = array( 'skip', '' );
				if ( ! empty( $_POST['create_page'] ) ) {
					$results['page'] = self::create_page( $st );
				}
				self::save( array( 'wizard_done' => time() ) );
				self::set_state( array( 'step' => '', 'done_at' => time(), 'results' => $results ) );
				self::go( 'gotowe' );
				break;

			case 'retry_page':
				$st              = self::state();
				$results         = $st['results'];
				$results['page'] = self::create_page( $st );
				self::set_state( array( 'results' => $results ) );
				self::go( 'gotowe' );
				break;
		}
		self::go( 'start' );
	}

	/** Jeden szkic strony „Opinie klientów” – bez duplikatów przy ponownym zakończeniu (rozdz. 10). */
	private static function create_page( array $st ) {
		$existing = (int) $st['page_id'];
		if ( $existing && get_post( $existing ) && 'trash' !== get_post_status( $existing ) ) {
			return array( 'exists', $existing );
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Customer reviews', 'rm-local-reviews-for-google' ),
				'post_content' => '<!-- wp:shortcode -->' . self::shortcode() . '<!-- /wp:shortcode -->',
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return array( 'fail', is_wp_error( $id ) ? $id->get_error_message() : '' );
		}
		update_option( 'rmgr_wizard_page', (int) $id, false );
		self::set_state( array( 'page_id' => (int) $id ) );
		return array( 'ok', (int) $id );
	}

	/** Faktyczny wynik oddzielnych operacji (rozdz. 11). */
	private static function results() {
		$s    = RMGR_Plugin::settings();
		$data = RMGR_Plugin::data();
		return array(
			'connect' => RMGR_Connect::is_connected() ? array( 'ok', '' ) : array( 'fail', '' ),
			'firm'    => ! empty( $s['gbp_location'] ) ? array( 'ok', $s['gbp_location_meta']['title'] ?? '' ) : array( 'fail', '' ),
			'fetch'   => $data['fetched_at'] ? array( 'ok', count( $data['reviews'] ) ) : array( 'fail', $data['last_error'] ),
			'look'    => array( 'ok', RMGR_Integrations::layout_options()[ $s['wizard_layout'] ?? 'panel' ] ?? '' ),
		);
	}

	public static function shortcode() {
		$s      = RMGR_Plugin::settings();
		$layout = $s['wizard_layout'] ?? 'panel';
		$theme  = $s['wizard_theme'] ?? 'light';
		return '[rm_google_reviews layout="' . $layout . '"' . ( 'light' !== $theme ? ' theme="' . $theme . '"' : '' ) . ']';
	}

	/* ---------- widok ---------- */

	private static function form_open( $step ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-rmgr-busy-form>';
		echo '<input type="hidden" name="action" value="rmgr_wizard"><input type="hidden" name="krok" value="' . esc_attr( $step ) . '">';
		wp_nonce_field( 'rmgr_wizard' );
	}

	public static function page() {
		$step = isset( $_GET['krok'] ) ? sanitize_key( wp_unslash( $_GET['krok'] ) ) : 'start'; // phpcs:ignore
		$step = in_array( $step, self::STEPS, true ) ? $step : 'start';
		$err  = '';
		if ( isset( $_GET['blad'] ) ) { // phpcs:ignore
			$err = (string) get_transient( 'rmgr_wiz_err_' . get_current_user_id() );
			delete_transient( 'rmgr_wiz_err_' . get_current_user_id() );
		}
		$msg  = isset( $_GET['rmgr_msg'] ) ? sanitize_key( wp_unslash( $_GET['rmgr_msg'] ) ) : ''; // phpcs:ignore
		$msgs = RMGR_Connect::messages();
		if ( isset( $msgs[ $msg ] ) && 'error' === $msgs[ $msg ][0] ) {
			$err = $msgs[ $msg ][1];
		}
		if ( in_array( $step, array( 'firma', 'wyglad', 'wstaw' ), true ) && ! RMGR_Connect::is_connected() ) {
			$step = 'google';
		}
		if ( in_array( $step, array( 'google', 'firma', 'wyglad', 'wstaw' ), true ) ) {
			self::set_state( array( 'step' => $step ) );
		}
		$s      = RMGR_Plugin::settings();
		$num    = array( 'google' => 1, 'firma' => 2, 'wyglad' => 3, 'wstaw' => 4 );
		$labels = array(
			'google' => __( 'Connect Google', 'rm-local-reviews-for-google' ),
			'firma'  => __( 'Choose your business', 'rm-local-reviews-for-google' ),
			'wyglad' => __( 'Adjust the appearance', 'rm-local-reviews-for-google' ),
			'wstaw'  => __( 'Add to your site', 'rm-local-reviews-for-google' ),
		);
		$cur = $num[ $step ] ?? 0;
		?>
		<div class="rmgr-wiz">
			<?php if ( $cur ) : ?>
				<ol class="rmgr-wiz__steps" aria-label="<?php esc_attr_e( 'Setup progress', 'rm-local-reviews-for-google' ); ?>">
					<?php foreach ( $num as $k => $i ) : ?>
						<li class="<?php echo esc_attr( $i < $cur ? 'is-done' : ( $i === $cur ? 'is-current' : '' ) ); ?>" <?php echo $i === $cur ? 'aria-current="step"' : ''; ?>><span><?php echo $i < $cur ? '✓' : (int) $i; ?></span><?php echo esc_html( $labels[ $k ] ); ?></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<?php if ( 'start' === $step ) : ?>
				<?php if ( $err ) : ?>
					<div class="rmgr-notice rmgr-notice--error" role="alert"><span class="rmgr-notice__icon" aria-hidden="true">!</span><p><?php echo esc_html( $err ); ?></p></div>
				<?php endif; ?>
				<?php self::step_start( $s ); ?>
			<?php else : ?>
			<div class="rmgr-wiz__card">
				<?php if ( $err ) : ?>
					<div class="rmgr-notice rmgr-notice--error" role="alert"><span class="rmgr-notice__icon" aria-hidden="true">!</span><p><?php echo esc_html( $err ); ?></p></div>
				<?php endif; ?>
				<?php call_user_func( array( __CLASS__, 'step_' . $step ), $s ); ?>
			</div>
			<?php endif; ?>
			<?php if ( ! in_array( $step, array( 'start', 'gotowe' ), true ) ) : ?>
				<p class="rmgr-wiz__skip"><a href="<?php echo esc_url( RMGR_App::url( 'overview' ) ); ?>"><?php esc_html_e( 'Stop – your progress will be saved', 'rm-local-reviews-for-google' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function nav( $back, $next_html ) {
		echo '<div class="rmgr-wiz__nav">';
		echo $back ? '<a class="button" href="' . esc_url( self::url( $back ) ) . '">' . esc_html__( 'Back', 'rm-local-reviews-for-google' ) . '</a>' : '<span></span>';
		echo '<span class="rmgr-wiz__next">' . wp_kses( $next_html, RMGR_Render::allowed_html() ) . '</span>';
		echo '</div>';
	}

	/** Ikona z pliku SVG wtyczki (stałe pliki z paczki, wycięte z projektu graficznego). */
	private static function icon( $name ) {
		$file = RMGR_DIR . 'assets/img/ico-' . sanitize_key( $name ) . '.svg';
		return is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Ekran powitalny kreatora (hero + 4 kroki). */
	private static function step_start( array $s ) {
		$st   = self::state();
		$done = self::is_configured();
		if ( $st['step'] && ! $done ) {
			$label = __( 'Continue setup', 'rm-local-reviews-for-google' );
			$href  = self::url( $st['step'] );
		} elseif ( $done ) {
			$label = __( 'Edit configuration', 'rm-local-reviews-for-google' );
			$href  = self::url( 'google' );
		} else {
			$label = __( 'Start setup', 'rm-local-reviews-for-google' );
			$href  = self::url( 'google' );
		}
		$steps = array(
			array( 'link', __( 'Connect Google', 'rm-local-reviews-for-google' ), __( 'Sign in with the profile owner account', 'rm-local-reviews-for-google' ) ),
			array( 'store', __( 'Choose your business', 'rm-local-reviews-for-google' ), __( 'Pick your business profile from the list', 'rm-local-reviews-for-google' ) ),
			array( 'brush', __( 'Adjust the appearance', 'rm-local-reviews-for-google' ), __( 'Layout, theme and colours with live preview', 'rm-local-reviews-for-google' ) ),
			array( 'code', __( 'Add to your site', 'rm-local-reviews-for-google' ), __( 'Elementor, block or shortcode', 'rm-local-reviews-for-google' ) ),
		);
		?>
		<section class="rmgr-hero" aria-labelledby="rmgr-hero-title">
			<div class="rmgr-hero__text">
				<p class="rmgr-hero__eyebrow"><?php esc_html_e( 'Welcome to RM Local Reviews for Google', 'rm-local-reviews-for-google' ); ?></p>
				<h2 class="rmgr-hero__title" id="rmgr-hero-title">
					<span><?php esc_html_e( 'Show your reviews.', 'rm-local-reviews-for-google' ); ?></span>
					<span><?php esc_html_e( 'Build trust.', 'rm-local-reviews-for-google' ); ?></span>
					<span><?php esc_html_e( 'Win customers.', 'rm-local-reviews-for-google' ); ?></span>
				</h2>
				<p class="rmgr-hero__lead"><?php esc_html_e( 'Connect your Google Business Profile and match the reviews to your website. Setup takes just a few steps.', 'rm-local-reviews-for-google' ); ?></p>
				<div class="rmgr-hero__cta">
					<a class="button button-primary button-hero" href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $label ); ?> <span aria-hidden="true">→</span></a>
					<?php if ( $done ) : ?>
						<a class="button button-hero" href="<?php echo esc_url( RMGR_App::url( 'overview' ) ); ?>"><?php esc_html_e( 'Go to dashboard', 'rm-local-reviews-for-google' ); ?></a>
					<?php else : ?>
						<a class="button button-hero" href="<?php echo esc_url( RMGR_App::url( 'settings' ) ); ?>"><?php esc_html_e( 'Go to settings', 'rm-local-reviews-for-google' ); ?></a>
					<?php endif; ?>
				</div>
				<p class="rmgr-hero__note"><?php esc_html_e( 'No API key, Google Cloud project or payment card needed – in both Free and Pro.', 'rm-local-reviews-for-google' ); ?></p>
				<?php if ( $done ) : ?>
					<p class="rmgr-hero__note"><?php esc_html_e( 'The configuration is already saved. The wizard will only change what you confirm – it does not delete reviews or the appearance.', 'rm-local-reviews-for-google' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="rmgr-hero__art" aria-hidden="true">
				<span class="rmgr-hero__circle"></span>
				<span class="rmgr-hero__square"></span>
				<span class="rmgr-hero__spark rmgr-hero__spark--1"></span>
				<span class="rmgr-hero__spark rmgr-hero__spark--2"></span>
				<img class="rmgr-hero__bubble" src="<?php echo esc_url( RMGR_URL . 'assets/img/rmgr-hero-bubble.webp' ); ?>" width="304" height="317" alt="">
				<?php for ( $i = 1; $i <= 2; $i++ ) : ?>
					<span class="rmgr-hero__review rmgr-hero__review--<?php echo (int) $i; ?>"><b></b><span><em>★★★★★</em><i></i><i></i></span></span>
				<?php endfor; ?>
			</div>
		</section>
		<h2 class="rmgr-hero__stepstitle"><?php esc_html_e( 'From setup to your first reviews', 'rm-local-reviews-for-google' ); ?></h2>
		<ol class="rmgr-hero__steps">
			<?php foreach ( $steps as $i => $row ) : ?>
				<li>
					<span class="rmgr-hero__ico" aria-hidden="true"><?php echo wp_kses( self::icon( $row[0] ), RMGR_Render::allowed_html() ); ?></span>
					<span class="rmgr-hero__stepnum" aria-hidden="true"><?php echo esc_html( sprintf( '%02d', $i + 1 ) ); ?></span>
					<strong><?php echo esc_html( $row[1] ); ?></strong>
					<span class="rmgr-hero__stepdesc"><?php echo esc_html( $row[2] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	private static function step_google( array $s ) {
		?>
		<h2><?php esc_html_e( 'Connect your Google account', 'rm-local-reviews-for-google' ); ?></h2>
		<?php if ( RMGR_Connect::is_connected() ) : ?>
			<div class="rmgr-wiz__ok"><strong><?php esc_html_e( 'Google account connected.', 'rm-local-reviews-for-google' ); ?></strong>
				<?php if ( ! empty( $s['gbp_location_meta']['account'] ) ) : ?><br><span class="rmgr-muted"><?php echo esc_html( $s['gbp_location_meta']['account'] ); ?></span><?php endif; ?></div>
			<p class="rmgr-muted"><?php esc_html_e( 'Connecting a different account does not change the selected business – when you return, you will choose it again from the new account’s list.', 'rm-local-reviews-for-google' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( RMGR_Connect::start_url( 'wizard' ) ); ?>"><?php esc_html_e( 'Connect a different account', 'rm-local-reviews-for-google' ); ?></a></p>
			<?php self::nav( 'start', '<a class="button button-primary" href="' . esc_url( self::url( 'firma' ) ) . '">' . esc_html__( 'Choose your business', 'rm-local-reviews-for-google' ) . '</a>' ); ?>
		<?php else : ?>
			<ol class="rmgr-wiz__how">
				<li><?php esc_html_e( 'Click “Connect with Google” – Google\'s sign-in page will open.', 'rm-local-reviews-for-google' ); ?></li>
				<li><?php esc_html_e( 'Choose the account that manages the business profile and accept access to the Business Profile.', 'rm-local-reviews-for-google' ); ?></li>
				<li><?php esc_html_e( 'You will return here automatically and choose your business profile from the list.', 'rm-local-reviews-for-google' ); ?></li>
			</ol>
			<?php RMGR_Connect::box( 'wizard' ); ?>
			<?php self::nav( 'start', '<span id="rmgr-wiz-need" class="rmgr-muted rmgr-wiz__hint">' . esc_html__( 'First connect your Google account.', 'rm-local-reviews-for-google' ) . '</span> <button type="button" class="button button-primary" disabled aria-describedby="rmgr-wiz-need">' . esc_html__( 'Next', 'rm-local-reviews-for-google' ) . '</button>' ); ?>
		<?php endif; ?>
		<?php
	}

	private static function step_firma( array $s ) {
		$data = RMGR_Plugin::data();
		$have = ! empty( $s['gbp_location'] );
		?>
		<h2><?php esc_html_e( 'Choose your business profile', 'rm-local-reviews-for-google' ); ?></h2>
		<?php if ( $have && ! empty( $data['place'] ) ) : ?>
			<div class="rmgr-wiz__ok">
				<strong><?php echo esc_html( $data['place']['name'] ); ?></strong>
				<?php
				/* translators: 1: rating, 2: count label, 3: number of downloaded reviews */
				printf( esc_html__( 'rating %1$s ★ · %2$s · reviews fetched: %3$d', 'rm-local-reviews-for-google' ), esc_html( number_format_i18n( (float) $data['place']['rating'], 1 ) ), esc_html( RMGR_Plugin::count_label( (int) $data['place']['count'] ) ), count( $data['reviews'] ) );
				?>
			</div>
		<?php elseif ( $have ) : ?>
			<p class="rmgr-alert rmgr-alert--error"><?php esc_html_e( 'A business profile is selected, but reviews have not been fetched yet.', 'rm-local-reviews-for-google' ); ?> <?php echo esc_html( $data['last_error'] ); ?></p>
		<?php endif; ?>
		<?php RMGR_Connect::picker( 'wizard' ); ?>
		<?php self::nav( 'google', $have ? '<a class="button button-primary" href="' . esc_url( self::url( 'wyglad' ) ) . '">' . esc_html__( 'Next: appearance', 'rm-local-reviews-for-google' ) . '</a>' : '' ); ?>
		<?php
	}

	private static function step_wyglad( array $s ) {
		$layout = $s['wizard_layout'] ?? 'panel';
		$theme  = $s['wizard_theme'] ?? 'light';
		$opts   = RMGR_Integrations::layout_options();
		$real   = ! empty( RMGR_Plugin::data()['reviews'] );
		?>
		<h2><?php esc_html_e( 'Adjust the appearance', 'rm-local-reviews-for-google' ); ?></h2>
		<?php self::form_open( 'wyglad' ); ?>
			<fieldset class="rmgr-layouts">
				<legend><strong><?php esc_html_e( 'Layout', 'rm-local-reviews-for-google' ); ?></strong></legend>
				<?php foreach ( $opts as $k => $label ) : ?>
					<label class="rmgr-layout-card"><input type="radio" name="layout" value="<?php echo esc_attr( $k ); ?>" <?php checked( $layout, $k ); ?>><span class="rmgr-ico rmgr-ico--<?php echo esc_attr( $k ); ?>" aria-hidden="true"><i></i><i></i><i></i></span><span class="rmgr-layout-card__label"><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
			</fieldset>
			<div class="rmgr-wiz__opts">
				<fieldset>
					<legend><strong><?php esc_html_e( 'Theme', 'rm-local-reviews-for-google' ); ?></strong></legend>
					<?php foreach ( RMGR_Integrations::theme_options() as $tk => $tlabel ) : ?>
						<label><input type="radio" name="theme" value="<?php echo esc_attr( $tk ); ?>" <?php checked( $theme, $tk ); ?>> <?php echo esc_html( $tlabel ); ?></label><br>
					<?php endforeach; ?>
				</fieldset>
				<fieldset>
					<legend><strong><?php esc_html_e( 'Button colour', 'rm-local-reviews-for-google' ); ?></strong></legend>
					<label class="screen-reader-text" for="rmgr-wiz-accent"><?php esc_html_e( 'Button colour', 'rm-local-reviews-for-google' ); ?></label>
					<input type="color" name="accent" id="rmgr-wiz-accent" value="<?php echo esc_attr( $s['accent'] ); ?>">
					<p class="description"><?php esc_html_e( 'Ideally your brand’s main colour. Check that white text on the button is readable.', 'rm-local-reviews-for-google' ); ?></p>
				</fieldset>
			</div>
			<div class="rmgr-prevhead">
				<h3><?php esc_html_e( 'Preview', 'rm-local-reviews-for-google' ); ?><?php if ( ! $real ) : ?> <span class="rmgr-pill"><?php esc_html_e( 'no reviews fetched', 'rm-local-reviews-for-google' ); ?></span><?php endif; ?></h3>
				<div class="rmgr-seg" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'rm-local-reviews-for-google' ); ?>">
					<button type="button" class="button is-active" aria-pressed="true" data-prev-w=""><?php esc_html_e( 'Desktop', 'rm-local-reviews-for-google' ); ?></button>
					<button type="button" class="button" aria-pressed="false" data-prev-w="390"><?php esc_html_e( 'Phone', 'rm-local-reviews-for-google' ); ?></button>
				</div>
			</div>
			<div class="rmgr-browser">
			<div class="rmgr-browser__bar" aria-hidden="true"><i></i><i></i><i></i><span><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span></div>
			<div class="rmgr-wiz__preview" id="rmgr-wiz-preview">
				<?php foreach ( array_keys( $opts ) as $k ) : ?>
					<div data-layout="<?php echo esc_attr( $k ); ?>" <?php echo $k === $layout ? '' : 'hidden'; ?>>
						<?php echo wp_kses( RMGR_Render::shortcode( array( 'layout' => $k, 'theme' => $theme, 'limit' => in_array( $k, array( 'grid', 'carousel', 'masonry' ), true ) ? 3 : ( 'list' === $k ? 2 : 0 ) ) ), RMGR_Render::allowed_html() ); ?>
					</div>
				<?php endforeach; ?>
			</div>
			</div>
			<?php self::nav( 'firma', '<button type="submit" class="button button-primary">' . esc_html__( 'Save and continue', 'rm-local-reviews-for-google' ) . '</button>' ); ?>
		</form>
		<?php
	}

	private static function step_wstaw( array $s ) {
		$maile  = isset( $_GET['maile'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['maile'] ) ) ) : ''; // phpcs:ignore
		$emails = '' !== $maile ? $maile : ( $s['notify_emails'] ? $s['notify_emails'] : get_option( 'admin_email' ) );
		$st     = self::state();
		$page   = (int) $st['page_id'];
		$exists = $page && get_post( $page ) && 'trash' !== get_post_status( $page );
		$elem   = defined( 'ELEMENTOR_VERSION' );
		$blocks = function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( 'page' );
		$first  = $elem ? 'el' : ( $blocks ? 'bl' : 'sc' );
		$tabs   = array(
			'el' => 'Elementor',
			'bl' => __( 'Block editor', 'rm-local-reviews-for-google' ),
			'sc' => 'Shortcode',
		);
		?>
		<h2><?php esc_html_e( 'Add reviews to your site', 'rm-local-reviews-for-google' ); ?></h2>
		<div class="rmgr-tabs" data-rmgr-tabs>
			<div role="tablist" class="rmgr-tabs__list">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<button type="button" role="tab" id="rmgr-wt-<?php echo esc_attr( $k ); ?>" aria-controls="rmgr-way-<?php echo esc_attr( $k ); ?>" aria-selected="<?php echo $k === $first ? 'true' : 'false'; ?>" tabindex="<?php echo $k === $first ? '0' : '-1'; ?>"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>
			<div role="tabpanel" id="rmgr-way-el" aria-labelledby="rmgr-wt-el" <?php echo 'el' === $first ? '' : 'hidden'; ?>>
				<?php if ( $elem ) : ?>
					<p><?php esc_html_e( 'In the Elementor editor, search for the “Google Reviews” widget (REDMUSTANG® category) and drag it onto the page. The options are in the left panel.', 'rm-local-reviews-for-google' ); ?></p>
				<?php else : ?>
					<p class="rmgr-muted"><?php esc_html_e( 'Elementor is not active on this site. Use the block editor or a shortcode.', 'rm-local-reviews-for-google' ); ?></p>
				<?php endif; ?>
			</div>
			<div role="tabpanel" id="rmgr-way-bl" aria-labelledby="rmgr-wt-bl" <?php echo 'bl' === $first ? '' : 'hidden'; ?>>
				<?php if ( $blocks ) : ?>
					<p><?php esc_html_e( 'Click “+”, type “Google Reviews” and add the block. Options are in the panel on the right.', 'rm-local-reviews-for-google' ); ?></p>
				<?php else : ?>
					<p class="rmgr-muted"><?php esc_html_e( 'The block editor is disabled for pages. Use a shortcode.', 'rm-local-reviews-for-google' ); ?></p>
				<?php endif; ?>
			</div>
			<div role="tabpanel" id="rmgr-way-sc" aria-labelledby="rmgr-wt-sc" <?php echo 'sc' === $first ? '' : 'hidden'; ?>>
				<p><?php esc_html_e( 'Paste the code anywhere on a page (works with any theme):', 'rm-local-reviews-for-google' ); ?></p>
				<p class="rmgr-copy"><label class="screen-reader-text" for="rmgr-wiz-sc">Shortcode</label><input type="text" readonly class="regular-text code" id="rmgr-wiz-sc" value="<?php echo esc_attr( self::shortcode() ); ?>"> <button type="button" class="button" data-copy="#rmgr-wiz-sc"><?php esc_html_e( 'Copy', 'rm-local-reviews-for-google' ); ?></button></p>
			</div>
		</div>
		<?php self::form_open( 'wstaw' ); ?>
			<?php if ( $exists ) : ?>
				<p class="rmgr-wiz__ok"><?php esc_html_e( 'A draft “Customer reviews” page already exists.', 'rm-local-reviews-for-google' ); ?> <a href="<?php echo esc_url( get_edit_post_link( $page, 'raw' ) ); ?>"><?php esc_html_e( 'Open draft', 'rm-local-reviews-for-google' ); ?></a></p>
			<?php else : ?>
				<p><label><input type="checkbox" name="create_page" value="1"> <?php esc_html_e( 'Create a draft “Customer reviews” page with reviews (the draft is not public – you will publish it yourself)', 'rm-local-reviews-for-google' ); ?></label></p>
			<?php endif; ?>
			<p>
				<label for="rmgr-wiz-mail"><strong><?php esc_html_e( 'New review notifications', 'rm-local-reviews-for-google' ); ?></strong></label><br>
				<input type="text" id="rmgr-wiz-mail" name="notify_emails" class="regular-text" value="<?php echo esc_attr( $emails ); ?>" aria-describedby="rmgr-wiz-mail-d">
				<span id="rmgr-wiz-mail-d" class="description"><?php esc_html_e( 'One address or several separated by commas. Empty = no notifications. They go to the administrator, not to customers.', 'rm-local-reviews-for-google' ); ?></span>
			</p>
			<?php self::nav( 'wyglad', '<button type="submit" class="button button-primary">' . esc_html__( 'Finish setup', 'rm-local-reviews-for-google' ) . '</button>' ); ?>
		</form>
		<?php
	}

	private static function step_gotowe( array $s ) {
		$st = self::state();
		$r  = $st['results'] ? $st['results'] : self::results();
		$page   = $r['page'] ?? array( 'skip', '' );
		$draft  = in_array( $page[0], array( 'ok', 'exists' ), true ) ? (int) $page[1] : 0;
		$all_ok = 'ok' === ( $r['connect'][0] ?? '' ) && 'ok' === ( $r['firm'][0] ?? '' ) && 'ok' === ( $r['fetch'][0] ?? '' );
		$rows   = array(
			array( $r['connect'][0] ?? 'fail', __( 'Google connection', 'rm-local-reviews-for-google' ), '' ),
			array( $r['firm'][0] ?? 'fail', __( 'Active business', 'rm-local-reviews-for-google' ), (string) ( $r['firm'][1] ?? '' ) ),
			array( $r['fetch'][0] ?? 'fail', __( 'Review fetch', 'rm-local-reviews-for-google' ), 'ok' === ( $r['fetch'][0] ?? '' ) ? sprintf( /* translators: %d: number */ __( 'fetched: %d', 'rm-local-reviews-for-google' ), (int) $r['fetch'][1] ) : (string) ( $r['fetch'][1] ?? '' ) ),
			array( $r['look'][0] ?? 'ok', __( 'Appearance saved', 'rm-local-reviews-for-google' ), (string) ( $r['look'][1] ?? '' ) ),
		);
		if ( 'skip' !== $page[0] ) {
			$rows[] = array( 'fail' === $page[0] ? 'fail' : 'ok', __( '“Customer reviews” draft page', 'rm-local-reviews-for-google' ), 'exists' === $page[0] ? __( 'already existed – no duplicate created', 'rm-local-reviews-for-google' ) : ( 'fail' === $page[0] ? (string) $page[1] : '' ) );
		}
		?>
		<h2><?php echo $all_ok ? esc_html__( 'Configuration saved', 'rm-local-reviews-for-google' ) : esc_html__( 'Configuration partially saved', 'rm-local-reviews-for-google' ); ?></h2>
		<ul class="rmgr-results-list">
			<?php foreach ( $rows as $row ) : ?>
				<li class="is-<?php echo esc_attr( $row[0] ); ?>"><span aria-hidden="true"><?php echo 'ok' === $row[0] ? '✓' : '!'; ?></span><span><strong><?php echo esc_html( $row[1] ); ?></strong><?php echo '' !== $row[2] ? ' – ' . esc_html( $row[2] ) : ''; ?> <span class="screen-reader-text"><?php echo 'ok' === $row[0] ? esc_html__( 'succeeded', 'rm-local-reviews-for-google' ) : esc_html__( 'failed', 'rm-local-reviews-for-google' ); ?></span></span></li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $draft ) : ?>
			<p><?php esc_html_e( 'The draft page is not public. Publish it when it is ready.', 'rm-local-reviews-for-google' ); ?></p>
			<?php self::nav( '', '<a class="button" href="' . esc_url( RMGR_App::url( 'overview' ) ) . '">' . esc_html__( 'Go to dashboard', 'rm-local-reviews-for-google' ) . '</a> <a class="button button-primary" href="' . esc_url( get_edit_post_link( $draft, 'raw' ) ) . '">' . esc_html__( 'Open draft page', 'rm-local-reviews-for-google' ) . '</a>' ); ?>
		<?php else : ?>
			<?php if ( 'fail' === $page[0] ) : ?>
				<?php self::form_open( 'retry_page' ); ?><p><button type="submit" class="button"><?php esc_html_e( 'Retry creating the draft', 'rm-local-reviews-for-google' ); ?></button></p></form>
			<?php endif; ?>
			<p><?php esc_html_e( 'The widget will appear on your site once you add it in Elementor, the block editor or with a shortcode.', 'rm-local-reviews-for-google' ); ?></p>
			<?php self::nav( '', '<a class="button" href="' . esc_url( RMGR_App::url( 'appearance', array(), 'rmgr-osadzanie' ) ) . '">' . esc_html__( 'Show embedding instructions', 'rm-local-reviews-for-google' ) . '</a> <a class="button button-primary" href="' . esc_url( RMGR_App::url( 'overview' ) ) . '">' . esc_html__( 'Go to dashboard', 'rm-local-reviews-for-google' ) . '</a>' ); ?>
		<?php endif; ?>
		<ul class="rmgr-links rmgr-links--row">
			<li><a href="<?php echo esc_url( RMGR_App::url( 'collect' ) ); ?>"><?php esc_html_e( 'Collect more reviews: link, QR code, printable card', 'rm-local-reviews-for-google' ); ?></a></li>
			<li><a href="<?php echo esc_url( RMGR_App::url( 'appearance' ) ); ?>"><?php esc_html_e( 'Appearance settings', 'rm-local-reviews-for-google' ); ?></a></li>
			<li><a href="<?php echo esc_url( RMGR_Help::url() ); ?>"><?php esc_html_e( 'Help', 'rm-local-reviews-for-google' ); ?></a></li>
		</ul>
		<?php
	}
}
