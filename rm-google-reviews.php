<?php
/**
 * Plugin Name:       RM Local Reviews for Google
 * Plugin URI:        https://plugins.redmustang.pl/rm-google-reviews/
 * Description:       Show reviews from your Google Business Profile (with reviewer photos) on your WordPress site. Sign in with your Google account – no API key and no Google Cloud project needed.
 * Version:           0.7.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            REDMUSTANG®
 * Author URI:        https://redmustang.pl
 * License:           GPL-2.0-or-later
 * Text Domain:       rm-local-reviews-for-google
 */

defined( 'ABSPATH' ) || exit;

define( 'RMGR_VERSION', '0.7.5' );
define( 'RMGR_FILE', __FILE__ );
define( 'RMGR_DIR', plugin_dir_path( __FILE__ ) );
define( 'RMGR_URL', plugin_dir_url( __FILE__ ) );
define( 'RMGR_OPT_SETTINGS', 'rmgr_settings' );
define( 'RMGR_OPT_DATA', 'rmgr_data' );
define( 'RMGR_OPT_MANUAL', 'rmgr_manual' );
define( 'RMGR_CRON_HOOK', 'rmgr_refresh_reviews' );

require_once RMGR_DIR . 'includes/interface-rmgr-source.php';
require_once RMGR_DIR . 'includes/class-rmgr-connect.php';
require_once RMGR_DIR . 'includes/class-rmgr-source-connect.php';
require_once RMGR_DIR . 'includes/class-rmgr-photos.php';
require_once RMGR_DIR . 'includes/class-rmgr-notify.php';
require_once RMGR_DIR . 'includes/class-rmgr-integrations.php';
require_once RMGR_DIR . 'includes/class-rmgr-collect.php';
require_once RMGR_DIR . 'includes/class-rmgr-request.php';
require_once RMGR_DIR . 'includes/class-rmgr-plugin.php';
require_once RMGR_DIR . 'includes/class-rmgr-app.php';
require_once RMGR_DIR . 'includes/class-rmgr-admin.php';
require_once RMGR_DIR . 'includes/class-rmgr-reviews.php';
require_once RMGR_DIR . 'includes/class-rmgr-appearance.php';
require_once RMGR_DIR . 'includes/class-rmgr-render.php';
require_once RMGR_DIR . 'includes/class-rmgr-wizard.php';
require_once RMGR_DIR . 'includes/class-rmgr-help.php';

// Aktualizacje z plugins.redmustang.pl – tylko w paczce ze strony (wersja z WordPress.org nie ma tego pliku).
if ( file_exists( RMGR_DIR . 'includes/class-rmgr-updater.php' ) ) {
	require_once RMGR_DIR . 'includes/class-rmgr-updater.php';
	RMGR_Updater::init();
}

register_activation_hook( __FILE__, array( 'RMGR_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RMGR_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'RMGR_Plugin', 'init' ) );
