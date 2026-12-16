<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ekrany panelu (Przegląd, Opinie, Wygląd, Ustawienia) i ich operacje. Powłoka: RMGR_App.
 */
class RMGR_Admin {

	const SLUG = 'rm-google-reviews';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'wp_redirect', array( __CLASS__, 'saved_redirect' ) );
		add_action( 'admin_post_rmgr_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_post_rmgr_test_mail', array( __CLASS__, 'handle_test_mail' ) );
		add_action( 'update_option_' . RMGR_OPT_SETTINGS, array( __CLASS__, 'after_save' ), 10, 2 );
	}

	/** Po zapisie formularza ustawień wróć na tę samą zakładkę z komunikatem „Zmiany zapisane”. */
	public static function saved_redirect( $location ) {
		if ( isset( $_POST['option_page'] ) && 'rmgr' === $_POST['option_page'] && false !== strpos( $location, 'page=rmgr' ) ) { // phpcs:ignore
			$location = remove_query_arg( 'settings-updated', $location );
			$location = add_query_arg( 'rmgr_msg', 'saved', $location );
		}
		return $location;
	}

	public static function register() {
		register_setting(
			'rmgr',
			RMGR_OPT_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $input ) {
		$old = RMGR_Plugin::settings();
		$in  = is_array( $input ) ? $input : array();
		$out = $old;

		// Każdy formularz zapisuje tylko swoją grupę pól – brak pola w innym formularzu nie zeruje ustawień.
		$groups = isset( $in['_group'] ) ? array_map( 'sanitize_key', explode( ',', (string) $in['_group'] ) ) : array( 'fetch', 'display', 'notify' ); // „look” tylko jawnie (formularz Wyglądu).

		if ( in_array( 'fetch', $groups, true ) ) {
			$sources              = array_keys( RMGR_Plugin::sources() );
			$out['source']        = ( isset( $in['source'] ) && in_array( $in['source'], $sources, true ) ) ? $in['source'] : 'gbp';
			$out['original_text'] = empty( $in['original_text'] ) ? 0 : 1;
		}
		if ( in_array( 'display', $groups, true ) ) {
			$out['min_rating']   = isset( $in['min_rating'] ) ? max( 1, min( 5, (int) $in['min_rating'] ) ) : 4;
			$out['text_only']    = empty( $in['text_only'] ) ? 0 : 1;
			$out['show_photos']  = empty( $in['show_photos'] ) ? 0 : 1;
			$out['display_name'] = isset( $in['display_name'] ) ? sanitize_text_field( wp_unslash( $in['display_name'] ) ) : '';
			$out['local_photos'] = empty( $in['local_photos'] ) ? 0 : 1;
			$out['show_replies'] = empty( $in['show_replies'] ) ? 0 : 1;
			$out['show_manual']  = empty( $in['show_manual'] ) ? 0 : 1;
			$out['show_unrated'] = empty( $in['show_unrated'] ) ? 0 : 1;
			$out['accent']       = ( isset( $in['accent'] ) && sanitize_hex_color( $in['accent'] ) ) ? sanitize_hex_color( $in['accent'] ) : '#e10600';
			$out['star']         = ( isset( $in['star'] ) && sanitize_hex_color( $in['star'] ) ) ? sanitize_hex_color( $in['star'] ) : '#e8a317';
		}
		if ( in_array( 'look', $groups, true ) ) {
			$out['wizard_layout']  = ( isset( $in['wizard_layout'] ) && array_key_exists( $in['wizard_layout'], RMGR_Integrations::layout_options() ) ) ? $in['wizard_layout'] : 'panel';
			$out['wizard_theme']   = ( isset( $in['wizard_theme'] ) && array_key_exists( $in['wizard_theme'], RMGR_Integrations::theme_options() ) ) ? $in['wizard_theme'] : 'light';
			$out['default_limit']  = isset( $in['default_limit'] ) ? max( 0, min( RMGR_Render::MAX_LIMIT, (int) $in['default_limit'] ) ) : 0;
			$out['default_title']  = isset( $in['default_title'] ) ? sanitize_text_field( wp_unslash( $in['default_title'] ) ) : '';
			$out['float_position'] = ( isset( $in['float_position'] ) && 'right' === $in['float_position'] ) ? 'right' : 'left';
			$out['autoplay']       = empty( $in['autoplay'] ) ? 0 : 1;
		}
		if ( in_array( 'notify', $groups, true ) ) {
			$out['notify_emails'] = isset( $in['notify_emails'] ) ? implode( ', ', RMGR_Notify::recipients( wp_unslash( $in['notify_emails'] ) ) ) : '';
		}
		unset( $out['_group'] );

		/** Rozszerzenia (np. RM Local Reviews for Google Pro) zapisują tu własne pola. */
		return apply_filters( 'rmgr_sanitize_settings', $out, $in, $old );
	}

	/** Po zapisie: przestaw harmonogram i od razu pobierz opinie, jeśli zmieniło się źródło lub firma. */
	public static function after_save( $old, $new ) {
		$old = is_array( $old ) ? $old : array();
		if ( ! empty( $old['local_photos'] ) && empty( $new['local_photos'] ) ) {
			RMGR_Photos::cleanup( true );
		}
		$keys = array( 'source', 'gbp_location', 'original_text', 'local_photos' );
		foreach ( $keys as $k ) {
			if ( ( $old[ $k ] ?? null ) !== ( $new[ $k ] ?? null ) ) {
				RMGR_Plugin::refresh();
				break;
			}
		}
	}

	public static function handle_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_refresh' );
		$res  = RMGR_Plugin::refresh();
		$back = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : 'overview';
		$back = array_key_exists( $back, RMGR_App::tabs() ) ? $back : 'overview';
		$msg  = is_wp_error( $res ) ? ( 'rmgr_busy' === $res->get_error_code() ? 'busy' : 'error' ) : 'refreshed';
		wp_safe_redirect( RMGR_App::url( $back, array( 'rmgr_msg' => $msg ) ) );
		exit;
	}

	public static function back( $anchor = '', $msg = '' ) {
		$tab = in_array( $anchor, array( 'rmgr-reczne', 'rmgr-lista' ), true ) ? 'reviews' : 'settings';
		$url = RMGR_App::url( $tab, $msg ? array( 'rmgr_msg' => $msg ) : array() );
		wp_safe_redirect( $url . ( $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	public static function handle_test_mail() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_test_mail' );
		$to = RMGR_Notify::recipients( RMGR_Plugin::settings()['notify_emails'] );
		$ok = $to && wp_mail(
			$to,
			__( 'RM Local Reviews for Google – notification test', 'rm-local-reviews-for-google' ),
			__( 'This is a test message. Notifications about new Google reviews will be sent to this address.', 'rm-local-reviews-for-google' ) . "\n\n" . home_url( '/' )
		);
		self::back( 'rmgr-powiadomienia', $ok ? 'mail_ok' : 'mail_fail' );
	}

	/** Dane dla skryptów panelu (ustawienia i kreator). */
	public static function js_data() {
		return array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'rmgr_search' ),
			'i18n'  => array(
				'use'     => __( 'Select', 'rm-local-reviews-for-google' ),
				'photo'   => __( 'Reviewer photo', 'rm-local-reviews-for-google' ),
				'error'   => __( 'Connection error.', 'rm-local-reviews-for-google' ),
				'loading' => __( 'Loading business profiles…', 'rm-local-reviews-for-google' ),
				'noloc'   => __( 'There are no Business Profiles on this Google account. Sign in with the account that manages your business profile.', 'rm-local-reviews-for-google' ),
				'saving'  => __( 'Saving and fetching reviews…', 'rm-local-reviews-for-google' ),
				'copied'  => __( 'Copied', 'rm-local-reviews-for-google' ),
				'noresults' => __( 'No business profile matches your search.', 'rm-local-reviews-for-google' ),
				'selected'  => __( 'Selected:', 'rm-local-reviews-for-google' ),
				'current'   => __( 'current', 'rm-local-reviews-for-google' ),
				'changeT'   => __( 'Change business profile?', 'rm-local-reviews-for-google' ),
				// translators: %1$s: current business name, %2$s: newly selected business name.
				'changeQ'   => __( 'From “%1$s” to “%2$s”. Widgets on your site will show the new business’s reviews, the “Write a review” link and new QR codes will lead to the new business profile, and post-purchase requests will contain the new link. Previously printed QR codes still lead to the old business.', 'rm-local-reviews-for-google' ),
				'changeOk'  => __( 'Change business profile', 'rm-local-reviews-for-google' ),
				'cancel'    => __( 'Cancel', 'rm-local-reviews-for-google' ),
			),
		);
	}

	/** Krótka informacja o wersji Pro (gdy dodatek nie jest zainstalowany). */
	private static function pro_teaser() {
		?>
		<div class="rmgr-pro" id="rmgr-pro">
			<h2><?php esc_html_e( 'Pro version', 'rm-local-reviews-for-google' ); ?></h2>
			<p><?php esc_html_e( 'The free version shows the 10 newest reviews. The RM Local Reviews for Google Pro add-on fetches all reviews from your profile, shows owner replies, lets you reply to reviews from the WordPress dashboard and calculates full statistics.', 'rm-local-reviews-for-google' ); ?>
			<a href="<?php echo esc_url( RMGR_Help::url( 'pro' ) ); ?>"><?php esc_html_e( 'More in Help', 'rm-local-reviews-for-google' ); ?></a></p>
			<p><a class="button button-primary" href="https://plugins.redmustang.pl/rm-google-reviews/" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'rm-local-reviews-for-google' ); ?> →</a></p>
		</div>
		<?php
	}

	/** Statystyki z pobranych opinii (pełne w wersji Pro). */
	/** Okresy statystyk (A01): klucz => [etykieta, liczba dni lub 0 = całość]. */
	private static function periods() {
		return array(
			'30'  => array( __( '30 days', 'rm-local-reviews-for-google' ), 30 ),
			'90'  => array( __( '90 days', 'rm-local-reviews-for-google' ), 90 ),
			'365' => array( __( '12 months', 'rm-local-reviews-for-google' ), 365 ),
			'all' => array( __( 'All time', 'rm-local-reviews-for-google' ), 0 ),
		);
	}

	private static function stats_section() {
		$data    = RMGR_Plugin::data();
		$all     = array_values( array_filter( $data['reviews'], static function ( $r ) { return empty( $r['manual'] ); } ) );
		if ( count( $all ) < 1 ) {
			return;
		}
		$periods = self::periods();
		$key     = isset( $_GET['rmgr_period'] ) ? sanitize_key( wp_unslash( $_GET['rmgr_period'] ) ) : '365'; // phpcs:ignore -- tylko odczyt.
		$key     = isset( $periods[ $key ] ) ? $key : '365';
		$days    = $periods[ $key ][1];
		$from    = $days ? time() - $days * DAY_IN_SECONDS : 0;
		$reviews = array_values( array_filter( $all, static function ( $r ) use ( $from ) { return ! $from || (int) $r['time'] >= $from; } ) );
		$is_pro  = 'pro' === $data['tier'];

		$dist    = array_fill( 1, 5, 0 );
		$replied = 0;
		$resp    = array();
		$sum     = 0;
		$rated   = 0;
		foreach ( $reviews as $r ) {
			$st = (int) $r['rating'];
			if ( $st >= 1 && $st <= 5 ) {
				$dist[ $st ]++;
				$sum += $st;
				$rated++;
			}
			if ( ! empty( $r['reply']['text'] ) ) {
				$replied++;
				if ( ! empty( $r['reply']['time'] ) && ! empty( $r['time'] ) && $r['reply']['time'] >= $r['time'] ) {
					$resp[] = ( $r['reply']['time'] - $r['time'] ) / DAY_IN_SECONDS;
				}
			}
		}
		$n = count( $reviews );

		// Trend: ostatnie 12 miesięcy (także puste miesiące – inaczej wykres kłamie).
		$months = array();
		$span   = $days && $days < 365 ? max( 1, (int) ceil( $days / 30 ) ) : 12;
		for ( $i = $span - 1; $i >= 0; $i-- ) {
			$months[ wp_date( 'Y-m', strtotime( '-' . $i . ' months', strtotime( wp_date( 'Y-m-01' ) ) ) ) ] = array( 0, 0 );
		}
		foreach ( $all as $r ) {
			$m = $r['time'] ? wp_date( 'Y-m', $r['time'] ) : '';
			if ( isset( $months[ $m ] ) && (int) $r['rating'] >= 1 ) {
				$months[ $m ][0] += (int) $r['rating'];
				$months[ $m ][1]++;
			}
		}
		$max = max( 1, max( array_map( static function ( $m ) { return $m[1]; }, $months ) ) );
		?>
		<section class="rmgr-card" id="rmgr-statystyki" aria-labelledby="rmgr-stats-h">
			<div class="rmgr-listhead">
				<h2 class="rmgr-card__title" id="rmgr-stats-h"><?php esc_html_e( 'Statistics', 'rm-local-reviews-for-google' ); ?></h2>
				<nav class="rmgr-seg" aria-label="<?php esc_attr_e( 'Statistics period', 'rm-local-reviews-for-google' ); ?>">
					<?php foreach ( $periods as $k => $p ) : ?>
						<?php $k = (string) $k; // Klucze liczbowe PHP zamienia na int. ?>
						<a class="button<?php echo $k === $key ? ' is-active' : ''; ?>" href="<?php echo esc_url( RMGR_App::url( 'overview', array( 'rmgr_period' => $k ), 'rmgr-statystyki' ) ); ?>"<?php echo $k === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $p[0] ); ?></a>
					<?php endforeach; ?>
				</nav>
			</div>
			<?php if ( ! $is_pro ) : ?>
				<p class="rmgr-muted"><?php esc_html_e( 'In the Free version, statistics are calculated from the 10 newest reviews fetched from Google. The Pro version shows the full history, reply rate and response time.', 'rm-local-reviews-for-google' ); ?>
				<a href="https://plugins.redmustang.pl/rm-google-reviews/" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'rm-local-reviews-for-google' ); ?> →</a></p>
			<?php endif; ?>
			<div class="rmgr-kpis">
				<div class="rmgr-kpi"><strong><?php echo (int) $n; ?></strong><?php esc_html_e( 'new reviews in the period', 'rm-local-reviews-for-google' ); ?></div>
				<div class="rmgr-kpi"><strong><?php echo $rated ? esc_html( number_format_i18n( $sum / $rated, 1 ) ) . ' ★' : '–'; ?></strong><?php esc_html_e( 'average in the period', 'rm-local-reviews-for-google' ); ?></div>
				<div class="rmgr-kpi"><strong><?php echo esc_html( number_format_i18n( (float) ( $data['place']['rating'] ?? 0 ), 1 ) ); ?> ★</strong><?php echo esc_html( sprintf( /* translators: %s: number of reviews */ __( 'average on Google (%s)', 'rm-local-reviews-for-google' ), RMGR_Plugin::count_label( (int) ( $data['place']['count'] ?? 0 ) ) ) ); ?></div>
				<?php if ( $is_pro ) : ?>
					<div class="rmgr-kpi"><strong><?php echo esc_html( $n ? round( $replied / $n * 100 ) . '%' : '–' ); ?></strong><?php esc_html_e( 'reviews with a reply', 'rm-local-reviews-for-google' ); ?></div>
					<div class="rmgr-kpi"><strong><?php echo $resp ? esc_html( number_format_i18n( self::median( $resp ), 1 ) ) : '–'; ?></strong><?php esc_html_e( 'days to reply (median)', 'rm-local-reviews-for-google' ); ?></div>
				<?php endif; ?>
			</div>
			<?php if ( ! $n ) : ?>
				<p class="rmgr-muted"><?php esc_html_e( 'There were no new reviews in this period. Choose a longer period.', 'rm-local-reviews-for-google' ); ?></p>
			<?php else : ?>
			<div class="rmgr-stats">
				<div class="rmgr-dist">
					<h3><?php esc_html_e( 'Rating distribution', 'rm-local-reviews-for-google' ); ?></h3>
					<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
						<?php $pct = $rated ? round( $dist[ $i ] / $rated * 100 ) : 0; ?>
						<div class="rmgr-dist__row"><span><?php echo (int) $i; ?>★</span><span class="rmgr-dist__bar" aria-hidden="true"><span style="width:<?php echo (int) $pct; ?>%"></span></span><span><?php echo (int) $dist[ $i ]; ?> <span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: 1: stars, 2: percent */ __( 'reviews rated %1$d (%2$d%%)', 'rm-local-reviews-for-google' ), $i, $pct ) ); ?></span></span></div>
					<?php endfor; ?>
				</div>
				<?php if ( count( $months ) > 1 ) : ?>
					<div class="rmgr-trend">
						<h3><?php esc_html_e( 'New reviews and average rating by month', 'rm-local-reviews-for-google' ); ?></h3>
						<div class="rmgr-trend__bars" aria-hidden="true">
							<?php foreach ( $months as $m => $v ) : ?>
								<div style="height:<?php echo (int) round( $v[1] / $max * 100 ); ?>%" title="<?php echo esc_attr( sprintf( /* translators: 1: month, 2: count */ __( '%1$s: %2$d reviews', 'rm-local-reviews-for-google' ), $m, $v[1] ) ); ?>"></div>
							<?php endforeach; ?>
						</div>
						<div class="rmgr-trend__labels" aria-hidden="true"><?php foreach ( $months as $m => $v ) : ?><span><?php echo esc_html( wp_date( 'm', strtotime( $m . '-01' ) ) ); ?><span class="rmgr-yy">.<?php echo esc_html( wp_date( 'y', strtotime( $m . '-01' ) ) ); ?></span><br><?php echo $v[1] ? esc_html( number_format_i18n( $v[0] / $v[1], 1 ) ) . '★' : '–'; ?></span><?php endforeach; ?></div>
						<table class="screen-reader-text">
							<caption><?php esc_html_e( 'New reviews and average rating by month', 'rm-local-reviews-for-google' ); ?></caption>
							<thead><tr><th scope="col"><?php esc_html_e( 'Month', 'rm-local-reviews-for-google' ); ?></th><th scope="col"><?php esc_html_e( 'Reviews', 'rm-local-reviews-for-google' ); ?></th><th scope="col"><?php esc_html_e( 'Average', 'rm-local-reviews-for-google' ); ?></th></tr></thead>
							<tbody><?php foreach ( $months as $m => $v ) : ?><tr><td><?php echo esc_html( $m ); ?></td><td><?php echo (int) $v[1]; ?></td><td><?php echo $v[1] ? esc_html( number_format_i18n( $v[0] / $v[1], 1 ) ) : '–'; ?></td></tr><?php endforeach; ?></tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function stars( $n ) {
		$n = max( 0, min( 5, (int) $n ) );
		return str_repeat( '★', $n ) . str_repeat( '☆', 5 - $n );
	}

	/** Komunikaty ekranów panelu (wspólny rejestr – RMGR_App::messages). */
	public static function messages() {
		return array(
			'refreshed'      => array( 'success', __( 'Reviews fetched.', 'rm-local-reviews-for-google' ) ),
			'busy'           => array( 'info', __( 'Fetching is already in progress. Refresh the page in a moment.', 'rm-local-reviews-for-google' ) ),
			'saved'          => array( 'success', __( 'Changes saved.', 'rm-local-reviews-for-google' ) ),
			'manual_added'   => array( 'success', __( 'Review added.', 'rm-local-reviews-for-google' ) ),
			'manual_deleted' => array( 'success', __( 'Review deleted.', 'rm-local-reviews-for-google' ) ),
			'manual_missing' => array( 'error', __( 'Enter the author and the review text.', 'rm-local-reviews-for-google' ) ),
			'mail_ok'        => array( 'success', __( 'Test message handed over for sending. Check your inbox (and spam folder).', 'rm-local-reviews-for-google' ) ),
			'mail_fail'      => array( 'error', __( 'The message could not be sent. Check the address and the server\'s mail settings (e.g. an SMTP plugin).', 'rm-local-reviews-for-google' ) ),
		);
	}

	private static function fmt() {
		return get_option( 'date_format' ) . ' H:i';
	}

	/** Karta stanu: firma, ostatni udany import, ostatni błąd, następne pobranie (rozdz. 24). */
	public static function status_card() {
		$data  = RMGR_Plugin::data();
		$place = $data['place'];
		$next  = wp_next_scheduled( RMGR_CRON_HOOK );
		$fmt   = self::fmt();
		$s     = RMGR_Plugin::settings();
		?>
		<section class="rmgr-card rmgr-statuscard">
			<?php if ( ! RMGR_Connect::is_connected() ) : ?>
				<h2 class="rmgr-card__title"><?php esc_html_e( 'Connect Google', 'rm-local-reviews-for-google' ); ?></h2>
				<p><?php esc_html_e( 'Reviews will appear once you connect the Google account that manages your business profile.', 'rm-local-reviews-for-google' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( RMGR_Wizard::url( 'google' ) ); ?>"><?php esc_html_e( 'Start setup', 'rm-local-reviews-for-google' ); ?></a>
				<a class="button" href="<?php echo esc_url( RMGR_App::url( 'settings', array(), 'rmgr-polaczenie' ) ); ?>"><?php esc_html_e( 'Go to settings', 'rm-local-reviews-for-google' ); ?></a></p>
			<?php elseif ( empty( $s['gbp_location'] ) ) : ?>
				<h2 class="rmgr-card__title"><?php esc_html_e( 'Choose your business profile', 'rm-local-reviews-for-google' ); ?></h2>
				<p><?php esc_html_e( 'Your Google account is connected. Choose the business to fetch reviews from.', 'rm-local-reviews-for-google' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( RMGR_Wizard::url( 'firma' ) ); ?>"><?php esc_html_e( 'Choose your business profile', 'rm-local-reviews-for-google' ); ?></a></p>
			<?php else : ?>
				<div class="rmgr-statuscard__row">
					<div>
						<h2 class="rmgr-card__title"><?php echo esc_html( ! empty( $place['name'] ) ? $place['name'] : ( $s['gbp_location_meta']['title'] ?? '' ) ); ?></h2>
						<p class="rmgr-muted"><?php echo esc_html( $s['gbp_location_meta']['address'] ?? '' ); ?> · <?php esc_html_e( 'Google Business Profile', 'rm-local-reviews-for-google' ); ?> · <span class="rmgr-pill rmgr-pill--ok"><?php esc_html_e( 'Connected', 'rm-local-reviews-for-google' ); ?></span></p>
					</div>
				</div>
				<dl class="rmgr-facts">
					<div><dt><?php esc_html_e( 'Last successful fetch', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo $data['fetched_at'] ? esc_html( wp_date( $fmt, $data['fetched_at'] ) ) : '–'; ?></dd></div>
					<div><dt><?php esc_html_e( 'Next automatic', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo $next ? esc_html( wp_date( $fmt, $next ) ) : '–'; ?></dd></div>
					<div><dt><?php esc_html_e( 'Fetched reviews', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo (int) count( $data['reviews'] ); ?></dd></div>
				</dl>
				<?php if ( $data['last_error'] && $data['last_error_at'] >= $data['fetched_at'] ) : ?>
					<p class="rmgr-alert rmgr-alert--error" role="alert"><?php /* translators: 1: date, 2: error message */ echo esc_html( sprintf( __( 'The last attempt (%1$s) failed: %2$s', 'rm-local-reviews-for-google' ), wp_date( $fmt, $data['last_error_at'] ), $data['last_error'] ) ); ?>
					<?php if ( $data['fetched_at'] ) : ?><br><?php esc_html_e( 'The site shows data from the last successful fetch.', 'rm-local-reviews-for-google' ); ?><?php endif; ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/** Ile opinii pokazuje domyślny widżet (filtry globalne i limit panelu). */
	private static function visible_in_default() {
		$s      = RMGR_Plugin::settings();
		$limit  = RMGR_Render::global_limit();
		$list   = RMGR_Plugin::reviews( array( 'limit' => $limit ) );
		return count( $list );
	}

	/* ---------- Przegląd ---------- */

	public static function render_overview() {
		$data  = RMGR_Plugin::data();
		$place = $data['place'];
		self::status_card();
		if ( ! RMGR_Connect::is_connected() || empty( $place ) ) {
			return;
		}
		$google = array_values( array_filter( $data['reviews'], static function ( $r ) { return empty( $r['manual'] ); } ) );
		?>
		<div class="rmgr-tiles">
			<div class="rmgr-tile"><span class="rmgr-tile__label"><?php esc_html_e( 'Average Google rating', 'rm-local-reviews-for-google' ); ?></span><strong><?php if ( isset( $place['rating'] ) && $place['rating'] > 0 ) : ?><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?> <span class="rmgr-star" aria-hidden="true">★</span><?php else : ?><?php esc_html_e( 'No data', 'rm-local-reviews-for-google' ); ?><?php endif; ?></strong><span class="rmgr-tile__sub"><?php echo esc_html( RMGR_Plugin::count_label( (int) ( $place['count'] ?? 0 ) ) ); ?> <?php esc_html_e( 'on Google', 'rm-local-reviews-for-google' ); ?></span></div>
			<div class="rmgr-tile"><span class="rmgr-tile__label"><?php esc_html_e( 'Fetched reviews', 'rm-local-reviews-for-google' ); ?></span><strong><?php echo (int) count( $google ); ?></strong><span class="rmgr-tile__sub"><?php echo 'pro' === $data['tier'] ? esc_html__( 'all from the business profile', 'rm-local-reviews-for-google' ) : esc_html__( 'Free: 10 newest', 'rm-local-reviews-for-google' ); ?></span></div>
			<div class="rmgr-tile"><span class="rmgr-tile__label"><?php esc_html_e( 'Visible in the default widget', 'rm-local-reviews-for-google' ); ?></span><strong><?php echo (int) self::visible_in_default(); ?></strong><span class="rmgr-tile__sub"><?php esc_html_e( 'after filters and layout limit', 'rm-local-reviews-for-google' ); ?></span></div>
		</div>
		<div class="rmgr-grid2">
			<section class="rmgr-card">
				<h2 class="rmgr-card__title"><?php esc_html_e( 'Latest reviews', 'rm-local-reviews-for-google' ); ?></h2>
				<?php if ( ! $data['reviews'] ) : ?>
					<p class="rmgr-muted"><?php esc_html_e( 'No reviews fetched yet.', 'rm-local-reviews-for-google' ); ?></p>
				<?php else : ?>
					<ul class="rmgr-mini">
						<?php foreach ( array_slice( $data['reviews'], 0, 5 ) as $r ) : ?>
							<li><span class="rmgr-mini__who"><?php echo esc_html( $r['author'] ); ?> <span class="rmgr-stars" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: rating */ __( 'Rated %d out of 5', 'rm-local-reviews-for-google' ), (int) $r['rating'] ) ); ?>"><?php echo esc_html( self::stars( $r['rating'] ) ); ?></span></span><span class="rmgr-mini__txt"><?php echo esc_html( '' !== trim( $r['text'] ) ? wp_trim_words( $r['text'], 18 ) : __( 'Rating without a comment', 'rm-local-reviews-for-google' ) ); ?></span><span class="rmgr-muted"><?php echo esc_html( self::relative_date( $r ) ); ?></span></li>
						<?php endforeach; ?>
					</ul>
					<p><a href="<?php echo esc_url( RMGR_App::url( 'reviews' ) ); ?>"><?php esc_html_e( 'See all reviews →', 'rm-local-reviews-for-google' ); ?></a></p>
				<?php endif; ?>
			</section>
			<section class="rmgr-card">
				<h2 class="rmgr-card__title"><?php esc_html_e( 'Shortcuts', 'rm-local-reviews-for-google' ); ?></h2>
				<ul class="rmgr-links">
					<li><a href="<?php echo esc_url( RMGR_App::url( 'appearance' ) ); ?>"><?php esc_html_e( 'Customise the widget appearance', 'rm-local-reviews-for-google' ); ?></a></li>
					<li><a href="<?php echo esc_url( RMGR_App::url( 'appearance', array(), 'rmgr-osadzanie' ) ); ?>"><?php esc_html_e( 'How to add reviews to your site', 'rm-local-reviews-for-google' ); ?></a></li>
					<li><a href="<?php echo esc_url( RMGR_App::url( 'collect' ) ); ?>"><?php esc_html_e( 'Show the review link and QR code', 'rm-local-reviews-for-google' ); ?></a></li>
					<li><a href="<?php echo esc_url( RMGR_App::url( 'settings' ) ); ?>"><?php esc_html_e( 'Connection, fetching and notifications', 'rm-local-reviews-for-google' ); ?></a></li>
				</ul>
			</section>
		</div>
		<?php
		self::stats_section();
	}

	/* ---------- Wygląd (etap 4 przebuduje edytor) ---------- */

	public static function render_appearance() {
		RMGR_Appearance::render();
		?>
		<section class="rmgr-card" id="rmgr-osadzanie">
			<h2 class="rmgr-card__title"><?php esc_html_e( 'How to add it to a page', 'rm-local-reviews-for-google' ); ?></h2>
			<p><?php esc_html_e( 'Easiest: in Elementor add the “Google Reviews” widget (REDMUSTANG® category), in Gutenberg the “Google Reviews” block. You can also paste a shortcode:', 'rm-local-reviews-for-google' ); ?></p>
			<ul class="rmgr-codes">
				<li><code>[rm_google_reviews]</code> – <?php esc_html_e( 'panel like on redmustang.pl: rating + rotating reviews', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="grid" limit="3"]</code> – <?php esc_html_e( 'card grid', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="badge"]</code> – <?php esc_html_e( 'rating badge', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="carousel"]</code> – <?php esc_html_e( 'card carousel', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="masonry"]</code> – <?php esc_html_e( 'masonry', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="list"]</code> – <?php esc_html_e( 'review list', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="quote"]</code> – <?php esc_html_e( 'one large review in the centre', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews layout="floating" position="right"]</code> – <?php esc_html_e( 'floating badge in the page corner', 'rm-local-reviews-for-google' ); ?></li>
				<li><code>[rm_google_reviews theme="dark"]</code> – <?php esc_html_e( 'version for dark backgrounds', 'rm-local-reviews-for-google' ); ?> · <code>theme="soft"</code> / <code>theme="minimal"</code> – <?php esc_html_e( 'light themes: soft and minimal', 'rm-local-reviews-for-google' ); ?></li>
			</ul>
		</section>
		<?php
	}

	/* ---------- Ustawienia ---------- */

	public static function render_settings() {
		$s    = RMGR_Plugin::settings();
		$name = RMGR_OPT_SETTINGS;
		self::status_card();
		?>
		<section class="rmgr-card rmgr-connect" id="rmgr-polaczenie">
			<h2 class="rmgr-card__title"><?php esc_html_e( 'Google connection', 'rm-local-reviews-for-google' ); ?></h2>
			<?php RMGR_Connect::box( 'settings' ); ?>
			<?php RMGR_Connect::picker( 'settings' ); ?>
		</section>
		<form method="post" action="options.php" class="rmgr-card" data-rmgr-track>
			<?php settings_fields( 'rmgr' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[_group]" value="fetch,notify">
			<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( wp_unslash( RMGR_App::url( 'settings' ) ) ); ?>">
			<h2 class="rmgr-card__title"><?php esc_html_e( 'Fetching and notifications', 'rm-local-reviews-for-google' ); ?></h2>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[source]" value="<?php echo esc_attr( $s['source'] ); ?>">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Automatic fetching', 'rm-local-reviews-for-google' ); ?></th>
					<td>
						<p><?php esc_html_e( 'Every 2 weeks. You can fetch reviews at any time with the “Fetch reviews now” button.', 'rm-local-reviews-for-google' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Google translations', 'rm-local-reviews-for-google' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[original_text]" value="1" <?php checked( $s['original_text'] ); ?>> <?php esc_html_e( 'Show the original review text (without Google translation)', 'rm-local-reviews-for-google' ); ?></label></td>
				</tr>
				<tr id="rmgr-powiadomienia">
					<th scope="row"><label for="rmgr-notify"><?php esc_html_e( 'New review notifications', 'rm-local-reviews-for-google' ); ?></label></th>
					<td>
						<input type="text" id="rmgr-notify" class="regular-text" name="<?php echo esc_attr( $name ); ?>[notify_emails]" value="<?php echo esc_attr( $s['notify_emails'] ); ?>" placeholder="biuro@firma.pl, agencja@firma.pl">
						<p class="description"><?php esc_html_e( 'Addresses separated by commas. Empty = no notifications. Messages go to the administrator – not to customers.', 'rm-local-reviews-for-google' ); ?></p>
					</td>
				</tr>
			</table>
			<div class="rmgr-savebar"><?php submit_button( __( 'Save settings', 'rm-local-reviews-for-google' ), 'primary', 'submit', false ); ?></div>
		</form>
		<?php if ( $s['notify_emails'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rmgr-inline-action">
				<input type="hidden" name="action" value="rmgr_test_mail">
				<?php wp_nonce_field( 'rmgr_test_mail' ); ?>
				<button type="submit" class="button" data-rmgr-confirm="<?php echo esc_attr( sprintf( /* translators: %s: e-mail addresses */ __( 'Send a test message to: %s?', 'rm-local-reviews-for-google' ), $s['notify_emails'] ) ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Send test message', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Send test message', 'rm-local-reviews-for-google' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( has_action( 'rmgr_settings_after' ) ) : ?>
			<?php do_action( 'rmgr_settings_after', $s ); ?>
		<?php else : ?>
			<?php self::pro_teaser(); ?>
		<?php endif; ?>
		<?php do_action( 'rmgr_settings_cards', $s ); ?>
		<section class="rmgr-card">
			<h2 class="rmgr-card__title"><?php esc_html_e( 'Setup wizard', 'rm-local-reviews-for-google' ); ?></h2>
			<p><a class="button" href="<?php echo esc_url( RMGR_Wizard::url() ); ?>"><?php esc_html_e( 'Run the setup wizard', 'rm-local-reviews-for-google' ); ?></a></p>
			<p class="rmgr-muted"><?php esc_html_e( 'Re-running the wizard edits the current configuration – it does not delete reviews or the appearance.', 'rm-local-reviews-for-google' ); ?></p>
		</section>
		<?php
	}

	/** Data opinii do listy w panelu: tekst względny (jeśli źródło go podaje) albo wyliczony z daty dodania. */
	private static function relative_date( $r ) {
		if ( ! empty( $r['relative'] ) ) {
			return $r['relative'];
		}
		if ( empty( $r['time'] ) ) {
			return '';
		}
		/* translators: %s: czas, np. „6 miesięcy” */
		return sprintf( __( '%s ago', 'rm-local-reviews-for-google' ), human_time_diff( (int) $r['time'], time() ) ) . ' · ' . wp_date( 'j.m.Y', (int) $r['time'] );
	}

	/** Mediana – odporna na pojedyncze odpowiedzi poprawiane po latach. */
	private static function median( array $v ) {
		sort( $v );
		$n = count( $v );
		if ( ! $n ) {
			return 0;
		}
		$m = (int) floor( $n / 2 );
		return $n % 2 ? $v[ $m ] : ( $v[ $m - 1 ] + $v[ $m ] ) / 2;
	}
}
