<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lokalne kopie zdjęć autorów (wp-content/uploads/rm-google-reviews/).
 * Strona nie odpytuje wtedy serwerów Google przy każdym wejściu.
 */
class RMGR_Photos {

	const DIR = 'rm-google-reviews';

	/** Folder i adres bazowy. */
	public static function paths() {
		$up = wp_upload_dir( null, false );
		return array(
			'dir' => trailingslashit( $up['basedir'] ) . self::DIR,
			'url' => trailingslashit( $up['baseurl'] ) . self::DIR,
		);
	}

	public static function filename( array $r ) {
		return 'a-' . md5( (string) $r['id'] ) . '.jpg';
	}

	/**
	 * Zapisuje zdjęcia na serwerze i dopisuje do opinii pole photo_file.
	 * Błąd pobrania jednego zdjęcia nie przerywa reszty (zostaje zdjęcie z Google).
	 */
	public static function localize( array &$reviews ) {
		$p = self::paths();
		if ( ! wp_mkdir_p( $p['dir'] ) ) {
			return;
		}
		if ( ! file_exists( $p['dir'] . '/index.php' ) ) {
			@file_put_contents( $p['dir'] . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';

		foreach ( $reviews as &$r ) {
			if ( empty( $r['photo'] ) ) {
				continue;
			}
			$file = self::filename( $r );
			$path = $p['dir'] . '/' . $file;
			if ( ! file_exists( $path ) || filemtime( $path ) < time() - 30 * DAY_IN_SECONDS ) {
				if ( ! self::allowed_host( $r['photo'] ) ) {
					continue; // Tylko serwery zdjęć Google.
				}
				$tmp = self::fetch( $r['photo'] );
				if ( ! $tmp ) {
					continue;
				}
				$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $tmp ) : 'image/jpeg';
				if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) || filesize( $tmp ) > 512 * KB_IN_BYTES ) {
					@unlink( $tmp ); // phpcs:ignore
					continue;
				}
				if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore
					@copy( $tmp, $path ); // phpcs:ignore
					@unlink( $tmp ); // phpcs:ignore
				}
			}
			if ( file_exists( $path ) ) {
				$r['photo_file'] = $file;
			}
		}
		unset( $r );
	}

	/** Zdjęcia autorów opinii Google są tylko na tych hostach. */
	public static function allowed_host( $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- allow-list of hosts the plugin fetches review-author avatars from, server-side, to cache them locally; disclosed in readme.
		$ok   = (array) apply_filters( 'rmgr_photo_hosts', array( 'googleusercontent.com', 'ggpht.com' ) );
		if ( 'https' !== strtolower( (string) wp_parse_url( (string) $url, PHP_URL_SCHEME ) ) ) {
			return false;
		}
		foreach ( $ok as $d ) {
			if ( $host === $d || substr( $host, -strlen( '.' . $d ) ) === '.' . $d ) {
				return true;
			}
		}
		return false;
	}

	/** Pobiera najwyżej 512 KB (nie czyta całej odpowiedzi do pamięci/dysku). @return string|false ścieżka tymczasowa */
	private static function fetch( $url ) {
		$tmp = wp_tempnam( 'rmgr-photo' );
		if ( ! $tmp ) {
			return false;
		}
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 2,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => 512 * KB_IN_BYTES + 1,
			)
		);
		clearstatcache( true, $tmp );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) || filesize( $tmp ) > 512 * KB_IN_BYTES ) {
			@unlink( $tmp ); // phpcs:ignore
			return false;
		}
		return $tmp;
	}

	/** Adres zdjęcia do wyświetlenia: lokalna kopia, a gdy jej brak – oryginał. */
	public static function url( array $r ) {
		if ( ! empty( $r['photo_file'] ) ) {
			$p = self::paths();
			if ( file_exists( $p['dir'] . '/' . $r['photo_file'] ) ) {
				return $p['url'] . '/' . rawurlencode( $r['photo_file'] );
			}
		}
		return isset( $r['photo'] ) ? $r['photo'] : '';
	}

	/** Usuwa zdjęcia opinii, których już nie ma (albo wszystkie, gdy funkcja wyłączona). */
	public static function cleanup( $all = false ) {
		$p = self::paths();
		if ( ! is_dir( $p['dir'] ) ) {
			return;
		}
		$keep = array();
		if ( ! $all ) {
			foreach ( RMGR_Plugin::data()['reviews'] as $r ) {
				if ( ! empty( $r['photo_file'] ) ) {
					$keep[ $r['photo_file'] ] = true;
				}
			}
		}
		foreach ( (array) glob( $p['dir'] . '/a-*.jpg' ) as $f ) {
			if ( $f && ! isset( $keep[ basename( $f ) ] ) ) {
				@unlink( $f ); // phpcs:ignore
			}
		}
	}
}
