<?php
defined( 'ABSPATH' ) || exit;

/**
 * Wyświetlanie: shortcode [rm_google_reviews].
 *
 * Atrybuty: layout="panel|carousel|grid|masonry|list|quote|badge|floating", limit (0 = zalecana dla układu),
 * min_rating, text_only="0|1", theme="light|soft|minimal|dark", title, name, position="left|right" (floating),
 * replies="" (jak w ustawieniach) | "1" (pokazuj odpowiedzi właściciela) | "0" (ukryj).
 */
class RMGR_Render {

	private static $instance = 0;

	/** Identyfikator bieżącego widżetu (unikalny także w podglądach renderowanych osobno). */
	private static $uid = '';

	/** Górna granica liczby opinii w jednym widżecie. */
	const MAX_LIMIT = 50;

	/** Czy pokazywać odpowiedzi właściciela w bieżącym widżecie/shortcode. */
	private static $replies = true;

	/** Liczba opinii, gdy limit = 0 (więcej nie ma sensu w danym układzie). */
	const DEFAULT_LIMITS = array(
		'panel'    => 10,
		'carousel' => 12,
		'grid'     => 6,
		'masonry'  => 9,
		'list'     => 5,
		'quote'    => 8,
		'badge'    => 1,
		'floating' => 10,
	);

	/** Podgląd w edytorze (Gutenberg, Elementor, panel) – pływająca plakietka ma stać w miejscu. */
	private static function is_preview() {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return true;
		}
		return class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode();
	}

	public static function init() {
		add_shortcode( 'rm_google_reviews', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'safe_style_css', array( __CLASS__, 'safe_style_css' ) );
	}

	/** The widget sets its two colours as CSS custom properties in a style attribute; let them through wp_kses(). */
	public static function safe_style_css( $styles ) {
		$styles[] = '--rmgr-accent';
		$styles[] = '--rmgr-star';
		return $styles;
	}

	public static function default_limit( $layout ) {
		return self::DEFAULT_LIMITS[ $layout ] ?? self::DEFAULT_LIMITS['panel'];
	}

	/** Liczba opinii dla układu przy ustawieniach globalnych (limit z „Wyglądu” albo zalecany). */
	public static function global_limit( $layout = '' ) {
		$g = self::globals();
		$layout = '' !== $layout ? $layout : $g['layout'];
		if ( 'badge' === $layout ) {
			return 1;
		}
		return $g['limit'] > 0 ? $g['limit'] : self::default_limit( $layout );
	}

	/** Domyślny wygląd z zakładki „Wygląd” – używany, gdy shortcode, blok lub widżet nie podaje wartości. */
	public static function globals() {
		$s = RMGR_Plugin::settings();
		return array(
			'layout'   => array_key_exists( $s['wizard_layout'] ?? '', self::DEFAULT_LIMITS ) ? $s['wizard_layout'] : 'panel',
			'theme'    => in_array( $s['wizard_theme'] ?? '', array( 'light', 'soft', 'minimal', 'dark' ), true ) ? $s['wizard_theme'] : 'light',
			'limit'    => max( 0, min( self::MAX_LIMIT, (int) ( $s['default_limit'] ?? 0 ) ) ),
			'title'    => '' !== trim( (string) ( $s['default_title'] ?? '' ) ) ? (string) $s['default_title'] : __( 'Reviews on Google', 'rm-local-reviews-for-google' ),
			'position' => 'right' === ( $s['float_position'] ?? 'left' ) ? 'right' : 'left',
			'autoplay' => ! isset( $s['autoplay'] ) || ! empty( $s['autoplay'] ),
		);
	}

	/** Wartość „dziedzicz” z bloku/widżetu albo pusta = ustawienie globalne. */
	private static function inherit( $v ) {
		$v = strtolower( trim( (string) $v ) );
		return '' === $v || 'inherit' === $v || 'default' === $v;
	}

	/** Komunikat dla administratora w miejscu widżetu (odwiedzający nie widzą nic). */
	public static function admin_notice( $why, array $diag = array() ) {
		$link = '<a href="' . esc_url( class_exists( 'RMGR_App' ) ? RMGR_App::url( 'noplace' === $why ? 'settings' : 'appearance' ) : admin_url() ) . '">';
		if ( 'noplace' === $why ) {
			$text = sprintf(
				/* translators: 1: link open, 2: link close */
				esc_html__( 'RM Local Reviews for Google: no reviews have been fetched yet. Connect your Google business profile in %1$sGoogle Reviews → Settings%2$s.', 'rm-local-reviews-for-google' ),
				$link,
				'</a>'
			);
		} elseif ( empty( $diag ) ) {
			// Redaktor/autor w podglądzie edytora: bez szczegółów o ukrytych opiniach.
			$text = esc_html__( 'RM Local Reviews for Google: no review matches this widget’s filters – nothing will be shown on the site.', 'rm-local-reviews-for-google' );
		} else {
			$parts = array();
			if ( ! empty( $diag['rating'] ) ) {
				/* translators: 1: number of reviews, 2: minimum stars */
				$parts[] = sprintf( esc_html__( '%1$d below the minimum rating (%2$d★)', 'rm-local-reviews-for-google' ), (int) $diag['rating'], (int) $diag['min'] );
			}
			if ( ! empty( $diag['text'] ) ) {
				/* translators: %d: number of reviews */
				$parts[] = sprintf( esc_html__( '%d without text (“Only reviews with text” enabled)', 'rm-local-reviews-for-google' ), (int) $diag['text'] );
			}
			if ( ! empty( $diag['hidden'] ) ) {
				/* translators: %d: number of reviews */
				$parts[] = sprintf( esc_html__( '%d hidden manually', 'rm-local-reviews-for-google' ), (int) $diag['hidden'] );
			}
			if ( ! empty( $diag['unrated'] ) ) {
				/* translators: %d: number of reviews */
				$parts[] = sprintf( esc_html__( '%d manual without a rating', 'rm-local-reviews-for-google' ), (int) $diag['unrated'] );
			}
			$text = empty( $diag['total'] )
				? esc_html__( 'RM Local Reviews for Google: the business profile has no reviews yet. The widget will appear once the first review is fetched.', 'rm-local-reviews-for-google' )
				/* translators: 1: total reviews, 2: list of reasons */
				: sprintf( esc_html__( 'RM Local Reviews for Google: none of the %1$d reviews match this widget’s filters – %2$s.', 'rm-local-reviews-for-google' ), (int) $diag['total'], implode( ', ', $parts ) ) . ' ' . $link . esc_html__( 'Change the filters in the Appearance tab', 'rm-local-reviews-for-google' ) . '</a>.';
		}
		return '<p class="rmgr-empty rmgr-empty--admin" role="note">' . $text . ' <small>' . esc_html__( '(Only the administrator sees this message.)', 'rm-local-reviews-for-google' ) . '</small></p>';
	}

	/** Dlaczego filtry odrzuciły wszystkie opinie. */
	private static function diagnose( $min, $text_only ) {
		$s      = RMGR_Plugin::settings();
		$hidden = array_flip( (array) $s['hidden'] );
		$all    = RMGR_Plugin::data()['reviews'];
		if ( ! empty( $s['show_manual'] ) ) {
			$all = array_merge( $all, RMGR_Plugin::manual_reviews() );
		}
		$d = array( 'total' => count( $all ), 'rating' => 0, 'text' => 0, 'hidden' => 0, 'unrated' => 0, 'min' => (int) $min );
		foreach ( $all as $r ) {
			$unrated = ! empty( $r['manual'] ) && (int) $r['rating'] < 1;
			if ( isset( $hidden[ $r['id'] ] ) ) {
				$d['hidden']++;
			} elseif ( $unrated && empty( $s['show_unrated'] ) ) {
				$d['unrated']++;
			} elseif ( ! $unrated && (int) $r['rating'] < (int) $min ) {
				$d['rating']++;
			} elseif ( $text_only && '' === trim( (string) $r['text'] ) ) {
				$d['text']++;
			}
		}
		return $d;
	}

	public static function register_assets() {
		if ( wp_style_is( 'rmgr-front', 'registered' ) ) {
			return;
		}
		wp_register_style( 'rmgr-front', RMGR_URL . 'assets/rmgr.css', array(), RMGR_VERSION );
		wp_register_script( 'rmgr-front', RMGR_URL . 'assets/rmgr.js', array(), RMGR_VERSION, true );
	}

	public static function shortcode( $atts ) {
		$s    = RMGR_Plugin::settings();
		$atts = shortcode_atts(
			array(
				'layout'     => '',
				'limit'      => 0,
				'min_rating' => $s['min_rating'],
				'text_only'  => $s['text_only'],
				'theme'      => '',
				'title'      => '',
				'name'       => '',
				'position'   => '',
				'replies'    => '',
			),
			$atts,
			'rm_google_reviews'
		);

		// replies: '' = jak w ustawieniach wtyczki, '1' = pokazuj, '0' = ukryj.
		$rep           = strtolower( trim( (string) $atts['replies'] ) );
		self::$replies = '' === $rep ? ! empty( $s['show_replies'] ) : in_array( $rep, array( '1', 'yes', 'true', 'tak', 'on' ), true );

		$data    = RMGR_Plugin::data();
		$place   = $data['place'];
		if ( ! empty( $place ) ) {
			$label = '' !== $atts['name'] ? $atts['name'] : $s['display_name'];
			if ( '' !== trim( (string) $label ) ) {
				$place['name'] = $label;
			}
		}
		// Brak wartości (albo „dziedzicz”) = domyślny wygląd z zakładki „Wygląd”.
		$g      = self::globals();
		$layout = self::inherit( $atts['layout'] ) || ! array_key_exists( $atts['layout'], self::DEFAULT_LIMITS ) ? $g['layout'] : $atts['layout'];
		$atts['title']    = '' !== trim( (string) $atts['title'] ) ? (string) $atts['title'] : $g['title'];
		$atts['position'] = self::inherit( $atts['position'] ) ? $g['position'] : ( 'right' === $atts['position'] ? 'right' : 'left' );
		$limit  = (int) $atts['limit'] > 0 ? (int) $atts['limit'] : self::global_limit( $layout );
		$limit  = max( 1, min( self::MAX_LIMIT, $limit ) );
		$min    = max( 1, min( 5, (int) $atts['min_rating'] ) );
		$reviews = RMGR_Plugin::reviews(
			array(
				'min_rating' => $min,
				'text_only'  => (int) $atts['text_only'],
				'limit'      => $limit,
			)
		);
		$admin = current_user_can( 'manage_options' ) || ( self::is_preview() && current_user_can( 'edit_posts' ) );

		if ( empty( $place ) ) {
			return $admin ? self::admin_notice( 'noplace' ) : '';
		}
		// Brak opinii po filtrach: odwiedzający nie widzą pustego widżetu ani danych przykładowych.
		if ( empty( $reviews ) && 'badge' !== $layout ) {
			if ( ! $admin ) {
				return '';
			}
			return self::admin_notice( 'filtered', current_user_can( 'manage_options' ) ? self::diagnose( $min, ! empty( $atts['text_only'] ) ) : array() );
		}

		if ( ! wp_style_is( 'rmgr-front', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'rmgr-front' );
		wp_enqueue_script( 'rmgr-front' );

		self::$instance++;
		// Podglądy (blok, Elementor, panel) renderują każdy widżet osobno – licznik by się powtarzał.
		$id        = self::is_preview() ? 'rmgr-' . strtolower( wp_generate_password( 8, false, false ) ) : 'rmgr-' . self::$instance;
		self::$uid = $id;
		$theme  = ! self::inherit( $atts['theme'] ) && in_array( $atts['theme'], array( 'light', 'soft', 'minimal', 'dark' ), true ) ? $atts['theme'] : $g['theme'];
		$atts['_interval'] = $g['autoplay'] ? 1 : 0;
		$style  = sprintf( '--rmgr-accent:%s;--rmgr-star:%s;', esc_attr( $s['accent'] ), esc_attr( $s['star'] ) );

		ob_start();
		printf(
			'<div id="%1$s" class="rmgr rmgr--%2$s rmgr--%3$s%7$s" style="%4$s" data-rmgr="%2$s" data-more="%5$s" data-less="%6$s">',
			esc_attr( $id ),
			esc_attr( $layout ),
			esc_attr( $theme ),
			esc_attr( $style ),
			esc_attr__( 'Read more', 'rm-local-reviews-for-google' ),
			esc_attr__( 'Show less', 'rm-local-reviews-for-google' ),
			'floating' === $layout ? ( 'right' === $atts['position'] ? ' rmgr--pos-right' : ' rmgr--pos-left' ) . ( self::is_preview() ? ' rmgr--static' : '' ) : ''
		);

		$photos = (bool) $s['show_photos'];
		switch ( $layout ) {
			case 'badge':
				self::badge( $place, $atts );
				break;
			case 'floating':
				self::floating( $place, $reviews, $atts, $photos );
				break;
			case 'grid':
			case 'masonry':
			case 'list':
				self::cards( $layout, $place, $reviews, $atts, $photos );
				break;
			case 'carousel':
				self::carousel( $place, $reviews, $atts, $photos );
				break;
			case 'quote':
				self::quote( $place, $reviews, $atts, $photos );
				break;
			default:
				self::panel( $place, $reviews, $atts, $photos );
		}

		echo '</div>';
		return ob_get_clean();
	}

	/* ---------- części wspólne ---------- */

	/**
	 * HTML allowed in the plugin's own markup. Used with wp_kses() wherever
	 * generated markup (stars, icons, review cards, the whole widget) is printed.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$common = array(
			'class'            => true,
			'id'               => true,
			'style'            => true,
			'role'             => true,
			'hidden'           => true,
			'tabindex'         => true,
			'title'            => true,
			'aria-hidden'      => true,
			'aria-label'       => true,
			'aria-live'        => true,
			'aria-current'     => true,
			'aria-controls'    => true,
			'aria-expanded'    => true,
			'aria-describedby' => true,
			'aria-invalid'     => true,
			'data-*'           => true,
		);
		$shape  = array(
			'd'               => true,
			'fill'            => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
		);
		$allowed = array(
			'a'          => $common + array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'button'     => $common + array(
				'type'     => true,
				'disabled' => true,
			),
			'img'        => $common + array(
				'src'            => true,
				'alt'            => true,
				'width'          => true,
				'height'         => true,
				'loading'        => true,
				'decoding'       => true,
				'referrerpolicy' => true,
			),
			'svg'        => $common + $shape + array(
				'xmlns'     => true,
				'viewbox'   => true,
				'width'     => true,
				'height'    => true,
				'focusable' => true,
			),
			'g'          => $shape,
			'path'       => $shape,
			'circle'     => $shape,
		);
		foreach ( array( 'div', 'span', 'p', 'strong', 'em', 'small', 'br', 'blockquote', 'figure', 'figcaption', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'code' ) as $tag ) {
			$allowed[ $tag ] = $common;
		}
		return $allowed;
	}

	private static function google_g() {
		return '<svg class="rmgr-g" viewBox="0 0 48 48" width="22" height="22" aria-hidden="true" focusable="false"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.6 5.4 2.6 13.3l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.1 24.6c0-1.6-.1-3.1-.4-4.6H24v9h12.4c-.5 2.9-2.2 5.3-4.6 6.9l7.4 5.7c4.3-4 6.9-9.9 6.9-17z"/><path fill="#FBBC05" d="M10.5 28.6c-.5-1.4-.8-3-.8-4.6s.3-3.2.8-4.6l-7.9-6.1C1 16.6 0 20.2 0 24s1 7.4 2.6 10.7l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.4-5.7c-2.1 1.4-4.8 2.2-8.5 2.2-6.3 0-11.6-4.1-13.5-9.9l-7.9 6.1C6.6 42.6 14.6 48 24 48z"/></svg>';
	}

	private static function stars( $rating, $label = true ) {
		$rating = max( 0, min( 5, (float) $rating ) );
		$pct    = round( $rating / 5 * 100, 1 );
		$aria   = $label ? sprintf( ' role="img" aria-label="%s"', esc_attr( sprintf( /* translators: %s: rating */ __( 'Rated %s out of 5', 'rm-local-reviews-for-google' ), number_format_i18n( $rating, 1 ) ) ) ) : ' aria-hidden="true"';
		return sprintf( '<span class="rmgr-stars"%1$s><span class="rmgr-stars__fill" style="width:%2$s%%">★★★★★</span>★★★★★</span>', $aria, esc_attr( $pct ) );
	}

	private static function count_label( $count ) {
		return RMGR_Plugin::count_label( $count );
	}

	private static function avatar( array $r, $show_photo ) {
		$initial = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $r['author'], 0, 1 ) ) : strtoupper( substr( $r['author'], 0, 1 ) );
		$out     = '<span class="rmgr-avatar" aria-hidden="true"><span class="rmgr-avatar__i">' . esc_html( $initial ) . '</span>';
		$src = $show_photo ? RMGR_Photos::url( $r ) : '';
		if ( $src ) {
			$out .= '<img src="' . esc_url( $src ) . '" alt="" width="48" height="48" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
		}
		return $out . '</span>';
	}

	/** Prints one review card. $attrs: extra attributes (name => value, true = valueless). */
	private static function review_card( array $r, $show_photo, $tag = 'figure', array $attrs = array() ) {
		$author = esc_html( $r['author'] );
		if ( ! empty( $r['author_url'] ) ) {
			$author = '<a href="' . esc_url( $r['author_url'] ) . '" target="_blank" rel="noopener nofollow">' . $author . '</a>';
		}
		$date = $r['time'] ? wp_date( 'j.m.Y', $r['time'] ) : $r['relative'];
		?>
		<<?php echo tag_escape( $tag ); ?> class="rmgr-review"<?php
		foreach ( $attrs as $name => $value ) {
			if ( true === $value ) {
				echo ' ' . esc_attr( $name );
			} else {
				echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
			}
		}
		?>>
			<div class="rmgr-review__top">
				<?php echo wp_kses( (int) $r['rating'] > 0 ? self::stars( $r['rating'] ) : '<span></span>', self::allowed_html() ); ?>
				<span class="rmgr-review__src"><?php echo wp_kses( self::source_label( $r ), self::allowed_html() ); ?></span>
			</div>
			<blockquote class="rmgr-review__text"><p><?php echo nl2br( esc_html( $r['text'] ) ); ?></p></blockquote>
			<?php if ( ! empty( $r['reply']['text'] ) && self::$replies ) : ?>
				<div class="rmgr-reply"><strong><?php esc_html_e( 'Owner\'s reply', 'rm-local-reviews-for-google' ); ?></strong><?php echo nl2br( esc_html( $r['reply']['text'] ) ); ?></div>
			<?php endif; ?>
			<figcaption class="rmgr-review__author">
				<?php echo wp_kses( self::avatar( $r, $show_photo ), self::allowed_html() ); ?>
				<span><strong><?php echo wp_kses( $author, self::allowed_html() ); ?></strong>
				<span class="rmgr-review__date"><?php echo esc_html( $date ); ?></span></span>
			</figcaption>
		</<?php echo tag_escape( $tag ); ?>>
		<?php
	}

	private static function facebook_f() {
		return '<svg class="rmgr-g" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="12" fill="#1877F2"/><path fill="#fff" d="M13.4 19.5v-6.3h2.1l.3-2.5h-2.4V9.2c0-.7.2-1.2 1.2-1.2h1.3V5.8c-.2 0-1-.1-1.9-.1-1.9 0-3.2 1.2-3.2 3.3v1.8H8.7v2.5h2.1v6.3z"/></svg>';
	}

	/** Etykieta źródła opinii z ikoną. */
	private static function source_label( array $r ) {
		$src = isset( $r['source'] ) ? $r['source'] : 'google';
		if ( 'google' === $src ) {
			return self::google_g() . esc_html__( 'Google review', 'rm-local-reviews-for-google' );
		}
		if ( 'facebook' === $src ) {
			return self::facebook_f() . esc_html__( 'Facebook review', 'rm-local-reviews-for-google' );
		}
		if ( 'email' === $src ) {
			return esc_html__( 'Review sent by e-mail', 'rm-local-reviews-for-google' );
		}
		$names = RMGR_Plugin::manual_sources();
		if ( 'other' === $src && ! empty( $r['source_name'] ) ) {
			/* translators: %s: source name */
			return esc_html( sprintf( __( 'Review from: %s', 'rm-local-reviews-for-google' ), $r['source_name'] ) );
		}
		if ( 'other' === $src || empty( $names[ $src ] ) ) {
			return esc_html__( 'Customer review', 'rm-local-reviews-for-google' );
		}
		/* translators: %s: source name, e.g. Booking.com */
		return esc_html( sprintf( __( 'Review from: %s', 'rm-local-reviews-for-google' ), $names[ $src ] ) );
	}

	private static function summary( array $place, $atts, $buttons = true ) {
		?>
		<div class="rmgr-summary">
			<span class="rmgr-summary__label"><span class="rmgr-gwrap"><?php echo wp_kses( self::google_g(), self::allowed_html() ); ?></span><?php echo esc_html( $atts['title'] ); ?></span>
			<strong class="rmgr-summary__rating"><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?></strong>
			<?php echo wp_kses( self::stars( $place['rating'] ), self::allowed_html() ); ?>
			<span class="rmgr-summary__count"><?php echo esc_html( self::count_label( $place['count'] ) ); ?><?php echo $place['name'] ? ' · ' . esc_html( $place['name'] ) : ''; ?></span>
			<?php if ( $buttons ) : ?>
				<div class="rmgr-summary__btns">
					<a class="rmgr-btn rmgr-btn--accent" href="<?php echo esc_url( $place['write_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'rm-local-reviews-for-google' ); ?></a>
					<a class="rmgr-btn rmgr-btn--light" href="<?php echo esc_url( $place['maps_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'All reviews on Google →', 'rm-local-reviews-for-google' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------- układy ---------- */

	private static function panel( array $place, array $reviews, $atts, $photos ) {
		echo '<div class="rmgr-panel">';
		self::summary( $place, $atts );
		echo '<div class="rmgr-slider" data-interval="' . ( $atts['_interval'] ? 7000 : 0 ) . '">';
		if ( empty( $reviews ) ) {
			echo '<p class="rmgr-none">' . esc_html__( 'No reviews to display.', 'rm-local-reviews-for-google' ) . '</p>';
		} else {
			echo '<div class="rmgr-slides" aria-live="polite">';
			foreach ( $reviews as $i => $r ) {
				self::review_card( $r, $photos, 'figure', 0 === $i ? array( 'data-i' => (int) $i ) : array( 'data-i' => (int) $i, 'hidden' => true ) );
			}
			echo '</div>';
			self::nav( count( $reviews ) );
		}
		echo '</div></div>';
	}

	/** Strzałki + kropki (do 10 opinii) albo licznik „3 / 12”. */
	private static function nav( $n, $dots = true ) {
		if ( $n < 2 ) {
			return;
		}
		$arrow = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="%s"/></svg>';
		echo '<div class="rmgr-nav">';
		echo '<button type="button" class="rmgr-nav__btn" data-dir="-1" aria-label="' . esc_attr__( 'Previous review', 'rm-local-reviews-for-google' ) . '">' . wp_kses( sprintf( $arrow, 'm15 18-6-6 6-6' ), self::allowed_html() ) . '</button>';
		if ( $dots && $n <= 10 ) {
			echo '<span class="rmgr-dots">';
			for ( $i = 0; $i < $n; $i++ ) {
				/* translators: %d: review number */
				printf( '<button type="button" class="rmgr-dot" data-go="%1$d" aria-label="%2$s"%3$s></button>', (int) $i, esc_attr( sprintf( __( 'Review %d', 'rm-local-reviews-for-google' ), $i + 1 ) ), 0 === $i ? ' aria-current="true"' : '' );
			}
			echo '</span>';
		} elseif ( $dots ) {
			printf( '<span class="rmgr-counter" aria-hidden="true"><span class="rmgr-counter__i">1</span> / %d</span>', (int) $n );
		}
		echo '<button type="button" class="rmgr-nav__btn" data-dir="1" aria-label="' . esc_attr__( 'Next review', 'rm-local-reviews-for-google' ) . '">' . wp_kses( sprintf( $arrow, 'm9 6 6 6-6 6' ), self::allowed_html() ) . '</button>';
		echo '</div>';
	}

	/** Nagłówek nad kartami: G, ocena, gwiazdki, liczba opinii, przycisk. */
	private static function head( array $place ) {
		?>
		<div class="rmgr-grid-head">
			<span class="rmgr-gwrap"><?php echo wp_kses( self::google_g(), self::allowed_html() ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?></strong>
			<?php echo wp_kses( self::stars( $place['rating'] ), self::allowed_html() ); ?>
			<span><?php echo esc_html( self::count_label( $place['count'] ) ); ?></span>
			<a class="rmgr-btn rmgr-btn--accent" href="<?php echo esc_url( $place['write_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'rm-local-reviews-for-google' ); ?></a>
		</div>
		<?php
	}

	private static function more_link( array $place ) {
		?>
		<p class="rmgr-more"><a href="<?php echo esc_url( $place['maps_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'All reviews on Google →', 'rm-local-reviews-for-google' ); ?></a></p>
		<?php
	}

	/** Siatka, mozaika i lista – te same karty, inny układ (CSS). */
	private static function cards( $layout, array $place, array $reviews, $atts, $photos ) {
		self::head( $place );
		echo '<div class="rmgr-grid rmgr-cards rmgr-cards--' . esc_attr( $layout ) . '">';
		foreach ( $reviews as $r ) {
			self::review_card( $r, $photos, 'figure' );
		}
		echo '</div>';
		self::more_link( $place );
	}

	/** Karuzela: kilka kart obok siebie, przewijanie strzałkami lub palcem. */
	private static function carousel( array $place, array $reviews, $atts, $photos ) {
		self::head( $place );
		echo '<div class="rmgr-carousel">';
		echo '<div class="rmgr-track" tabindex="0" aria-label="' . esc_attr__( 'Customer reviews', 'rm-local-reviews-for-google' ) . '">';
		foreach ( $reviews as $r ) {
			self::review_card( $r, $photos, 'figure' );
		}
		echo '</div>';
		self::nav( count( $reviews ), false );
		echo '</div>';
		self::more_link( $place );
	}

	/** Cytat: jedna duża opinia na środku, przewijana. */
	private static function quote( array $place, array $reviews, $atts, $photos ) {
		?>
		<div class="rmgr-quote">
			<div class="rmgr-quote__head">
				<span class="rmgr-gwrap"><?php echo wp_kses( self::google_g(), self::allowed_html() ); ?></span>
				<span><strong><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?></strong> <?php echo wp_kses( self::stars( $place['rating'] ), self::allowed_html() ); ?></span>
				<span class="rmgr-quote__count"><?php echo esc_html( $atts['title'] . ' · ' . self::count_label( $place['count'] ) ); ?></span>
			</div>
			<div class="rmgr-slider" data-interval="<?php echo $atts['_interval'] ? 8000 : 0; ?>">
				<?php if ( empty( $reviews ) ) : ?>
					<p class="rmgr-none"><?php esc_html_e( 'No reviews to display.', 'rm-local-reviews-for-google' ); ?></p>
				<?php else : ?>
					<div class="rmgr-slides" aria-live="polite">
						<?php
						foreach ( $reviews as $i => $r ) {
							self::review_card( $r, $photos, 'figure', 0 === $i ? array( 'data-i' => (int) $i ) : array( 'data-i' => (int) $i, 'hidden' => true ) );
						}
						?>
					</div>
					<?php self::nav( count( $reviews ) ); ?>
				<?php endif; ?>
			</div>
			<a class="rmgr-btn rmgr-btn--accent" href="<?php echo esc_url( $place['write_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'rm-local-reviews-for-google' ); ?></a>
		</div>
		<?php
	}

	/** Pływająca plakietka w rogu strony; kliknięcie otwiera listę opinii. */
	private static function floating( array $place, array $reviews, $atts, $photos ) {
		$pid = self::$uid . '-pop';
		?>
		<button type="button" class="rmgr-badge rmgr-fab" aria-expanded="false" aria-controls="<?php echo esc_attr( $pid ); ?>">
			<span class="rmgr-gwrap"><?php echo wp_kses( self::google_g(), self::allowed_html() ); ?></span>
			<span class="rmgr-badge__body">
				<span class="rmgr-badge__top"><strong><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?></strong> <?php echo wp_kses( self::stars( $place['rating'], false ), self::allowed_html() ); ?></span>
				<span class="rmgr-badge__count"><?php echo esc_html( self::count_label( $place['count'] ) ); ?> <?php esc_html_e( 'on Google', 'rm-local-reviews-for-google' ); ?></span>
			</span>
		</button>
		<div class="rmgr-pop" id="<?php echo esc_attr( $pid ); ?>" role="dialog" aria-label="<?php echo esc_attr( $atts['title'] ); ?>" hidden>
			<div class="rmgr-pop__head">
				<span class="rmgr-gwrap"><?php echo wp_kses( self::google_g(), self::allowed_html() ); ?></span>
				<span><strong><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?></strong> <?php echo wp_kses( self::stars( $place['rating'] ), self::allowed_html() ); ?><br><small><?php echo esc_html( self::count_label( $place['count'] ) . ( $place['name'] ? ' · ' . $place['name'] : '' ) ); ?></small></span>
				<button type="button" class="rmgr-pop__close" aria-label="<?php esc_attr_e( 'Close', 'rm-local-reviews-for-google' ); ?>">×</button>
			</div>
			<div class="rmgr-pop__list">
				<?php
				foreach ( $reviews as $r ) {
					self::review_card( $r, $photos, 'figure' );
				}
				?>
			</div>
			<div class="rmgr-pop__foot">
				<a class="rmgr-btn rmgr-btn--accent" href="<?php echo esc_url( $place['write_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'rm-local-reviews-for-google' ); ?></a>
				<a class="rmgr-more-link" href="<?php echo esc_url( $place['maps_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'All reviews on Google →', 'rm-local-reviews-for-google' ); ?></a>
			</div>
		</div>
		<?php
	}

	private static function badge( array $place, $atts ) {
		?>
		<a class="rmgr-badge" href="<?php echo esc_url( $place['maps_url'] ); ?>" target="_blank" rel="noopener">
			<span class="rmgr-gwrap"><?php echo wp_kses( self::google_g(), self::allowed_html() ); ?></span>
			<span class="rmgr-badge__body">
				<span class="rmgr-badge__top"><strong><?php echo esc_html( number_format_i18n( (float) $place['rating'], 1 ) ); ?></strong> <?php echo wp_kses( self::stars( $place['rating'] ), self::allowed_html() ); ?></span>
				<span class="rmgr-badge__count"><?php echo esc_html( self::count_label( $place['count'] ) ); ?> <?php esc_html_e( 'on Google', 'rm-local-reviews-for-google' ); ?></span>
			</span>
		</a>
		<?php
	}
}
