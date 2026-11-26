<?php
defined( 'ABSPATH' ) || exit;

/**
 * Źródło opinii. Każde źródło zwraca dane w tym samym, znormalizowanym formacie,
 * dzięki czemu wygląd i ustawienia nie zależą od tego, skąd pochodzą opinie.
 *
 * Format zwracany przez fetch():
 * array(
 *   'place'   => array( 'name', 'rating' (float), 'count' (int), 'maps_url', 'write_url' ),
 *   'reviews' => array(
 *       array( 'id', 'author', 'author_url', 'photo', 'rating' (int), 'text', 'time' (unix), 'relative', 'url' ),
 *   ),
 * )
 */
interface RMGR_Source {

	/** Krótki identyfikator, np. "places" albo "gbp". */
	public function id();

	/** Nazwa wyświetlana w ustawieniach. */
	public function label();

	/** Czy źródło ma komplet ustawień potrzebnych do pobrania. */
	public function is_configured( array $settings );

	/**
	 * Pobiera opinie.
	 *
	 * @return array|WP_Error
	 */
	public function fetch( array $settings );
}
