<?php
/**
 * Usunięcie wtyczki: kasuje ustawienia, pobrane i ręczne opinie, zdjęcia oraz harmonogram.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Cofnij dostęp do konta Google na serwerze RM Connect.
require_once __DIR__ . '/includes/class-rmgr-connect.php';
if ( ! defined( 'RMGR_VERSION' ) ) {
	define( 'RMGR_VERSION', 'uninstall' );
}
RMGR_Connect::revoke_silently();
delete_option( 'rmgr_connect' );
delete_option( 'rmgr_db_version' );
delete_option( 'rmgr_sync_lock' );

delete_option( 'rmgr_settings' );
delete_option( 'rmgr_data' );
delete_option( 'rmgr_manual' );
delete_option( 'rmgr_requests' );   // Lista ręcznych próśb o opinię (90 dni).
delete_option( 'rmgr_reply_drafts' );   // Szkice odpowiedzi (tekst + ID użytkownika).
delete_option( 'rmgr_wizard_state' );
delete_option( 'rmgr_wizard_page' );
delete_option( 'rmgr_wizard_redirect' );
delete_transient( 'rmgr_cn_locations' );

// Znaczniki kolejki próśb o opinię w zamówieniach WooCommerce (bez zmian w samych zamówieniach).
if ( function_exists( 'wc_get_orders' ) ) {
	$rmgr_page = 1;
	do {
		$rmgr_orders = wc_get_orders( array( 'limit' => 200, 'page' => $rmgr_page, 'meta_key' => '_rmgr_review_state' ) ); // phpcs:ignore
		foreach ( $rmgr_orders as $rmgr_o ) {
			foreach ( array( '_rmgr_review_state', '_rmgr_review_due', '_rmgr_review_tries', '_rmgr_review_scheduled' ) as $rmgr_k ) {
				$rmgr_o->delete_meta_data( $rmgr_k );
			}
			$rmgr_o->save();
		}
		++$rmgr_page;
	} while ( count( $rmgr_orders ) === 200 && $rmgr_page < 100 );
}
wp_clear_scheduled_hook( 'rmgr_refresh_reviews' );
wp_unschedule_hook( 'rmgr_send_review_request' );
wp_clear_scheduled_hook( 'rmgr_collect_batch' );

$rmgr_up  = wp_upload_dir( null, false );
$rmgr_dir = trailingslashit( $rmgr_up['basedir'] ) . 'rm-google-reviews';
if ( is_dir( $rmgr_dir ) ) {
	foreach ( (array) glob( $rmgr_dir . '/*' ) as $rmgr_f ) {
		if ( $rmgr_f && is_file( $rmgr_f ) ) {
			@unlink( $rmgr_f ); // phpcs:ignore
		}
	}
	@rmdir( $rmgr_dir ); // phpcs:ignore
}
