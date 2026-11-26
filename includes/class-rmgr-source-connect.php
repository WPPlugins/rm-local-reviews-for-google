<?php
defined( 'ABSPATH' ) || exit;

/**
 * Review source: Google Business Profile API via the RM Connect service.
 * The service decides how many reviews it returns (free plan: the 10 newest; paid plan: all reviews and owner replies).
 */
class RMGR_Source_Connect implements RMGR_Source {

	public function id() {
		return 'gbp';
	}

	public function label() {
		return __( 'Google account (Business Profile)', 'rm-local-reviews-for-google' );
	}

	public function is_configured( array $settings ) {
		return RMGR_Connect::is_connected() && ! empty( $settings['gbp_location'] );
	}

	private static function stars( $enum ) {
		$map = array( 'ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5 );
		return $map[ $enum ] ?? 0;
	}

	/**
	 * Google dokleja tłumaczenie do treści opinii w jednym z dwóch formatów:
	 *  A) „<oryginał>\n\n(Translated by Google)\n<tłumaczenie>”
	 *  B) „(Translated by Google) <tłumaczenie>\n\n(Original)\n<oryginał>”
	 * Zwraca oryginał ($original = true) albo tłumaczenie.
	 */
	public static function clean_text( $text, $original = true ) {
		$text = (string) $text;
		$tr   = '(Translated by Google)';
		$or   = '(Original)';
		$p_tr = strpos( $text, $tr );
		$p_or = strpos( $text, $or );
		if ( false === $p_tr && false === $p_or ) {
			return trim( $text );
		}
		if ( false !== $p_or ) {
			$orig  = substr( $text, $p_or + strlen( $or ) );
			$start = false !== $p_tr && $p_tr < $p_or ? $p_tr + strlen( $tr ) : 0;
			$trans = substr( $text, $start, $p_or - $start );
		} else {
			$orig  = substr( $text, 0, $p_tr );
			$trans = substr( $text, $p_tr + strlen( $tr ) );
		}
		$orig  = trim( $orig );
		$trans = trim( $trans );
		if ( $original ) {
			return '' !== $orig ? $orig : $trans;
		}
		return '' !== $trans ? $trans : $orig;
	}

	public function fetch( array $settings ) {
		if ( ! RMGR_Connect::is_connected() ) {
			return new WP_Error( 'rmgr_not_configured', __( 'Connect your Google account in the plugin settings.', 'rm-local-reviews-for-google' ) );
		}
		if ( empty( $settings['gbp_location'] ) ) {
			return new WP_Error( 'rmgr_not_configured', __( 'Choose a business profile from the list.', 'rm-local-reviews-for-google' ) );
		}
		$res = RMGR_Connect::request( 'gbp/reviews', array( 'location' => $settings['gbp_location'] ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$meta    = is_array( $settings['gbp_location_meta'] ) ? $settings['gbp_location_meta'] : array();
		$reviews = array();
		foreach ( (array) ( $res['reviews'] ?? array() ) as $r ) {
			$reviewer  = $r['reviewer'] ?? array();
			$anon      = ! empty( $reviewer['isAnonymous'] );
			$reply     = $r['reviewReply'] ?? array();
			$reviews[] = array(
				'id'         => md5( (string) ( $r['name'] ?? $r['reviewId'] ?? wp_json_encode( $r ) ) ),
				'gbp_name'   => (string) ( $r['name'] ?? '' ),
				'author'     => ( $anon || empty( $reviewer['displayName'] ) ) ? __( 'Google user', 'rm-local-reviews-for-google' ) : sanitize_text_field( $reviewer['displayName'] ),
				'author_url' => '',
				'photo'      => $anon ? '' : esc_url_raw( (string) ( $reviewer['profilePhotoUrl'] ?? '' ) ),
				'rating'     => self::stars( $r['starRating'] ?? '' ),
				'text'       => self::clean_text( $r['comment'] ?? '', ! empty( $settings['original_text'] ) ),
				'time'       => ! empty( $r['createTime'] ) ? (int) strtotime( $r['createTime'] ) : 0,
				'updated'    => ! empty( $r['updateTime'] ) ? (int) strtotime( $r['updateTime'] ) : 0,
				'relative'   => '',
				'url'        => $meta['maps_url'] ?? '',
				'reply'      => empty( $reply['comment'] ) ? array() : array(
					'text' => self::clean_text( $reply['comment'], true ),
					'time' => ! empty( $reply['updateTime'] ) ? (int) strtotime( $reply['updateTime'] ) : 0,
				),
			);
		}
		$place_id = $meta['place_id'] ?? '';
		return array(
			'tier'    => 'pro' === ( $res['tier'] ?? '' ) ? 'pro' : 'free',
			'place'   => array(
				'name'      => $meta['title'] ?? '',
				'rating'    => round( (float) ( $res['averageRating'] ?? 0 ), 1 ),
				'count'     => (int) ( $res['totalReviewCount'] ?? 0 ),
				'maps_url'  => $meta['maps_url'] ?? '',
				'write_url' => ! empty( $meta['write_url'] ) ? $meta['write_url'] : ( $place_id ? 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $place_id ) : '' ),
			),
			'reviews' => $reviews,
		);
	}
}
