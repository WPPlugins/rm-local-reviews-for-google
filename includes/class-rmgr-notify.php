<?php
defined( 'ABSPATH' ) || exit;

/**
 * Powiadomienie e-mail o nowych opiniach.
 * Za nową uznajemy opinię, której nie było w poprzednim pobraniu i która została
 * opublikowana po poprzednim pobraniu (z zapasem 3 dni) – dzięki temu zmiana
 * „najtrafniejszych” opinii w wersji Free nie wywołuje fałszywych alarmów.
 */
class RMGR_Notify {

	public static function recipients( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $raw ) as $e ) {
			$e = sanitize_email( $e );
			if ( $e && is_email( $e ) ) {
				$out[] = $e;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function new_reviews( array $previous, array $current ) {
		if ( empty( $previous['fetched_at'] ) ) {
			return array(); // Pierwsze pobranie – nic nie wysyłamy.
		}
		if ( ( $previous['location'] ?? '' ) !== ( $current['location'] ?? '' ) ) {
			return array(); // Zmiana wizytówki – opinie nowej firmy to nie są „nowe opinie”.
		}
		$known = array();
		foreach ( (array) $previous['reviews'] as $r ) {
			$known[ $r['id'] ] = true;
		}
		$since = (int) $previous['fetched_at'] - 3 * DAY_IN_SECONDS;
		$new   = array();
		foreach ( (array) $current['reviews'] as $r ) {
			if ( ! isset( $known[ $r['id'] ] ) && (int) $r['time'] >= $since ) {
				$new[] = $r;
			}
		}
		return $new;
	}

	public static function maybe_send( array $previous, array $current, array $settings ) {
		$to = self::recipients( $settings['notify_emails'] ?? '' );
		if ( empty( $to ) ) {
			return 0;
		}
		$new = self::new_reviews( $previous, $current );
		if ( empty( $new ) ) {
			return 0;
		}
		$place = $current['place'];
		$name  = '' !== trim( (string) ( $settings['display_name'] ?? '' ) ) ? $settings['display_name'] : ( $place['name'] ?? '' );

		if ( 1 === count( $new ) ) {
			$r = $new[0];
			/* translators: 1: stars, 2: author name, 3: business name */
			$subject = sprintf( __( 'New Google review: %1$s %2$s – %3$s', 'rm-local-reviews-for-google' ), str_repeat( '★', (int) $r['rating'] ), $r['author'], $name );
		} else {
			/* translators: 1: number of reviews, 2: business name */
			$subject = sprintf( __( 'New Google reviews (%1$d) – %2$s', 'rm-local-reviews-for-google' ), count( $new ), $name );
		}

		$lines = array();
		foreach ( $new as $r ) {
			$lines[] = str_repeat( '★', (int) $r['rating'] ) . str_repeat( '☆', 5 - (int) $r['rating'] ) . '  ' . $r['author'];
			if ( '' !== trim( (string) $r['text'] ) ) {
				$lines[] = wp_trim_words( $r['text'], 60 );
			}
			if ( ! empty( $r['url'] ) ) {
				$lines[] = $r['url'];
			}
			$lines[] = '';
		}
		$low = array_filter(
			$new,
			static function ( $r ) {
				return (int) $r['rating'] <= 3;
			}
		);
		if ( $low ) {
			$lines[] = __( 'Note: one of the new reviews is rated 3★ or lower – it\'s worth replying today.', 'rm-local-reviews-for-google' );
			$lines[] = '';
		}
		/* translators: %s: rating like 4,9 */
		$lines[] = sprintf( __( 'Current rating: %1$s ★ (%2$s)', 'rm-local-reviews-for-google' ), number_format_i18n( (float) ( $place['rating'] ?? 0 ), 1 ), RMGR_Plugin::count_label( $place['count'] ?? 0 ) );
		if ( ! empty( $place['maps_url'] ) ) {
			$lines[] = __( 'Reply on Google:', 'rm-local-reviews-for-google' ) . ' ' . $place['maps_url'];
		}
		$lines[] = '';
		$lines[] = '— RM Local Reviews for Google · ' . home_url( '/' );

		$sent = wp_mail( $to, $subject, implode( "\n", $lines ) );
		return $sent ? count( $new ) : 0;
	}
}
