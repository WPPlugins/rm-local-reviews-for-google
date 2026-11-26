<?php
defined( 'ABSPATH' ) || exit;

/**
 * Powłoka panelu: jedno menu „Opinie Google” z zakładkami
 * Przegląd · Opinie · Wygląd · Zbieranie opinii · Ustawienia (+ Kreator i Pomoc).
 * Wspólny nagłówek, komunikaty, okna potwierdzeń i pasek niezapisanych zmian (specyfikacja rozdz. 2 i 4).
 */
class RMGR_App {

	const MENU = 'rmgr';
	const PARENT = 'rmgr-start'; // Kliknięcie „Opinie Google” otwiera ekran startowy.

	/** Zakładki widoczne w nawigacji: klucz => [slug strony, etykieta]. */
	public static function tabs() {
		return array(
			'overview'   => array( 'rmgr', __( 'Overview', 'rm-local-reviews-for-google' ) ),
			'reviews'    => array( 'rmgr-opinie', __( 'Reviews', 'rm-local-reviews-for-google' ) ),
			'appearance' => array( 'rmgr-wyglad', __( 'Appearance', 'rm-local-reviews-for-google' ) ),
			'collect'    => array( 'rmgr-zbieranie', __( 'Collect reviews', 'rm-local-reviews-for-google' ) ),
			'settings'   => array( 'rmgr-ustawienia', __( 'Settings', 'rm-local-reviews-for-google' ) ),
		);
	}

	/** Strony poza nawigacją. */
	public static function hidden() {
		return array(
			'start'  => array( 'rmgr-start', __( 'Start', 'rm-local-reviews-for-google' ) ),
			'wizard' => array( 'rmgr-kreator', __( 'Setup wizard', 'rm-local-reviews-for-google' ) ),
			'help'   => array( 'rmgr-pomoc', __( 'Help', 'rm-local-reviews-for-google' ) ),
		);
	}

	/** Dawne adresy (0.5.x) → nowe zakładki. */
	private static function legacy() {
		return array(
			'rm-google-reviews'         => 'settings',
			'rm-google-reviews-collect' => 'collect',
			'rm-google-reviews-start'   => 'wizard',
			'rm-google-reviews-help'    => 'help',
		);
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'redirect_legacy' ), 0 ); // Przed sprawdzeniem dostępu do strony.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RMGR_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
	}

	/* ---------- adresy ---------- */

	public static function slug( $tab ) {
		$all = self::tabs() + self::hidden();
		return isset( $all[ $tab ] ) ? $all[ $tab ][0] : self::MENU;
	}

	public static function url( $tab = 'overview', array $args = array(), $anchor = '' ) {
		$url = add_query_arg( array_merge( array( 'page' => self::slug( $tab ) ), $args ), admin_url( 'admin.php' ) );
		return $url . ( $anchor ? '#' . $anchor : '' );
	}

	/** Bieżąca zakładka wtyczki albo '' poza wtyczką. */
	public static function current() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		foreach ( self::tabs() + self::hidden() as $key => $t ) {
			if ( $t[0] === $page ) {
				return $key;
			}
		}
		return '';
	}

	public static function redirect_legacy() {
		global $pagenow;
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		$map  = self::legacy();
		if ( ! isset( $map[ $page ] ) || ! in_array( $pagenow, array( 'options-general.php', 'admin.php', 'options.php' ), true ) ) {
			return;
		}
		$args = array();
		foreach ( array( 'rmgr_msg', 'krok', 'blad', 'rmgr_connect', 'rmgr_code', 'rmgr_state' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore
				$args[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); // phpcs:ignore
			}
		}
		wp_safe_redirect( self::url( $map[ $page ], $args ) );
		exit;
	}

	/* ---------- menu ---------- */

	public static function menu() {
		$cb = array( __CLASS__, 'render' );
		add_menu_page( __( 'Google Reviews', 'rm-local-reviews-for-google' ), __( 'Google Reviews', 'rm-local-reviews-for-google' ), 'manage_options', self::PARENT, $cb, 'dashicons-star-filled', 58 );
		$st = self::hidden()['start'];
		add_submenu_page( self::PARENT, $st[1] . ' – ' . __( 'Google Reviews', 'rm-local-reviews-for-google' ), $st[1], 'manage_options', self::PARENT, $cb );
		foreach ( self::tabs() as $t ) {
			add_submenu_page( self::PARENT, $t[1] . ' – ' . __( 'Google Reviews', 'rm-local-reviews-for-google' ), $t[1], 'manage_options', $t[0], $cb );
		}
		foreach ( array( 'wizard' => self::hidden()['wizard'], 'help' => self::hidden()['help'] ) as $t ) {
			add_submenu_page( 'options.php', $t[1] . ' – ' . __( 'Google Reviews', 'rm-local-reviews-for-google' ), $t[1], 'manage_options', $t[0], $cb );
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Dashboard', 'rm-local-reviews-for-google' ) . '</a>', '<a href="' . esc_url( self::url( 'start' ) ) . '">' . esc_html__( 'Start', 'rm-local-reviews-for-google' ) . '</a>' );
		return $links;
	}

	/** Kreator i Pomoc podświetlają menu „Opinie Google”. */
	public static function parent_file( $file ) {
		return in_array( self::current(), array( 'wizard', 'help', 'start' ), true ) ? self::PARENT : $file;
	}

	public static function submenu_file( $file ) {
		return in_array( self::current(), array( 'wizard', 'start' ), true ) ? self::slug( 'start' ) : ( 'help' === self::current() ? self::MENU : $file );
	}

	public static function body_class( $classes ) {
		return self::current() ? $classes . ' rmgr-app-page' : $classes;
	}

	/* ---------- zasoby ---------- */

	public static function assets() {
		$tab = self::current();
		if ( ! $tab ) {
			return;
		}
		RMGR_Render::register_assets();
		wp_enqueue_style( 'rmgr-front' );
		wp_enqueue_script( 'rmgr-front' );
		wp_enqueue_style( 'rmgr-admin', RMGR_URL . 'assets/rmgr-admin.css', array(), RMGR_VERSION );
		wp_enqueue_style( 'rmgr-app', RMGR_URL . 'assets/rmgr-app.css', array( 'rmgr-admin' ), RMGR_VERSION );
		// Oprawa graficzna wtyczki (styl materiałów RM Local Reviews for Google) – tylko na ekranach wtyczki.
		wp_enqueue_style( 'rmgr-skin', RMGR_URL . 'assets/rmgr-skin.css', array( 'rmgr-app' ), RMGR_VERSION );
		wp_enqueue_script( 'rmgr-admin', RMGR_URL . 'assets/rmgr-admin.js', array(), RMGR_VERSION, true );
		wp_localize_script( 'rmgr-admin', 'RMGR', RMGR_Admin::js_data() );
		wp_enqueue_script( 'rmgr-app', RMGR_URL . 'assets/rmgr-app.js', array(), RMGR_VERSION, true );
		wp_localize_script(
			'rmgr-app',
			'RMGR_APP',
			array(
				'i18n' => array(
					'unsaved'  => __( 'You have unsaved changes.', 'rm-local-reviews-for-google' ),
					'save'     => __( 'Save', 'rm-local-reviews-for-google' ),
					'discard'  => __( 'Discard changes', 'rm-local-reviews-for-google' ),
					'leaveT'   => __( 'Unsaved changes', 'rm-local-reviews-for-google' ),
					'leaveQ'   => __( 'Changes in this form have not been saved. What would you like to do?', 'rm-local-reviews-for-google' ),
					'saveExit' => __( 'Save and leave', 'rm-local-reviews-for-google' ),
					'stay'     => __( 'Stay', 'rm-local-reviews-for-google' ),
					'cancel'   => __( 'Cancel', 'rm-local-reviews-for-google' ),
					'close'    => __( 'Close', 'rm-local-reviews-for-google' ),
					'more'     => __( 'More', 'rm-local-reviews-for-google' ),
					'working'  => __( 'Working…', 'rm-local-reviews-for-google' ),
				),
			)
		);
		if ( in_array( $tab, array( 'reviews', 'settings' ), true ) ) {
			wp_enqueue_media();
		}
		if ( 'collect' === $tab ) {
			RMGR_Collect::enqueue();
		}
		if ( 'appearance' === $tab ) {
			wp_enqueue_script( 'rmgr-look', RMGR_URL . 'assets/rmgr-look.js', array( 'rmgr-front', 'rmgr-app' ), RMGR_VERSION, true );
			wp_localize_script(
				'rmgr-look',
				'RMGR_LOOK',
				array(
					'ajax' => admin_url( 'admin-ajax.php' ),
					'i18n' => array(
						// translators: %s: contrast ratio value.
						'low'   => __( 'Warning: white text on this button colour is hard to read (contrast %s:1, at least 4.5:1 recommended).', 'rm-local-reviews-for-google' ),
						// translators: %s: contrast ratio value.
						'ok'    => __( 'Button text contrast: %s:1 – easy to read.', 'rm-local-reviews-for-google' ),
						'error' => __( 'Could not refresh the preview. Save your changes and refresh the page.', 'rm-local-reviews-for-google' ),
					),
				)
			);
		}
		if ( 'wizard' === $tab ) {
			wp_enqueue_script( 'rmgr-wizard', RMGR_URL . 'assets/rmgr-wizard.js', array(), RMGR_VERSION, true );
		}
	}

	/* ---------- komunikaty ---------- */

	public static function messages() {
		$data = RMGR_Plugin::data();
		$list = RMGR_Connect::messages() + RMGR_Admin::messages() + RMGR_Collect::messages() + RMGR_Reviews::messages();
		$list['error'] = array( 'error', $data['last_error'] ? $data['last_error'] : __( 'Could not fetch reviews.', 'rm-local-reviews-for-google' ) );
		return apply_filters( 'rmgr_admin_messages', $list );
	}

	private static function notices() {
		$msg  = isset( $_GET['rmgr_msg'] ) ? sanitize_key( wp_unslash( $_GET['rmgr_msg'] ) ) : ''; // phpcs:ignore
		$list = self::messages();
		if ( isset( $list[ $msg ] ) ) {
			$type = $list[ $msg ][0];
			printf(
				'<div class="rmgr-notice rmgr-notice--%1$s" role="%2$s"><span class="rmgr-notice__icon" aria-hidden="true">%3$s</span><p>%4$s</p><button type="button" class="rmgr-notice__x" aria-label="%5$s">×</button></div>',
				esc_attr( $type ),
				'error' === $type ? 'alert' : 'status',
				'error' === $type ? '!' : ( 'success' === $type ? '✓' : 'i' ),
				esc_html( $list[ $msg ][1] ),
				esc_attr__( 'Dismiss notice', 'rm-local-reviews-for-google' )
			);
		}
	}

	/* ---------- widok ---------- */

	/** Plan widoczny w nagłówku (tylko jeden rzeczywisty stan). */
	private static function plan_badge() {
		$tier = RMGR_Plugin::data()['tier'];
		if ( 'pro' === $tier ) {
			return array( 'pro', 'Pro' );
		}
		return array( 'free', 'Free' );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		$tab   = self::current();
		$tab   = $tab ? $tab : 'overview';
		$tabs  = self::tabs();
		$all   = $tabs + self::hidden();
		$badge = self::plan_badge();
		?>
		<div class="wrap rmgr-admin rmgr-app rmgr-app--<?php echo esc_attr( $tab ); ?>">
			<header class="rmgr-app__head">
				<span class="rmgr-deco" aria-hidden="true"><i></i><b></b></span>
				<div class="rmgr-app__title">
					<span class="rmgr-brand">RM Local Reviews for Google</span>
					<h1<?php echo 'start' === $tab ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( 'start' === $tab ? __( 'Google Reviews – start', 'rm-local-reviews-for-google' ) : $all[ $tab ][1] ); ?></h1>
					<span class="rmgr-app__meta"><?php echo esc_html( sprintf( /* translators: %s: version */ __( 'Version %s', 'rm-local-reviews-for-google' ), RMGR_VERSION ) ); ?> · <span class="rmgr-planbadge rmgr-planbadge--<?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span></span>
				</div>
				<div class="rmgr-app__actions">
					<?php if ( in_array( $tab, array( 'overview', 'reviews', 'settings' ), true ) ) : ?>
						<?php self::refresh_button(); ?>
					<?php endif; ?>
					<a class="rmgr-btn-ghost" href="<?php echo esc_url( RMGR_Help::url( RMGR_Help::topic_for( $tab ) ) ); ?>"><span aria-hidden="true">?</span> <?php esc_html_e( 'Help', 'rm-local-reviews-for-google' ); ?></a>
				</div>
			</header>
			<?php if ( 'wizard' !== $tab ) : ?>
				<nav class="rmgr-app__nav" aria-label="<?php esc_attr_e( 'Plugin navigation', 'rm-local-reviews-for-google' ); ?>">
					<?php foreach ( $tabs as $key => $t ) : ?>
						<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="rmgr-app__tab rmgr-app__tab--<?php echo esc_attr( $key ); ?><?php echo $key === $tab ? ' is-active' : ''; ?>" <?php echo $key === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $t[1] ); ?></a>
					<?php endforeach; ?>
					<details class="rmgr-app__more">
						<summary><?php esc_html_e( 'More', 'rm-local-reviews-for-google' ); ?></summary>
						<div>
							<a href="<?php echo esc_url( self::url( 'collect' ) ); ?>"><?php echo esc_html( $tabs['collect'][1] ); ?></a>
							<a href="<?php echo esc_url( self::url( 'settings' ) ); ?>"><?php echo esc_html( $tabs['settings'][1] ); ?></a>
							<a href="<?php echo esc_url( self::url( 'help' ) ); ?>"><?php esc_html_e( 'Help', 'rm-local-reviews-for-google' ); ?></a>
							<a href="<?php echo esc_url( self::url( 'start' ) ); ?>"><?php esc_html_e( 'Start', 'rm-local-reviews-for-google' ); ?></a>
							<a href="<?php echo esc_url( self::url( 'wizard' ) ); ?>"><?php esc_html_e( 'Setup wizard', 'rm-local-reviews-for-google' ); ?></a>
						</div>
					</details>
				</nav>
			<?php endif; ?>
			<div class="rmgr-app__notices"><?php self::notices(); ?></div>
			<main class="rmgr-app__body">
				<?php
				switch ( $tab ) {
					case 'reviews':
						RMGR_Reviews::render();
						break;
					case 'appearance':
						RMGR_Admin::render_appearance();
						break;
					case 'collect':
						RMGR_Collect::render_tab();
						break;
					case 'settings':
						RMGR_Admin::render_settings();
						break;
					case 'start':
						RMGR_Wizard::start_page();
						break;
					case 'wizard':
						RMGR_Wizard::page();
						break;
					case 'help':
						RMGR_Help::page();
						break;
					default:
						RMGR_Admin::render_overview();
				}
				?>
			</main>
		</div>
		<?php
	}

	/** Przycisk „Pobierz teraz” jako osobna operacja natychmiastowa (rozdz. 4). */
	public static function refresh_button() {
		$busy = RMGR_Plugin::is_syncing();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rmgr-app__refresh" data-rmgr-busy-form>
			<input type="hidden" name="action" value="rmgr_refresh">
			<input type="hidden" name="back" value="<?php echo esc_attr( self::current() ); ?>">
			<?php wp_nonce_field( 'rmgr_refresh' ); ?>
			<button type="submit" class="button" <?php disabled( $busy || ! RMGR_Connect::is_connected() ); ?> data-busy-label="<?php esc_attr_e( 'Fetching…', 'rm-local-reviews-for-google' ); ?>">
				<?php echo $busy ? esc_html__( 'Fetching…', 'rm-local-reviews-for-google' ) : esc_html__( 'Fetch reviews now', 'rm-local-reviews-for-google' ); ?>
			</button>
		</form>
		<?php
	}

	/** Karta z nagłówkiem – wspólny element ekranów. */
	public static function card_open( $title = '', $id = '', $extra_class = '' ) {
		echo '<section class="rmgr-card ' . esc_attr( $extra_class ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		if ( $title ) {
			echo '<h2 class="rmgr-card__title">' . esc_html( $title ) . '</h2>';
		}
	}

	public static function card_close() {
		echo '</section>';
	}
}
