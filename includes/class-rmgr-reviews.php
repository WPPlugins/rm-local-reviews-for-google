<?php
defined( 'ABSPATH' ) || exit;

/**
 * Zakładka „Opinie” (specyfikacja rozdz. 12–14):
 * O01 lista z wyszukiwaniem, filtrami, sortowaniem, stronicowaniem i działaniami zbiorczymi,
 * O02 szczegóły opinii z lokalnym szkicem odpowiedzi i publikacją w Google (Pro),
 * O03 dodawanie i edycja opinii ręcznych.
 * Nic tutaj nie zmienia opinii w Google poza jawnie kliknięciem „Opublikuj / Zaktualizuj / Usuń odpowiedź”.
 */
class RMGR_Reviews {

	const OPT_DRAFTS = 'rmgr_reply_drafts';
	const MAX_REPLY  = 4096; // Limit egzekwowany przez serwer RM Connect (Business Profile API).
	const MAX_MANUAL = 500;  // Najwięcej opinii dodanych ręcznie (ochrona bazy).
	const MAX_DRAFTS = 200;

	public static function init() {
		add_action( 'admin_post_rmgr_bulk', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_rmgr_visibility', array( __CLASS__, 'handle_visibility' ) );
		add_action( 'admin_post_rmgr_manual_save', array( __CLASS__, 'handle_manual_save' ) );
		add_action( 'admin_post_rmgr_manual_remove', array( __CLASS__, 'handle_manual_remove' ) );
		add_action( 'admin_post_rmgr_reply_submit', array( __CLASS__, 'handle_reply' ) );
	}

	/* ---------- dane ---------- */

	/** Wszystkie opinie aktywnej firmy: z Google i ręczne (ręczne bez przypisania traktujemy jako bieżącej firmy). */
	public static function all() {
		$data = RMGR_Plugin::data();
		$list = array();
		foreach ( (array) $data['reviews'] as $r ) {
			$r['source'] = 'google';
			$list[]      = $r;
		}
		foreach ( RMGR_Plugin::manual_reviews( false ) as $m ) {
			$list[] = $m;
		}
		return $list;
	}

	public static function find( $id ) {
		foreach ( self::all() as $r ) {
			if ( (string) $r['id'] === (string) $id ) {
				return $r;
			}
		}
		return null;
	}

	/** Status wyświetlania w domyślnym widżecie (rozdz. 12): hidden | filtered | limit | visible. */
	public static function statuses() {
		$s       = RMGR_Plugin::settings();
		$hidden  = array_flip( (array) $s['hidden'] );
		$limit   = RMGR_Render::global_limit();
		$visible = array();
		foreach ( RMGR_Plugin::reviews() as $r ) {
			$visible[] = $r['id'];
		}
		$in_widget = array_flip( array_slice( $visible, 0, $limit ) );
		$all_vis   = array_flip( $visible );
		$out       = array();
		foreach ( self::all() as $r ) {
			if ( isset( $hidden[ $r['id'] ] ) ) {
				$out[ $r['id'] ] = 'hidden';
			} elseif ( ! isset( $all_vis[ $r['id'] ] ) ) {
				$out[ $r['id'] ] = 'filtered';
			} elseif ( ! isset( $in_widget[ $r['id'] ] ) ) {
				$out[ $r['id'] ] = 'limit';
			} else {
				$out[ $r['id'] ] = 'visible';
			}
		}
		return $out;
	}

	private static function status_label( $st ) {
		$map = array(
			'hidden'   => __( 'Hidden manually', 'rm-local-reviews-for-google' ),
			'filtered' => __( 'Skipped by filter', 'rm-local-reviews-for-google' ),
			'limit'    => __( 'Beyond widget limit', 'rm-local-reviews-for-google' ),
			'visible'  => __( 'Visible in the default widget', 'rm-local-reviews-for-google' ),
		);
		return $map[ $st ] ?? '';
	}

	public static function drafts() {
		$d = get_option( self::OPT_DRAFTS, array() );
		return is_array( $d ) ? $d : array();
	}

	/** Stan odpowiedzi: na = nie dotyczy (ręczna / Free), none, draft, published. */
	public static function reply_state( array $r, array $drafts ) {
		if ( ! empty( $r['manual'] ) ) {
			return 'na';
		}
		if ( ! empty( $r['reply']['text'] ) ) {
			return isset( $drafts[ $r['id'] ] ) ? 'published_draft' : 'published';
		}
		if ( isset( $drafts[ $r['id'] ] ) ) {
			return 'draft';
		}
		return 'pro' === RMGR_Plugin::data()['tier'] ? 'none' : 'unknown';
	}

	private static function reply_label( $st ) {
		$map = array(
			'na'              => __( 'not applicable', 'rm-local-reviews-for-google' ),
			'none'            => __( 'No reply', 'rm-local-reviews-for-google' ),
			'draft'           => __( 'Local draft', 'rm-local-reviews-for-google' ),
			'published'       => __( 'Replied', 'rm-local-reviews-for-google' ),
			'published_draft' => __( 'Replied · draft change', 'rm-local-reviews-for-google' ),
			'unknown'         => __( 'Available in Pro', 'rm-local-reviews-for-google' ),
		);
		return $map[ $st ] ?? '';
	}

	public static function can_reply( array $r ) {
		return empty( $r['manual'] ) && ! empty( $r['gbp_name'] ) && 'pro' === RMGR_Plugin::data()['tier'] && RMGR_Connect::is_connected() && has_filter( 'rmgr_reply_publish' );
	}

	/* ---------- filtry listy ---------- */

	private static function query() {
		$g = wp_unslash( $_GET ); // phpcs:ignore
		$q = array(
			's'      => isset( $g['s'] ) ? sanitize_text_field( $g['s'] ) : '',
			'zrodlo' => isset( $g['zrodlo'] ) && in_array( $g['zrodlo'], array( 'google', 'manual' ), true ) ? $g['zrodlo'] : '',
			'ocena'  => isset( $g['ocena'] ) && in_array( (string) $g['ocena'], array( '1', '2', '3', '4', '5', 'low' ), true ) ? (string) $g['ocena'] : '',
			'widok'  => isset( $g['widok'] ) && in_array( $g['widok'], array( 'noreply', 'visible', 'hidden' ), true ) ? $g['widok'] : '',
			'sort'   => isset( $g['sort'] ) && in_array( $g['sort'], array( 'new', 'old', 'best', 'worst' ), true ) ? $g['sort'] : 'new',
			'per'    => isset( $g['per'] ) && in_array( (int) $g['per'], array( 10, 20, 50 ), true ) ? (int) $g['per'] : 20,
			'str'    => isset( $g['str'] ) ? max( 1, (int) $g['str'] ) : 1,
		);
		return $q;
	}

	private static function list_url( array $q, array $change = array() ) {
		$q    = array_merge( $q, $change );
		$args = array();
		foreach ( $q as $k => $v ) {
			if ( '' !== (string) $v && ! ( 'sort' === $k && 'new' === $v ) && ! ( 'per' === $k && 20 === (int) $v ) && ! ( 'str' === $k && 1 === (int) $v ) ) {
				$args[ $k ] = $v;
			}
		}
		return RMGR_App::url( 'reviews', $args );
	}

	private static function apply_filters_list( array $list, array $q, array $st, array $drafts ) {
		$out = array();
		$s   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q['s'] ) : strtolower( $q['s'] );
		foreach ( $list as $r ) {
			if ( '' !== $s ) {
				$hay = $r['author'] . ' ' . $r['text'] . ' ' . ( $r['reply']['text'] ?? '' );
				$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
				if ( false === strpos( $hay, $s ) ) {
					continue;
				}
			}
			$manual = ! empty( $r['manual'] );
			if ( 'google' === $q['zrodlo'] && $manual ) {
				continue;
			}
			if ( 'manual' === $q['zrodlo'] && ! $manual ) {
				continue;
			}
			if ( 'low' === $q['ocena'] && ( (int) $r['rating'] > 3 || (int) $r['rating'] < 1 ) ) {
				continue;
			}
			if ( in_array( $q['ocena'], array( '1', '2', '3', '4', '5' ), true ) && (int) $r['rating'] !== (int) $q['ocena'] ) {
				continue;
			}
			$rs = self::reply_state( $r, $drafts );
			if ( 'noreply' === $q['widok'] && ! in_array( $rs, array( 'none', 'draft' ), true ) ) {
				continue; // Tylko opinie Google, dla których odpowiedź jest obsługiwana.
			}
			if ( 'visible' === $q['widok'] && 'visible' !== ( $st[ $r['id'] ] ?? '' ) ) {
				continue;
			}
			if ( 'hidden' === $q['widok'] && 'hidden' !== ( $st[ $r['id'] ] ?? '' ) ) {
				continue;
			}
			$out[] = $r;
		}
		usort(
			$out,
			static function ( $a, $b ) use ( $q ) {
				switch ( $q['sort'] ) {
					case 'old':
						return (int) $a['time'] <=> (int) $b['time'];
					case 'best':
						return array( (int) $b['rating'], (int) $b['time'] ) <=> array( (int) $a['rating'], (int) $a['time'] );
					case 'worst':
						return array( (int) $a['rating'], -(int) $a['time'] ) <=> array( (int) $b['rating'], -(int) $b['time'] );
					default:
						return (int) $b['time'] <=> (int) $a['time'];
				}
			}
		);
		return $out;
	}

	/* ---------- widok ---------- */

	public static function render() {
		$g = wp_unslash( $_GET ); // phpcs:ignore
		if ( ! empty( $g['reczna'] ) ) {
			self::render_manual_form( sanitize_key( $g['reczna'] ) );
			return;
		}
		if ( ! empty( $g['opinia'] ) ) {
			$r = self::find( sanitize_key( $g['opinia'] ) );
			if ( $r ) {
				self::render_detail( $r );
				return;
			}
			echo '<p class="rmgr-alert rmgr-alert--error">' . esc_html__( 'This review was not found – it may have disappeared from Google or the business profile was changed.', 'rm-local-reviews-for-google' ) . '</p>';
		}
		self::render_list();
	}

	private static function stars( $n ) {
		$n = (int) $n;
		if ( $n < 1 ) {
			return '';
		}
		return '<span class="rmgr-stars" role="img" aria-label="' . esc_attr( sprintf( /* translators: %d: rating */ __( 'Rated %d out of 5', 'rm-local-reviews-for-google' ), $n ) ) . '">' . str_repeat( '★', $n ) . str_repeat( '☆', 5 - $n ) . '</span>';
	}

	private static function source_name( array $r ) {
		if ( empty( $r['manual'] ) ) {
			return 'Google';
		}
		if ( 'other' === $r['source'] && ! empty( $r['source_name'] ) ) {
			return $r['source_name'];
		}
		$names = RMGR_Plugin::manual_sources();
		return $names[ $r['source'] ] ?? __( 'Other', 'rm-local-reviews-for-google' );
	}

	private static function date( array $r ) {
		return $r['time'] ? wp_date( get_option( 'date_format' ), (int) $r['time'] ) : ( $r['relative'] ?? '' );
	}

	/** Zdjęcie autora; gdy go brak lub się nie wczyta – inicjał (rozdz. 12). */
	private static function avatar( array $r ) {
		$i  = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $r['author'], 0, 1 ) ) : strtoupper( substr( $r['author'], 0, 1 ) );
		$ph = RMGR_Photos::url( $r );
		$img = $ph ? '<img src="' . esc_url( $ph ) . '" alt="" width="36" height="36" referrerpolicy="no-referrer" loading="lazy">' : '';
		return '<span class="rmgr-av rmgr-av--i" aria-hidden="true">' . esc_html( $i ) . $img . '</span>';
	}

	private static function render_list() {
		$q      = self::query();
		$st     = self::statuses();
		$drafts = self::drafts();
		$all    = self::all();
		$list   = self::apply_filters_list( $all, $q, $st, $drafts );
		$total  = count( $list );
		$pages  = max( 1, (int) ceil( $total / $q['per'] ) );
		$q['str'] = min( $q['str'], $pages );
		$rows   = array_slice( $list, ( $q['str'] - 1 ) * $q['per'], $q['per'] );
		$data   = RMGR_Plugin::data();
		$chips  = array(
			''        => __( 'All', 'rm-local-reviews-for-google' ),
			'noreply' => __( 'Unanswered', 'rm-local-reviews-for-google' ),
			'visible' => __( 'Visible', 'rm-local-reviews-for-google' ),
			'hidden'  => __( 'Hidden', 'rm-local-reviews-for-google' ),
		);
		$active_filters = '' !== $q['s'] || '' !== $q['zrodlo'] || '' !== $q['ocena'] || '' !== $q['widok'];
		?>
		<div class="rmgr-listhead">
			<div class="rmgr-chips" role="group" aria-label="<?php esc_attr_e( 'Quick filters', 'rm-local-reviews-for-google' ); ?>">
				<?php foreach ( $chips as $k => $label ) : ?>
					<a class="rmgr-chip<?php echo $q['widok'] === $k ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::list_url( $q, array( 'widok' => $k, 'str' => 1 ) ) ); ?>" <?php echo $q['widok'] === $k ? 'aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( RMGR_App::url( 'reviews', array( 'reczna' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add review manually', 'rm-local-reviews-for-google' ); ?></a>
		</div>

		<form method="get" class="rmgr-card rmgr-filters" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( RMGR_App::slug( 'reviews' ) ); ?>">
			<?php if ( $q['widok'] ) : ?><input type="hidden" name="widok" value="<?php echo esc_attr( $q['widok'] ); ?>"><?php endif; ?>
			<p><label for="rmgr-f-s"><?php esc_html_e( 'Search author or text', 'rm-local-reviews-for-google' ); ?></label><input type="search" id="rmgr-f-s" name="s" value="<?php echo esc_attr( $q['s'] ); ?>"></p>
			<p><label for="rmgr-f-src"><?php esc_html_e( 'Source', 'rm-local-reviews-for-google' ); ?></label><select id="rmgr-f-src" name="zrodlo"><option value=""><?php esc_html_e( 'All', 'rm-local-reviews-for-google' ); ?></option><option value="google" <?php selected( $q['zrodlo'], 'google' ); ?>>Google</option><option value="manual" <?php selected( $q['zrodlo'], 'manual' ); ?>><?php esc_html_e( 'Added manually', 'rm-local-reviews-for-google' ); ?></option></select></p>
			<p><label for="rmgr-f-r"><?php esc_html_e( 'Rating', 'rm-local-reviews-for-google' ); ?></label><select id="rmgr-f-r" name="ocena"><option value=""><?php esc_html_e( 'Any', 'rm-local-reviews-for-google' ); ?></option><option value="low" <?php selected( $q['ocena'], 'low' ); ?>><?php esc_html_e( '3★ and below', 'rm-local-reviews-for-google' ); ?></option><?php for ( $i = 5; $i >= 1; $i-- ) : ?><option value="<?php echo (int) $i; ?>" <?php selected( $q['ocena'], (string) $i ); ?>><?php echo esc_html( str_repeat( '★', $i ) ); ?></option><?php endfor; ?></select></p>
			<p><label for="rmgr-f-sort"><?php esc_html_e( 'Sort', 'rm-local-reviews-for-google' ); ?></label><select id="rmgr-f-sort" name="sort"><option value="new" <?php selected( $q['sort'], 'new' ); ?>><?php esc_html_e( 'Newest', 'rm-local-reviews-for-google' ); ?></option><option value="old" <?php selected( $q['sort'], 'old' ); ?>><?php esc_html_e( 'Oldest', 'rm-local-reviews-for-google' ); ?></option><option value="best" <?php selected( $q['sort'], 'best' ); ?>><?php esc_html_e( 'Highest rating', 'rm-local-reviews-for-google' ); ?></option><option value="worst" <?php selected( $q['sort'], 'worst' ); ?>><?php esc_html_e( 'Lowest rating', 'rm-local-reviews-for-google' ); ?></option></select></p>
			<p><label for="rmgr-f-per"><?php esc_html_e( 'On the site', 'rm-local-reviews-for-google' ); ?></label><select id="rmgr-f-per" name="per"><?php foreach ( array( 10, 20, 50 ) as $n ) : ?><option value="<?php echo (int) $n; ?>" <?php selected( $q['per'], $n ); ?>><?php echo (int) $n; ?></option><?php endforeach; ?></select></p>
			<p class="rmgr-filters__btns"><button type="submit" class="button"><?php esc_html_e( 'Filter', 'rm-local-reviews-for-google' ); ?></button>
			<?php if ( $active_filters ) : ?><a class="button-link" href="<?php echo esc_url( RMGR_App::url( 'reviews' ) ); ?>"><?php esc_html_e( 'Clear filters', 'rm-local-reviews-for-google' ); ?></a><?php endif; ?></p>
		</form>

		<?php if ( ! $all ) : ?>
			<section class="rmgr-card rmgr-empty">
				<h2 class="rmgr-card__title"><?php esc_html_e( 'No reviews fetched yet', 'rm-local-reviews-for-google' ); ?></h2>
				<p><?php echo RMGR_Connect::is_connected() ? esc_html__( 'Click “Fetch reviews now” or check the selected business profile in Settings.', 'rm-local-reviews-for-google' ) : esc_html__( 'Connect your Google account to fetch reviews.', 'rm-local-reviews-for-google' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( RMGR_App::url( 'settings' ) ); ?>"><?php esc_html_e( 'Check connection', 'rm-local-reviews-for-google' ); ?></a></p>
			</section>
			<?php
			return;
		endif;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rmgr-card rmgr-listcard" data-rmgr-busy-form>
			<input type="hidden" name="action" value="rmgr_bulk">
			<input type="hidden" name="back" value="<?php echo esc_attr( self::list_url( $q ) ); ?>">
			<?php wp_nonce_field( 'rmgr_bulk' ); ?>
			<div class="rmgr-bulk">
				<label class="screen-reader-text" for="rmgr-bulk-do"><?php esc_html_e( 'Bulk action', 'rm-local-reviews-for-google' ); ?></label>
				<select id="rmgr-bulk-do" name="do"><option value=""><?php esc_html_e( 'Bulk actions', 'rm-local-reviews-for-google' ); ?></option><option value="show"><?php esc_html_e( 'Show on site', 'rm-local-reviews-for-google' ); ?></option><option value="hide"><?php esc_html_e( 'Hide on site', 'rm-local-reviews-for-google' ); ?></option></select>
				<button type="submit" class="button" data-busy-label="<?php esc_attr_e( 'Saving…', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Apply', 'rm-local-reviews-for-google' ); ?></button>
				<span class="rmgr-muted rmgr-bulk__info" aria-live="polite"></span>
				<span class="rmgr-muted rmgr-count"><?php /* translators: 1: number shown, 2: total */ echo esc_html( sprintf( __( 'Results: %1$d of %2$d', 'rm-local-reviews-for-google' ), $total, count( $all ) ) ); ?></span>
			</div>
			<?php if ( ! $rows ) : ?>
				<div class="rmgr-empty"><p><strong><?php esc_html_e( 'No review matches the filters.', 'rm-local-reviews-for-google' ); ?></strong></p><p><a class="button" href="<?php echo esc_url( RMGR_App::url( 'reviews' ) ); ?>"><?php esc_html_e( 'Clear filters', 'rm-local-reviews-for-google' ); ?></a></p></div>
			<?php else : ?>
				<table class="widefat rmgr-rtable">
					<thead><tr>
						<td class="check-column"><label class="screen-reader-text" for="rmgr-all"><?php esc_html_e( 'Select all on this page', 'rm-local-reviews-for-google' ); ?></label><input type="checkbox" id="rmgr-all" data-rmgr-checkall></td>
						<th scope="col"><?php esc_html_e( 'Author and date', 'rm-local-reviews-for-google' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Rating and text', 'rm-local-reviews-for-google' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Source', 'rm-local-reviews-for-google' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reply', 'rm-local-reviews-for-google' ); ?></th>
						<th scope="col"><?php esc_html_e( 'On the site', 'rm-local-reviews-for-google' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'rm-local-reviews-for-google' ); ?></span></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<?php
						$sts  = $st[ $r['id'] ] ?? 'filtered';
						$rs   = self::reply_state( $r, $drafts );
						$det  = RMGR_App::url( 'reviews', array( 'opinia' => $r['id'] ) );
						$vis  = wp_nonce_url( add_query_arg( array( 'action' => 'rmgr_visibility', 'review' => $r['id'], 'back' => rawurlencode( self::list_url( $q ) ) ), admin_url( 'admin-post.php' ) ), 'rmgr_visibility' );
						?>
						<tr class="is-<?php echo esc_attr( $sts ); ?>">
							<th scope="row" class="check-column"><label class="screen-reader-text" for="rmgr-c-<?php echo esc_attr( $r['id'] ); ?>"><?php echo esc_html( $r['author'] ); ?></label><input type="checkbox" id="rmgr-c-<?php echo esc_attr( $r['id'] ); ?>" name="ids[]" value="<?php echo esc_attr( $r['id'] ); ?>"></th>
							<td data-label="<?php esc_attr_e( 'Author', 'rm-local-reviews-for-google' ); ?>"><div class="rmgr-who"><?php echo wp_kses( self::avatar( $r ), RMGR_Render::allowed_html() ); ?><span><a href="<?php echo esc_url( $det ); ?>"><strong><?php echo esc_html( $r['author'] ); ?></strong></a><br><small class="rmgr-muted"><?php echo esc_html( self::date( $r ) ); ?></small></span></div></td>
							<td data-label="<?php esc_attr_e( 'Text', 'rm-local-reviews-for-google' ); ?>"><?php echo wp_kses( self::stars( $r['rating'] ), RMGR_Render::allowed_html() ); ?>
								<p class="rmgr-excerpt"><?php echo '' !== trim( $r['text'] ) ? esc_html( wp_trim_words( $r['text'], 24 ) ) : '<em class="rmgr-muted">' . esc_html__( 'Rating without a comment', 'rm-local-reviews-for-google' ) . '</em>'; ?></p></td>
							<td data-label="<?php esc_attr_e( 'Source', 'rm-local-reviews-for-google' ); ?>"><?php echo esc_html( self::source_name( $r ) ); ?><?php if ( ! empty( $r['manual'] ) ) : ?><br><small class="rmgr-muted"><?php esc_html_e( 'added manually', 'rm-local-reviews-for-google' ); ?></small><?php endif; ?></td>
							<td data-label="<?php esc_attr_e( 'Reply', 'rm-local-reviews-for-google' ); ?>"><span class="rmgr-st rmgr-st--<?php echo esc_attr( $rs ); ?>"><?php echo esc_html( self::reply_label( $rs ) ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'On the site', 'rm-local-reviews-for-google' ); ?>"><span class="rmgr-st rmgr-st--<?php echo esc_attr( $sts ); ?>"><?php echo esc_html( self::status_label( $sts ) ); ?></span></td>
							<td class="rmgr-actions">
								<a class="button button-small" href="<?php echo esc_url( $det ); ?>"><?php echo self::can_reply( $r ) ? esc_html__( 'Reply', 'rm-local-reviews-for-google' ) : esc_html__( 'Details', 'rm-local-reviews-for-google' ); ?></a>
								<a class="button button-small" href="<?php echo esc_url( $vis ); ?>"><?php echo 'hidden' === $sts ? esc_html__( 'Show', 'rm-local-reviews-for-google' ) : esc_html__( 'Hide', 'rm-local-reviews-for-google' ); ?></a>
								<?php if ( ! empty( $r['manual'] ) ) : ?>
									<a class="button button-small" href="<?php echo esc_url( RMGR_App::url( 'reviews', array( 'reczna' => $r['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'rm-local-reviews-for-google' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $pages > 1 ) : ?>
					<nav class="rmgr-pager" aria-label="<?php esc_attr_e( 'Results pages', 'rm-local-reviews-for-google' ); ?>">
						<?php if ( $q['str'] > 1 ) : ?><a class="button" href="<?php echo esc_url( self::list_url( $q, array( 'str' => $q['str'] - 1 ) ) ); ?>">‹ <?php esc_html_e( 'Previous', 'rm-local-reviews-for-google' ); ?></a><?php endif; ?>
						<span><?php /* translators: 1: page, 2: pages */ echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'rm-local-reviews-for-google' ), $q['str'], $pages ) ); ?></span>
						<?php if ( $q['str'] < $pages ) : ?><a class="button" href="<?php echo esc_url( self::list_url( $q, array( 'str' => $q['str'] + 1 ) ) ); ?>"><?php esc_html_e( 'Next', 'rm-local-reviews-for-google' ); ?> ›</a><?php endif; ?>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
		</form>
		<p class="rmgr-muted"><?php esc_html_e( 'Hiding and showing apply only to your site – reviews on Google stay unchanged.', 'rm-local-reviews-for-google' ); ?>
		<?php if ( 'pro' !== $data['tier'] ) : ?> <?php esc_html_e( 'Free version: 10 newest reviews, without owner replies.', 'rm-local-reviews-for-google' ); ?><?php endif; ?></p>
		<?php
	}

	/* ---------- O02 szczegóły ---------- */

	private static function render_detail( array $r ) {
		$st     = self::statuses()[ $r['id'] ] ?? 'filtered';
		$drafts = self::drafts();
		$draft  = $drafts[ $r['id'] ] ?? null;
		$data   = RMGR_Plugin::data();
		$s      = RMGR_Plugin::settings();
		$back   = self::safe_back( isset( $_GET['wroc'] ) ? wp_unslash( $_GET['wroc'] ) : '', RMGR_App::url( 'reviews' ) ); // phpcs:ignore -- tylko adresy panelu tej strony.
		$vis    = wp_nonce_url( add_query_arg( array( 'action' => 'rmgr_visibility', 'review' => $r['id'], 'back' => rawurlencode( RMGR_App::url( 'reviews', array( 'opinia' => $r['id'] ) ) ) ), admin_url( 'admin-post.php' ) ), 'rmgr_visibility' );
		$cur    = (string) ( $r['reply']['text'] ?? '' );
		$conf   = get_transient( 'rmgr_conflict_' . get_current_user_id() );
		if ( is_array( $conf ) && $conf['id'] === $r['id'] ) {
			delete_transient( 'rmgr_conflict_' . get_current_user_id() );
		} else {
			$conf = null;
		}
		?>
		<p><a href="<?php echo esc_url( $back ); ?>">‹ <?php esc_html_e( 'Back to list', 'rm-local-reviews-for-google' ); ?></a></p>
		<div class="rmgr-detail">
			<div>
				<section class="rmgr-card">
					<div class="rmgr-who rmgr-who--lg"><?php echo wp_kses( self::avatar( $r ), RMGR_Render::allowed_html() ); ?><span><strong><?php echo esc_html( $r['author'] ); ?></strong><br><span class="rmgr-muted"><?php echo esc_html( self::date( $r ) . ' · ' . self::source_name( $r ) ); ?></span></span></div>
					<p><?php echo wp_kses( self::stars( $r['rating'] ) ? self::stars( $r['rating'] ) : '<span class="rmgr-muted">' . esc_html__( 'No rating', 'rm-local-reviews-for-google' ) . '</span>', RMGR_Render::allowed_html() ); ?></p>
					<div class="rmgr-fulltext"><?php echo '' !== trim( $r['text'] ) ? wp_kses_post( wpautop( esc_html( $r['text'] ) ) ) : '<p class="rmgr-muted">' . esc_html__( 'Rating without a comment', 'rm-local-reviews-for-google' ) . '</p>'; ?></div>
					<?php if ( ! empty( $r['url'] ) ) : ?><p><a href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener"><?php echo empty( $r['manual'] ) ? esc_html__( 'View on Google', 'rm-local-reviews-for-google' ) : esc_html__( 'View original', 'rm-local-reviews-for-google' ); ?> ↗</a></p><?php endif; ?>
					<?php if ( '' !== $cur ) : ?>
						<div class="rmgr-ownerreply"><strong><?php esc_html_e( 'Owner reply (published on Google)', 'rm-local-reviews-for-google' ); ?></strong><?php echo wp_kses_post( wpautop( esc_html( $cur ) ) ); ?>
						<?php if ( ! empty( $r['reply']['time'] ) ) : ?><small class="rmgr-muted"><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $r['reply']['time'] ) ); ?></small><?php endif; ?></div>
					<?php endif; ?>
				</section>

				<?php if ( ! empty( $r['manual'] ) ) : ?>
					<section class="rmgr-card"><p class="rmgr-muted"><?php esc_html_e( 'This is a manually added review – it is not published on Google and does not change the Google rating.', 'rm-local-reviews-for-google' ); ?></p>
					<p><a class="button" href="<?php echo esc_url( RMGR_App::url( 'reviews', array( 'reczna' => $r['id'] ) ) ); ?>"><?php esc_html_e( 'Edit review', 'rm-local-reviews-for-google' ); ?></a></p></section>
				<?php elseif ( self::can_reply( $r ) ) : ?>
					<section class="rmgr-card" id="rmgr-odpowiedz">
						<h2 class="rmgr-card__title"><?php echo '' !== $cur ? esc_html__( 'Change reply', 'rm-local-reviews-for-google' ) : esc_html__( 'Reply to customer', 'rm-local-reviews-for-google' ); ?></h2>
						<?php if ( $conf ) : ?>
							<div class="rmgr-conflict" role="alert">
								<p><strong><?php esc_html_e( 'The reply on Google has changed since the form was opened.', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'Compare both versions. Your text is kept in the field below.', 'rm-local-reviews-for-google' ); ?></p>
								<div class="rmgr-conflict__cols"><div><h3><?php esc_html_e( 'Currently on Google', 'rm-local-reviews-for-google' ); ?></h3><p><?php echo nl2br( esc_html( $conf['remote'] ) ); ?></p></div><div><h3><?php esc_html_e( 'Your text', 'rm-local-reviews-for-google' ); ?></h3><p><?php echo nl2br( esc_html( $conf['text'] ) ); ?></p></div></div>
							</div>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-rmgr-busy-form data-rmgr-track>
							<input type="hidden" name="action" value="rmgr_reply_submit">
							<input type="hidden" name="review" value="<?php echo esc_attr( $r['id'] ); ?>">
							<input type="hidden" name="base" value="<?php echo esc_attr( $conf ? md5( $conf['remote'] ) : md5( $cur ) ); ?>">
							<?php wp_nonce_field( 'rmgr_reply_' . $r['id'] ); ?>
							<label for="rmgr-reply-text"><?php esc_html_e( 'Reply text', 'rm-local-reviews-for-google' ); ?></label>
							<textarea id="rmgr-reply-text" name="reply" rows="6" maxlength="<?php echo (int) self::MAX_REPLY; ?>" aria-describedby="rmgr-reply-help"><?php echo esc_textarea( $conf ? $conf['text'] : ( $draft['text'] ?? $cur ) ); ?></textarea>
							<p id="rmgr-reply-help" class="rmgr-muted"><?php esc_html_e( 'After you click “Publish”, the reply will be publicly visible on Google under this review.', 'rm-local-reviews-for-google' ); ?>
							<?php if ( $draft ) : ?> <?php /* translators: %s: date */ echo esc_html( sprintf( __( 'Draft saved: %s.', 'rm-local-reviews-for-google' ), wp_date( get_option( 'date_format' ) . ' H:i', (int) $draft['time'] ) ) ); ?><?php endif; ?></p>
							<div class="rmgr-btnrow">
								<button type="submit" class="button" name="do" value="draft"><?php esc_html_e( 'Save draft', 'rm-local-reviews-for-google' ); ?></button>
								<?php if ( $conf ) : ?>
									<button type="submit" class="button button-primary" name="do" value="force" data-busy-label="<?php esc_attr_e( 'Publishing…', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Knowingly replace the text on Google', 'rm-local-reviews-for-google' ); ?></button>
								<?php else : ?>
									<button type="submit" class="button button-primary" name="do" value="publish" data-busy-label="<?php esc_attr_e( 'Publishing…', 'rm-local-reviews-for-google' ); ?>"><?php echo '' !== $cur ? esc_html__( 'Update reply on Google', 'rm-local-reviews-for-google' ) : esc_html__( 'Publish reply on Google', 'rm-local-reviews-for-google' ); ?></button>
								<?php endif; ?>
								<?php if ( $draft ) : ?><button type="submit" class="button-link" name="do" value="discard"><?php esc_html_e( 'Delete draft', 'rm-local-reviews-for-google' ); ?></button><?php endif; ?>
								<?php if ( '' !== $cur ) : ?><button type="submit" class="button-link button-link-delete" name="do" value="delete" data-rmgr-danger data-rmgr-confirm-title="<?php esc_attr_e( 'Delete the reply from Google?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php esc_attr_e( 'The reply will be publicly removed from your Google business profile.', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Delete reply', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Delete reply from Google', 'rm-local-reviews-for-google' ); ?></button><?php endif; ?>
							</div>
						</form>
					</section>
				<?php else : ?>
					<section class="rmgr-card"><h2 class="rmgr-card__title"><?php esc_html_e( 'Owner\'s reply', 'rm-local-reviews-for-google' ); ?></h2>
					<?php if ( 'pro' !== $data['tier'] ) : ?>
						<p><?php esc_html_e( 'Replying to reviews from the WordPress dashboard is available in the Pro version. In the Free version, you reply in your Google Business Profile.', 'rm-local-reviews-for-google' ); ?></p>
						<p><a class="button" href="<?php echo esc_url( RMGR_Help::url( 'pro' ) ); ?>"><?php esc_html_e( 'What is the Pro version', 'rm-local-reviews-for-google' ); ?></a>
						<a class="button button-primary" href="https://plugins.redmustang.pl/rm-google-reviews/" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'rm-local-reviews-for-google' ); ?> →</a></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Replying is not available right now – check the Google connection in Settings.', 'rm-local-reviews-for-google' ); ?></p>
					<?php endif; ?></section>
				<?php endif; ?>
			</div>
			<aside class="rmgr-card rmgr-side">
				<h2 class="rmgr-card__title"><?php esc_html_e( 'Information', 'rm-local-reviews-for-google' ); ?></h2>
				<dl class="rmgr-facts rmgr-facts--col">
					<div><dt><?php esc_html_e( 'Business', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo esc_html( $s['gbp_location_meta']['title'] ?? '–' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Last fetch', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo $data['fetched_at'] ? esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $data['fetched_at'] ) ) : '–'; ?></dd></div>
					<div><dt><?php esc_html_e( 'Reply', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo esc_html( self::reply_label( self::reply_state( $r, $drafts ) ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'On the site', 'rm-local-reviews-for-google' ); ?></dt><dd><?php echo esc_html( self::status_label( $st ) ); ?></dd></div>
				</dl>
				<p><a class="button" href="<?php echo esc_url( $vis ); ?>"><?php echo 'hidden' === $st ? esc_html__( 'Show on site', 'rm-local-reviews-for-google' ) : esc_html__( 'Hide on site', 'rm-local-reviews-for-google' ); ?></a></p>
				<p class="rmgr-muted"><?php esc_html_e( 'Changing visibility does not remove the review from Google.', 'rm-local-reviews-for-google' ); ?></p>
			</aside>
		</div>
		<?php
	}

	/* ---------- O03 opinia ręczna ---------- */

	private static function render_manual_form( $id ) {
		$m       = 'new' === $id ? null : self::find( $id );
		$editing = $m && ! empty( $m['manual'] );
		$old     = get_transient( 'rmgr_manual_form_' . get_current_user_id() );
		delete_transient( 'rmgr_manual_form_' . get_current_user_id() );
		$errors  = is_array( $old ) ? (array) $old['errors'] : array();
		$v       = is_array( $old ) ? (array) $old['values'] : ( $editing ? $m : array() );
		$v       = wp_parse_args(
			$v,
			array(
				'author'      => '',
				'source'      => 'facebook',
				'source_name' => '',
				'rating'      => 5,
				'time'        => time(),
				'date'        => '',
				'text'        => '',
				'url'         => '',
				'photo'       => '',
				'visible'     => 1,
			)
		);
		if ( $editing && ! is_array( $old ) ) {
			$v['visible'] = in_array( $m['id'], (array) RMGR_Plugin::settings()['hidden'], true ) ? 0 : 1;
		}
		$date    = '' !== $v['date'] ? $v['date'] : wp_date( 'Y-m-d', (int) $v['time'] );
		$sources = RMGR_Plugin::manual_sources();
		$err     = static function ( $k ) use ( $errors ) {
			return isset( $errors[ $k ] ) ? '<span class="rmgr-field-err" id="rmgr-err-' . esc_attr( $k ) . '">' . esc_html( $errors[ $k ] ) . '</span>' : '';
		};
		$aria    = static function ( $k ) use ( $errors ) {
			return isset( $errors[ $k ] ) ? ' aria-invalid="true" aria-describedby="rmgr-err-' . esc_attr( $k ) . '"' : '';
		};
		?>
		<p><a href="<?php echo esc_url( RMGR_App::url( 'reviews', array( 'zrodlo' => 'manual' ) ) ); ?>">‹ <?php esc_html_e( 'Back to list', 'rm-local-reviews-for-google' ); ?></a></p>
		<?php if ( $errors ) : ?>
			<div class="rmgr-notice rmgr-notice--error" role="alert"><span class="rmgr-notice__icon" aria-hidden="true">!</span><p><?php esc_html_e( 'Correct the highlighted fields:', 'rm-local-reviews-for-google' ); ?> <?php foreach ( array_keys( $errors ) as $i => $k ) : ?><?php echo $i ? ', ' : ''; ?><a href="#rmgr-m-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $errors[ $k ] ); ?></a><?php endforeach; ?></p></div>
		<?php endif; ?>
		<div class="rmgr-detail">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rmgr-card rmgr-manualform" data-rmgr-track data-rmgr-busy-form>
				<h2 class="rmgr-card__title"><?php echo $editing ? esc_html__( 'Edit manually added review', 'rm-local-reviews-for-google' ) : esc_html__( 'Add review manually', 'rm-local-reviews-for-google' ); ?></h2>
				<p class="rmgr-muted"><?php esc_html_e( 'A review from Facebook, e-mail or another service. It is shown with a source label, does not go to Google and does not change the Google rating. Only add genuine reviews, with the author’s consent.', 'rm-local-reviews-for-google' ); ?></p>
				<input type="hidden" name="action" value="rmgr_manual_save">
				<input type="hidden" name="id" value="<?php echo esc_attr( $editing ? $m['id'] : '' ); ?>">
				<?php wp_nonce_field( 'rmgr_manual_save' ); ?>
				<p><label for="rmgr-m-author"><?php esc_html_e( 'Author', 'rm-local-reviews-for-google' ); ?> *</label><input type="text" id="rmgr-m-author" name="author" maxlength="120" value="<?php echo esc_attr( $v['author'] ); ?>" required<?php if ( isset( $errors['author'] ) ) : ?> aria-invalid=\"true\" aria-describedby=\"<?php echo esc_attr( 'rmgr-err-author' ); ?>\"<?php endif; ?>><?php echo wp_kses( $err( 'author' ), RMGR_Render::allowed_html() ); ?></p>
				<div class="rmgr-row2">
					<p><label for="rmgr-m-source"><?php esc_html_e( 'Source', 'rm-local-reviews-for-google' ); ?> *</label><select id="rmgr-m-source" name="source"><?php foreach ( $sources as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['source'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></p>
					<p class="rmgr-m-other" <?php echo 'other' === $v['source'] ? '' : 'hidden'; ?>><label for="rmgr-m-source_name"><?php esc_html_e( 'Source name', 'rm-local-reviews-for-google' ); ?> *</label><input type="text" id="rmgr-m-source_name" name="source_name" maxlength="60" value="<?php echo esc_attr( $v['source_name'] ); ?>"<?php if ( isset( $errors['source_name'] ) ) : ?> aria-invalid=\"true\" aria-describedby=\"<?php echo esc_attr( 'rmgr-err-source_name' ); ?>\"<?php endif; ?>><?php echo wp_kses( $err( 'source_name' ), RMGR_Render::allowed_html() ); ?></p>
				</div>
				<div class="rmgr-row2">
					<p><label for="rmgr-m-rating"><?php esc_html_e( 'Rating', 'rm-local-reviews-for-google' ); ?></label><select id="rmgr-m-rating" name="rating"><option value="0" <?php selected( (int) $v['rating'], 0 ); ?>><?php esc_html_e( 'No rating (the source has no stars)', 'rm-local-reviews-for-google' ); ?></option><?php for ( $i = 5; $i >= 1; $i-- ) : ?><option value="<?php echo (int) $i; ?>" <?php selected( (int) $v['rating'], $i ); ?>><?php echo esc_html( str_repeat( '★', $i ) . ' (' . $i . ')' ); ?></option><?php endfor; ?></select></p>
					<p><label for="rmgr-m-date"><?php esc_html_e( 'Date', 'rm-local-reviews-for-google' ); ?> *</label><input type="date" id="rmgr-m-date" name="date" value="<?php echo esc_attr( $date ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required<?php if ( isset( $errors['date'] ) ) : ?> aria-invalid=\"true\" aria-describedby=\"<?php echo esc_attr( 'rmgr-err-date' ); ?>\"<?php endif; ?>><?php echo wp_kses( $err( 'date' ), RMGR_Render::allowed_html() ); ?></p>
				</div>
				<p><label for="rmgr-m-text"><?php esc_html_e( 'Text', 'rm-local-reviews-for-google' ); ?> *</label><textarea id="rmgr-m-text" name="text" rows="6" maxlength="5000" required<?php if ( isset( $errors['text'] ) ) : ?> aria-invalid=\"true\" aria-describedby=\"<?php echo esc_attr( 'rmgr-err-text' ); ?>\"<?php endif; ?>><?php echo esc_textarea( $v['text'] ); ?></textarea><?php echo wp_kses( $err( 'text' ), RMGR_Render::allowed_html() ); ?></p>
				<p><label for="rmgr-m-url"><?php esc_html_e( 'Link to the original (optional)', 'rm-local-reviews-for-google' ); ?></label><input type="url" id="rmgr-m-url" name="url" value="<?php echo esc_attr( $v['url'] ); ?>" placeholder="https://"<?php if ( isset( $errors['url'] ) ) : ?> aria-invalid=\"true\" aria-describedby=\"<?php echo esc_attr( 'rmgr-err-url' ); ?>\"<?php endif; ?>><?php echo wp_kses( $err( 'url' ), RMGR_Render::allowed_html() ); ?></p>
				<p><label for="rmgr-m-photo"><?php esc_html_e( 'Reviewer photo (optional)', 'rm-local-reviews-for-google' ); ?></label><span class="rmgr-copy"><input type="url" id="rmgr-m-photo" name="photo" value="<?php echo esc_attr( $v['photo'] ); ?>" placeholder="https://"<?php if ( isset( $errors['photo'] ) ) : ?> aria-invalid=\"true\" aria-describedby=\"<?php echo esc_attr( 'rmgr-err-photo' ); ?>\"<?php endif; ?>> <button type="button" class="button" id="rmgr-m-photo-btn"><?php esc_html_e( 'Choose from library', 'rm-local-reviews-for-google' ); ?></button></span><?php echo wp_kses( $err( 'photo' ), RMGR_Render::allowed_html() ); ?></p>
				<p><label class="rmgr-switch"><input type="checkbox" name="visible" value="1" <?php checked( (int) $v['visible'], 1 ); ?>> <span><?php esc_html_e( 'Show on site', 'rm-local-reviews-for-google' ); ?></span></label></p>
				<div class="rmgr-savebar">
					<?php if ( $editing ) : ?>
						<a class="button-link button-link-delete" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'rmgr_manual_remove', 'review' => $m['id'] ), admin_url( 'admin-post.php' ) ), 'rmgr_manual_remove' ) ); ?>" data-rmgr-danger data-rmgr-confirm-title="<?php esc_attr_e( 'Delete this review?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php echo esc_attr( $m['author'] . ' · ' . self::source_name( $m ) . ' · “' . wp_trim_words( $m['text'], 10 ) . '”' ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Delete review', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Delete review', 'rm-local-reviews-for-google' ); ?></a>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( RMGR_App::url( 'reviews', array( 'zrodlo' => 'manual' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'rm-local-reviews-for-google' ); ?></a>
					<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Save changes', 'rm-local-reviews-for-google' ) : esc_html__( 'Add review', 'rm-local-reviews-for-google' ); ?></button>
				</div>
			</form>
			<aside class="rmgr-card rmgr-side">
				<h2 class="rmgr-card__title"><?php esc_html_e( 'Preview', 'rm-local-reviews-for-google' ); ?></h2>
				<div class="rmgr-mprev" id="rmgr-mprev" aria-live="polite">
					<div class="rmgr-mprev__top"><span class="rmgr-mprev__stars"></span><span class="rmgr-mprev__src"></span></div>
					<p class="rmgr-mprev__text"></p>
					<div class="rmgr-who"><span class="rmgr-av rmgr-av--i rmgr-mprev__av"></span><span><strong class="rmgr-mprev__author"></strong><br><small class="rmgr-muted rmgr-mprev__date"></small></span></div>
				</div>
				<p class="rmgr-muted"><?php esc_html_e( 'The “Added manually” label distinguishes it from Google reviews in the dashboard.', 'rm-local-reviews-for-google' ); ?></p>
			</aside>
		</div>
		<?php
	}

	/* ---------- operacje ---------- */

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	/** Szkic nie dłuższy niż limit odpowiedzi (ochrona bazy przed bardzo długimi tekstami). */
	private static function cut( $text ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, self::MAX_REPLY ) : substr( (string) $text, 0, self::MAX_REPLY * 4 );
	}

	/** Usuwa szkice opinii, których już nie ma, i ogranicza liczbę szkiców. */
	private static function prune_drafts( array $drafts ) {
		$known = array();
		foreach ( self::all() as $r ) {
			$known[ $r['id'] ] = true;
		}
		$drafts = array_intersect_key( $drafts, $known );
		if ( count( $drafts ) > self::MAX_DRAFTS ) {
			uasort( $drafts, static function ( $a, $b ) { return (int) ( $b['time'] ?? 0 ) <=> (int) ( $a['time'] ?? 0 ); } );
			$drafts = array_slice( $drafts, 0, self::MAX_DRAFTS, true );
		}
		return $drafts;
	}

	private static function safe_back( $raw, $fallback ) {
		$url = esc_url_raw( (string) $raw );
		return ( $url && 0 === strpos( $url, admin_url() ) ) ? $url : $fallback;
	}

	private static function set_hidden( array $ids, $hide ) {
		$s      = RMGR_Plugin::settings();
		$hidden = array_flip( (array) $s['hidden'] );
		$known  = array();
		foreach ( self::all() as $r ) {
			$known[ $r['id'] ] = true;
		}
		$ok = 0;
		$bad = 0;
		foreach ( $ids as $id ) {
			if ( ! isset( $known[ $id ] ) ) {
				$bad++;
				continue;
			}
			if ( $hide ) {
				$hidden[ $id ] = true;
			} else {
				unset( $hidden[ $id ] );
			}
			$ok++;
		}
		$s['hidden'] = array_keys( $hidden );
		RMGR_Plugin::save_settings( $s );
		return array( $ok, $bad );
	}

	public static function handle_bulk() {
		self::guard( 'rmgr_bulk' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce and capability verified in guard(); back URL validated in safe_back().
		$back = self::safe_back( wp_unslash( $_POST['back'] ?? '' ), RMGR_App::url( 'reviews' ) );
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$ids  = array_map( 'sanitize_key', (array) wp_unslash( $_POST['ids'] ?? array() ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! in_array( $do, array( 'show', 'hide' ), true ) || ! $ids ) {
			wp_safe_redirect( add_query_arg( 'rmgr_msg', 'bulk_none', $back ) );
			exit;
		}
		list( $ok, $bad ) = self::set_hidden( $ids, 'hide' === $do );
		wp_safe_redirect( add_query_arg( array( 'rmgr_msg' => 'bulk_done', 'ok' => $ok, 'bad' => $bad ), $back ) );
		exit;
	}

	public static function handle_visibility() {
		self::guard( 'rmgr_visibility' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce and capability verified in guard(); back URL validated in safe_back().
		$id     = sanitize_key( wp_unslash( $_GET['review'] ?? '' ) );
		$back   = self::safe_back( rawurldecode( wp_unslash( $_GET['back'] ?? '' ) ), RMGR_App::url( 'reviews' ) );
		$hidden = in_array( $id, (array) RMGR_Plugin::settings()['hidden'], true );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		self::set_hidden( array( $id ), ! $hidden );
		wp_safe_redirect( add_query_arg( 'rmgr_msg', $hidden ? 'shown' : 'hidden', $back ) );
		exit;
	}

	public static function handle_manual_save() {
		self::guard( 'rmgr_manual_save' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce and capability verified in guard(); every field sanitized below.
		$in      = wp_unslash( $_POST );
		$sources = RMGR_Plugin::manual_sources();
		$id      = sanitize_key( $in['id'] ?? '' );
		$values  = array(
			'author'      => trim( sanitize_text_field( $in['author'] ?? '' ) ),
			'source'      => sanitize_key( $in['source'] ?? 'other' ),
			'source_name' => trim( sanitize_text_field( $in['source_name'] ?? '' ) ),
			'rating'      => max( 0, min( 5, (int) ( $in['rating'] ?? 0 ) ) ),
			'date'        => sanitize_text_field( $in['date'] ?? '' ),
			'text'        => trim( sanitize_textarea_field( $in['text'] ?? '' ) ),
			'url'         => trim( (string) ( $in['url'] ?? '' ) ),
			'photo'       => trim( (string) ( $in['photo'] ?? '' ) ),
			'visible'     => empty( $in['visible'] ) ? 0 : 1,
		);
		$errors = array();
		$len    = function_exists( 'mb_strlen' ) ? 'mb_strlen' : 'strlen';
		if ( '' === $values['author'] || $len( $values['author'] ) > 120 ) {
			$errors['author'] = __( 'Enter the author (up to 120 characters).', 'rm-local-reviews-for-google' );
		}
		if ( ! isset( $sources[ $values['source'] ] ) ) {
			$values['source'] = 'other';
		}
		if ( 'other' === $values['source'] && '' === $values['source_name'] ) {
			$errors['source_name'] = __( 'Enter the source name.', 'rm-local-reviews-for-google' );
		}
		$ts = strtotime( $values['date'] . ' 12:00:00' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $values['date'] ) || ! $ts ) {
			$errors['date'] = __( 'Enter a valid date.', 'rm-local-reviews-for-google' );
		} elseif ( $values['date'] > wp_date( 'Y-m-d' ) ) {
			$errors['date'] = __( 'The date cannot be in the future.', 'rm-local-reviews-for-google' );
		}
		if ( '' === $values['text'] || $len( $values['text'] ) > 5000 ) {
			$errors['text'] = __( 'Enter the review text (up to 5000 characters).', 'rm-local-reviews-for-google' );
		}
		foreach ( array( 'url', 'photo' ) as $k ) {
			if ( '' !== $values[ $k ] && ( ! wp_http_validate_url( $values[ $k ] ) || ! preg_match( '#^https?://#i', $values[ $k ] ) ) ) {
				$errors[ $k ] = 'url' === $k ? __( 'The link must be a full http(s):// address', 'rm-local-reviews-for-google' ) : __( 'The photo address must be a full http(s):// address', 'rm-local-reviews-for-google' );
			}
		}
		$form_url = RMGR_App::url( 'reviews', array( 'reczna' => $id ? $id : 'new' ) );
		if ( $errors ) {
			set_transient( 'rmgr_manual_form_' . get_current_user_id(), array( 'errors' => $errors, 'values' => $values ), 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( $form_url );
			exit;
		}
		$list  = get_option( RMGR_OPT_MANUAL, array() );
		$list  = is_array( $list ) ? array_values( $list ) : array();
		$s     = RMGR_Plugin::settings();
		$entry = array(
			'author'      => $values['author'],
			'author_url'  => '',
			'photo'       => esc_url_raw( $values['photo'] ),
			'rating'      => $values['rating'],
			'text'        => $values['text'],
			'time'        => (int) $ts,
			'relative'    => '',
			'url'         => esc_url_raw( $values['url'] ),
			'source'      => $values['source'],
			'source_name' => 'other' === $values['source'] ? $values['source_name'] : '',
			'manual'      => true,
		);
		$found = false;
		foreach ( $list as $i => $m ) {
			if ( $id && ( $m['id'] ?? '' ) === $id ) {
				$list[ $i ] = array_merge( $m, $entry );
				$found      = true;
			}
		}
		if ( ! $found && count( $list ) >= self::MAX_MANUAL ) {
			set_transient( 'rmgr_manual_form_' . get_current_user_id(), array( 'errors' => array( 'text' => sprintf( /* translators: %d: limit */ __( 'The limit of %d manually added reviews has been reached. Delete older ones to add new ones.', 'rm-local-reviews-for-google' ), self::MAX_MANUAL ) ), 'values' => $values ), 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( $form_url );
			exit;
		}
		if ( ! $found ) {
			$id                = 'm' . strtolower( wp_generate_password( 10, false, false ) );
			$entry['id']       = $id;
			$entry['location'] = (string) $s['gbp_location'];
			$list[]            = $entry;
		}
		update_option( RMGR_OPT_MANUAL, $list, false );
		self::set_hidden( array( $id ), ! $values['visible'] );
		wp_safe_redirect( RMGR_App::url( 'reviews', array( 'zrodlo' => 'manual', 'rmgr_msg' => $found ? 'manual_saved' : 'manual_added' ) ) );
		exit;
	}

	public static function handle_manual_remove() {
		self::guard( 'rmgr_manual_remove' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce and capability verified in guard().
		$id   = sanitize_key( wp_unslash( $_GET['review'] ?? '' ) );
		$list = get_option( RMGR_OPT_MANUAL, array() );
		$list = array_values(
			array_filter(
				is_array( $list ) ? $list : array(),
				static function ( $m ) use ( $id ) {
					return ( $m['id'] ?? '' ) !== $id;
				}
			)
		);
		update_option( RMGR_OPT_MANUAL, $list, false );
		$s           = RMGR_Plugin::settings();
		$s['hidden'] = array_values( array_diff( (array) $s['hidden'], array( $id ) ) );
		RMGR_Plugin::save_settings( $s );
		wp_safe_redirect( RMGR_App::url( 'reviews', array( 'zrodlo' => 'manual', 'rmgr_msg' => 'manual_deleted' ) ) );
		exit;
	}

	/** Szkic lokalny / publikacja / aktualizacja / usunięcie odpowiedzi (rozdz. 13). */
	public static function handle_reply() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dynamic nonce (rmgr_reply_<id>) and capability verified in guard() immediately below, before any change.
		$id = sanitize_key( wp_unslash( $_POST['review'] ?? '' ) );
		self::guard( 'rmgr_reply_' . $id );
		$do     = sanitize_key( wp_unslash( $_POST['do'] ?? 'draft' ) );
		$text   = trim( sanitize_textarea_field( wp_unslash( $_POST['reply'] ?? '' ) ) );
		$base   = sanitize_key( wp_unslash( $_POST['base'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$r      = self::find( $id );
		$detail = RMGR_App::url( 'reviews', array( 'opinia' => $id ) );
		$drafts = self::drafts();
		$go     = static function ( $msg ) use ( $detail ) {
			wp_safe_redirect( add_query_arg( 'rmgr_msg', $msg, $detail ) . '#rmgr-odpowiedz' );
			exit;
		};
		if ( ! $r || ! empty( $r['manual'] ) ) {
			$go( 'reply_fail' );
		}
		$drafts = self::prune_drafts( $drafts );
		if ( 'discard' === $do ) {
			unset( $drafts[ $id ] );
			update_option( self::OPT_DRAFTS, $drafts, false );
			$go( 'draft_removed' );
		}
		if ( 'draft' === $do || ! self::can_reply( $r ) ) {
			// Szkic zapisujemy także wtedy, gdy publikacja jest niedostępna – tekst nie ginie.
			if ( '' !== $text ) {
				$drafts[ $id ] = array( 'text' => self::cut( $text ), 'time' => time(), 'user' => get_current_user_id() );
				update_option( self::OPT_DRAFTS, $drafts, false );
			}
			$go( 'draft' === $do ? 'draft_saved' : 'reply_unavailable' );
		}
		if ( 'delete' === $do ) {
			$res = apply_filters( 'rmgr_reply_delete', new WP_Error( 'rmgr_no_pro', '' ), $r['gbp_name'] );
			if ( is_wp_error( $res ) ) {
				$go( 'reply_fail' );
			}
			self::store_reply( $id, '' );
			$go( 'reply_deleted' );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		if ( '' === $text || $len > self::MAX_REPLY ) {
			$drafts[ $id ] = array( 'text' => self::cut( $text ), 'time' => time(), 'user' => get_current_user_id() );
			update_option( self::OPT_DRAFTS, $drafts, false );
			$go( '' === $text ? 'reply_empty' : 'reply_long' );
		}
		// Konflikt: odpowiedź w Google zmieniła się od otwarcia formularza.
		$remote = apply_filters( 'rmgr_reply_current', null, $r['gbp_name'] );
		if ( 'force' !== $do && is_string( $remote ) && md5( $remote ) !== $base && $remote !== $text ) {
			set_transient( 'rmgr_conflict_' . get_current_user_id(), array( 'id' => $id, 'remote' => $remote, 'text' => $text ), 10 * MINUTE_IN_SECONDS );
			$drafts[ $id ] = array( 'text' => self::cut( $text ), 'time' => time(), 'user' => get_current_user_id() );
			update_option( self::OPT_DRAFTS, $drafts, false );
			$go( 'reply_conflict' );
		}
		$res = apply_filters( 'rmgr_reply_publish', new WP_Error( 'rmgr_no_pro', '' ), $r['gbp_name'], $text );
		if ( is_wp_error( $res ) ) {
			// Brak odpowiedzi serwera nie oznacza porażki – sprawdzamy stan u dostawcy przed zgłoszeniem błędu.
			$check = apply_filters( 'rmgr_reply_current', null, $r['gbp_name'] );
			if ( is_string( $check ) && $check === $text ) {
				$res = true;
			}
		}
		if ( is_wp_error( $res ) ) {
			$drafts[ $id ] = array( 'text' => self::cut( $text ), 'time' => time(), 'user' => get_current_user_id() );
			update_option( self::OPT_DRAFTS, $drafts, false );
			$go( 'reply_fail' );
		}
		unset( $drafts[ $id ] );
		update_option( self::OPT_DRAFTS, $drafts, false );
		self::store_reply( $id, $text );
		$go( 'reply_ok' );
	}

	/** Zapis odpowiedzi w lokalnej kopii (do następnego pobrania). */
	private static function store_reply( $id, $text ) {
		$data = get_option( RMGR_OPT_DATA, array() );
		foreach ( (array) ( $data['reviews'] ?? array() ) as $i => $rv ) {
			if ( $rv['id'] === $id ) {
				$data['reviews'][ $i ]['reply'] = '' === $text ? array() : array( 'text' => $text, 'time' => time() );
			}
		}
		update_option( RMGR_OPT_DATA, $data, false );
	}

	public static function messages() {
		$ok  = isset( $_GET['ok'] ) ? (int) $_GET['ok'] : 0; // phpcs:ignore
		$bad = isset( $_GET['bad'] ) ? (int) $_GET['bad'] : 0; // phpcs:ignore
		return array(
			/* translators: 1: changed, 2: failed */
			'bulk_done'         => array( $bad ? 'error' : 'success', sprintf( __( 'Changed: %1$d. Failed: %2$d.', 'rm-local-reviews-for-google' ), $ok, $bad ) ),
			'bulk_none'         => array( 'info', __( 'Choose an action and select at least one review.', 'rm-local-reviews-for-google' ) ),
			'hidden'            => array( 'success', __( 'Review hidden on the site. Nothing has changed on Google.', 'rm-local-reviews-for-google' ) ),
			'shown'             => array( 'success', __( 'The review is visible on the site again.', 'rm-local-reviews-for-google' ) ),
			'manual_saved'      => array( 'success', __( 'Changes saved.', 'rm-local-reviews-for-google' ) ),
			'draft_saved'       => array( 'success', __( 'Draft saved locally – it has not been published on Google.', 'rm-local-reviews-for-google' ) ),
			'draft_removed'     => array( 'success', __( 'Draft deleted.', 'rm-local-reviews-for-google' ) ),
			'reply_ok'          => array( 'success', __( 'Reply published on Google.', 'rm-local-reviews-for-google' ) ),
			'reply_deleted'     => array( 'success', __( 'Reply deleted from Google.', 'rm-local-reviews-for-google' ) ),
			'reply_fail'        => array( 'error', __( 'Could not publish the reply. We saved the text as a draft – please try again.', 'rm-local-reviews-for-google' ) ),
			'reply_empty'       => array( 'error', __( 'Enter the reply text.', 'rm-local-reviews-for-google' ) ),
			'reply_long'        => array( 'error', __( 'The reply is too long (Google limit: 4096 characters). We saved it as a draft.', 'rm-local-reviews-for-google' ) ),
			'reply_conflict'    => array( 'error', __( 'The reply on Google has changed in the meantime – compare the versions below.', 'rm-local-reviews-for-google' ) ),
			'reply_unavailable' => array( 'info', __( 'Publishing is not available right now. We saved the text as a draft.', 'rm-local-reviews-for-google' ) ),
		);
	}
}
