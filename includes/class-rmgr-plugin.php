<?php
defined( 'ABSPATH' ) || exit;

/**
 * Rdzeń wtyczki: ustawienia, źródła, odświeżanie i cron.
 */
class RMGR_Plugin {

	/** Treści z Google trzymamy najwyżej tyle dni bez udanego odświeżenia (zasady Business Profile API). */
	const MAX_AGE_DAYS = 30;

	/** @var RMGR_Source[] */
	private static $sources = array();

	public static function init() {
		self::$sources = array(
			'gbp' => new RMGR_Source_Connect(),
		);
		/** Pozwala dodać kolejne źródła (np. inne wtyczki REDMUSTANG). */
		self::$sources = apply_filters( 'rmgr_sources', self::$sources );

		add_action( RMGR_CRON_HOOK, array( __CLASS__, 'refresh' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );

		self::maybe_migrate();
		add_action( 'init', array( __CLASS__, 'check_schedule' ) );

		RMGR_Connect::init();
		RMGR_App::init();
		RMGR_Reviews::init();
		RMGR_Appearance::init();
		RMGR_Admin::init();
		RMGR_Render::init();
		RMGR_Integrations::init();
		RMGR_Collect::init();
		RMGR_Request::init();
		RMGR_Wizard::init();
		RMGR_Help::init();
	}

	/**
	 * Aktualizacja z 0.4.x: wersja Free nie korzysta już z Places API.
	 * Usuwamy klucz API i treści pobrane z Places (zasady Places API nie pozwalają ich przechowywać).
	 */
	private static function maybe_migrate() {
		$db = (string) get_option( 'rmgr_db_version', '0' );
		if ( version_compare( $db, RMGR_VERSION, '>=' ) ) {
			return;
		}
		if ( version_compare( $db, '0.7.3', '<' ) ) {
			// 0.7.3: one fixed schedule every 2 weeks (the interval setting was removed).
			$s = get_option( RMGR_OPT_SETTINGS, array() );
			if ( is_array( $s ) && isset( $s['interval'] ) ) {
				unset( $s['interval'] );
				self::save_settings( $s );
			}
			if ( '0' !== $db ) {
				self::schedule();
			}
		}
		if ( version_compare( $db, '0.5.0', '>=' ) ) {
			update_option( 'rmgr_db_version', RMGR_VERSION, false );
			return;
		}
		$s = get_option( RMGR_OPT_SETTINGS, array() );
		if ( is_array( $s ) ) {
			$from_places = ! isset( $s['source'] ) || 'places' === $s['source'];
			unset( $s['api_key'], $s['language'] );
			$s['source'] = 'gbp';
			self::save_settings( $s );
			$data = get_option( RMGR_OPT_DATA, array() );
			if ( $from_places && is_array( $data ) && ( empty( $data['source'] ) || 'places' === $data['source'] ) ) {
				delete_option( RMGR_OPT_DATA );
				RMGR_Photos::cleanup( true );
			}
		}
		update_option( 'rmgr_db_version', RMGR_VERSION, false );
	}

	/** Zapis ustawień z pominięciem formularza (sanitize i automatycznego pobierania). */
	public static function save_settings( array $s ) {
		remove_action( 'update_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'after_save' ), 10 );
		remove_filter( 'sanitize_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'sanitize' ) );
		update_option( RMGR_OPT_SETTINGS, $s, false );
		add_action( 'update_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'after_save' ), 10, 2 );
		add_filter( 'sanitize_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'sanitize' ) );
	}

	public static function defaults() {
		return array(
			'source'        => 'gbp',
			'place_id'      => '',
			'original_text' => 1,
			'min_rating'    => 4,
			'text_only'     => 1,
			'hidden'        => array(),
			'accent'        => '#e10600',
			'star'          => '#e8a317',
			'show_photos'   => 1,
			'display_name'  => '',
			'local_photos'  => 1,
			'show_manual'   => 1,
			'notify_emails' => '',
			'show_replies'  => 1,
			'show_unrated'  => 0,
			'gbp_client_id'     => '',
			'gbp_client_secret' => '',
			'gbp_location'      => '',
			'gbp_location_meta' => array(),
			'collect_wc'        => 0,
			'collect_delay'     => 7,
			'collect_consent'   => 1,
			'collect_subject'   => '',
			'collect_body'      => '',
			'collect_max_age'   => 14,
			'collect_paused'    => 0,
			'collect_since'     => 0,
			'collect_qr_for'    => '',
			'card_title'        => '',
			'card_text'         => '',
			'card_logo'         => 1,
			'button_text'       => '',
			'button_style'      => 'accent',
			'button_qr'         => 0,
			'wizard_layout'     => 'panel',
			'wizard_theme'      => 'light',
			'default_limit'     => 0,
			'default_title'     => '',
			'float_position'    => 'left',
			'autoplay'          => 1,
			'wizard_done'       => 0,
		);
	}

	public static function settings() {
		$saved = get_option( RMGR_OPT_SETTINGS, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/** @return RMGR_Source[] */
	public static function sources() {
		return self::$sources;
	}

	/** @return RMGR_Source */
	public static function source( $id = null ) {
		if ( null === $id ) {
			$id = self::settings()['source'];
		}
		return isset( self::$sources[ $id ] ) ? self::$sources[ $id ] : self::$sources['gbp'];
	}

	/**
	 * Pobiera opinie z aktywnego źródła i zapisuje je. Przy błędzie zostawia poprzednie dane,
	 * żeby na stronie nigdy nie pojawiła się pusta sekcja.
	 *
	 * @return true|WP_Error
	 */
	const LOCK_OPT = 'rmgr_sync_lock';
	const LOCK_TTL = 300;

	/** Czy trwa pobieranie (blokada aktywna i nieprzeterminowana). */
	public static function is_syncing() {
		$until = (int) get_option( self::LOCK_OPT, 0 );
		return $until > time();
	}

	/** Jedno pobieranie naraz dla tej instalacji (rozdz. 24). add_option jest atomowe w bazie. */
	private static function lock() {
		if ( add_option( self::LOCK_OPT, time() + self::LOCK_TTL, '', false ) ) {
			return true;
		}
		if ( (int) get_option( self::LOCK_OPT, 0 ) < time() ) { // Blokada po przerwanym procesie.
			delete_option( self::LOCK_OPT );
			return add_option( self::LOCK_OPT, time() + self::LOCK_TTL, '', false );
		}
		return false;
	}

	private static function unlock() {
		delete_option( self::LOCK_OPT );
	}

	public static function refresh() {
		if ( ! self::lock() ) {
			return new WP_Error( 'rmgr_busy', __( 'Fetching is already in progress. Try again in a moment.', 'rm-local-reviews-for-google' ) );
		}
		try {
			return self::do_refresh();
		} finally {
			self::unlock();
		}
	}

	private static function do_refresh() {
		$settings = self::settings();
		$result   = self::source( $settings['source'] )->fetch( $settings );
		$data     = self::data();

		if ( is_wp_error( $result ) ) {
			$data['last_error']    = $result->get_error_message();
			$data['last_error_at'] = time();
			if ( self::is_stale( $data ) ) {
				// Zbyt długo bez udanego odświeżenia – usuwamy kopię treści z Google.
				$data['place']   = array();
				$data['reviews'] = array();
				RMGR_Photos::cleanup( true );
			}
			update_option( RMGR_OPT_DATA, $data, false );
			return $result;
		}

		foreach ( $result['reviews'] as &$r ) {
			$r['source'] = 'google';
		}
		unset( $r );

		usort(
			$result['reviews'],
			static function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);

		$previous = $data;

		if ( ! empty( $settings['local_photos'] ) ) {
			RMGR_Photos::localize( $result['reviews'] );
		}

		$data = array(
			'place'         => $result['place'],
			'reviews'       => $result['reviews'],
			'source'        => $settings['source'],
			'tier'          => $result['tier'] ?? '',
			'location'      => (string) ( $settings['gbp_location'] ?? '' ),
			'fetched_at'    => time(),
			'last_error'    => '',
			'last_error_at' => 0,
		);
		update_option( RMGR_OPT_DATA, $data, false );
		RMGR_Photos::cleanup();
		RMGR_Notify::maybe_send( $previous, $data, $settings );
		do_action( 'rmgr_refreshed', $data );
		return true;
	}

	public static function data() {
		$data = get_option( RMGR_OPT_DATA, array() );
		$data = wp_parse_args(
			is_array( $data ) ? $data : array(),
			array(
				'place'         => array(),
				'reviews'       => array(),
				'source'        => '',
				'tier'          => '',
				'fetched_at'    => 0,
				'last_error'    => '',
				'last_error_at' => 0,
			)
		);
		if ( self::is_stale( $data ) ) {
			// Nie pokazujemy treści starszych niż 30 dni (zostaną skasowane przy najbliższym odświeżeniu).
			$data['place']   = array();
			$data['reviews'] = array();
		}
		return $data;
	}

	private static function is_stale( array $data ) {
		return ! empty( $data['fetched_at'] ) && (int) $data['fetched_at'] < time() - self::MAX_AGE_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Opinie po filtrach z ustawień i atrybutów shortcode.
	 */
	public static function reviews( array $args = array() ) {
		$settings = self::settings();
		$args     = wp_parse_args(
			$args,
			array(
				'min_rating' => $settings['min_rating'],
				'text_only'  => $settings['text_only'],
				'limit'      => 0,
			)
		);

		$hidden = array_flip( (array) $settings['hidden'] );
		$out    = array();
		$all    = self::data()['reviews'];
		if ( ! empty( $settings['show_manual'] ) ) {
			$all = array_merge( $all, self::manual_reviews() );
			usort(
				$all,
				static function ( $a, $b ) {
					return (int) $b['time'] <=> (int) $a['time'];
				}
			);
		}
		foreach ( $all as $r ) {
			if ( isset( $hidden[ $r['id'] ] ) ) {
				continue;
			}
			$unrated = ! empty( $r['manual'] ) && (int) $r['rating'] < 1;
			if ( $unrated ? empty( $settings['show_unrated'] ) : (int) $r['rating'] < (int) $args['min_rating'] ) {
				continue; // Opinia bez oceny nie spełnia filtra minimalnej oceny, chyba że włączono „pokazuj bez oceny”.
			}
			if ( ! empty( $args['text_only'] ) && '' === trim( (string) $r['text'] ) ) {
				continue;
			}
			$out[] = $r;
		}
		if ( (int) $args['limit'] > 0 ) {
			$out = array_slice( $out, 0, (int) $args['limit'] );
		}
		return apply_filters( 'rmgr_reviews', $out, $args );
	}

	/**
	 * Opinie dodane ręcznie (Facebook, e-mail itp.) w tym samym formacie co z Google.
	 * Należą do wizytówki, przy której je dodano; starsze wpisy (bez przypisania) – do aktywnej.
	 */
	public static function manual_reviews( $only_active = true ) {
		$list = get_option( RMGR_OPT_MANUAL, array() );
		$out  = array();
		$loc  = (string) self::settings()['gbp_location'];
		foreach ( is_array( $list ) ? $list : array() as $m ) {
			if ( ! empty( $m['location'] ) && $m['location'] !== $loc ) {
				continue;
			}
			$out[] = wp_parse_args(
				$m,
				array(
					'id'         => '',
					'author'     => '',
					'author_url' => '',
					'photo'      => '',
					'rating'     => 5,
					'text'       => '',
					'time'       => 0,
					'relative'   => '',
					'url'        => '',
					'source'     => 'other',
					'source_name' => '',
					'manual'     => true,
				)
			);
		}
		return $out;
	}

	/** Źródła ręcznych opinii: klucz => etykieta. */
	public static function manual_sources() {
		return apply_filters(
			'rmgr_manual_sources',
			array(
				'facebook'   => __( 'Facebook', 'rm-local-reviews-for-google' ),
				'email'      => __( 'E-mail / letter from a client', 'rm-local-reviews-for-google' ),
				'znanylekarz'=> 'ZnanyLekarz',
				'booking'    => 'Booking.com',
				'other'      => __( 'Other', 'rm-local-reviews-for-google' ),
			)
		);
	}

	/** Review count label, e.g. “49 reviews”. */
	public static function count_label( $n ) {
		$n = (int) $n;
		/* translators: %s: number of reviews */
		return sprintf( _n( '%s review', '%s reviews', $n, 'rm-local-reviews-for-google' ), number_format_i18n( $n ) );
	}

	/** Automatic refresh every 2 weeks (well within Google's 30-day limit); reviews can also be fetched at any time with “Fetch reviews now”. */
	public static function cron_schedules( $schedules ) {
		$schedules['rmgr_2weeks'] = array(
			'interval' => 2 * WEEK_IN_SECONDS,
			'display'  => 'Every 2 weeks', // Not translated: cron schedules can be read before translations load.
		);
		return $schedules;
	}

	public static function schedule() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		wp_clear_scheduled_hook( RMGR_CRON_HOOK );
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'rmgr_2weeks', RMGR_CRON_HOOK );
	}

	/** Keeps the automatic refresh on the 2-week schedule (e.g. after an update from an older version). */
	public static function check_schedule() {
		$event = wp_get_scheduled_event( RMGR_CRON_HOOK );
		if ( $event && 'rmgr_2weeks' !== $event->schedule ) {
			self::schedule();
		}
	}

	public static function activate() {
		if ( false === get_option( RMGR_OPT_SETTINGS, false ) ) {
			add_option( RMGR_OPT_SETTINGS, self::defaults(), '', false );
		}
		self::schedule();
		set_transient( 'rmgr_wizard_redirect', 1, 60 );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( RMGR_CRON_HOOK );
	}
}
