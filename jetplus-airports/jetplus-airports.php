<?php
/**
 * Plugin Name:       JetPlus Airports
 * Description:       Imports open airport data (OurAirports, public domain) into custom tables, publishes an SEO page per airport with runways, frequencies, live METAR/TAF, map and JetPlus service notes, and captures handling/charter leads.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            JetPlus
 * License:           GPL-2.0-or-later
 * Text Domain:       jetplus-airports
 */

defined( 'ABSPATH' ) || exit;

define( 'JP_AIRPORTS_VERSION', '0.1.0' );
define( 'JP_AIRPORTS_DB_VERSION', '1' );
define( 'JP_AIRPORTS_FILE', __FILE__ );
define( 'JP_AIRPORTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'JP_AIRPORTS_URL', plugin_dir_url( __FILE__ ) );

require_once JP_AIRPORTS_DIR . 'includes/class-jp-settings.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-installer.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-repository.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-importer.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-sync.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-weather.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-wiki.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-view.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-router.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-seo.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-rest.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-shortcodes.php';
require_once JP_AIRPORTS_DIR . 'includes/class-jp-leads.php';

if ( is_admin() ) {
	require_once JP_AIRPORTS_DIR . 'includes/admin/class-jp-admin.php';
}
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once JP_AIRPORTS_DIR . 'includes/class-jp-cli.php';
}

register_activation_hook( __FILE__, array( 'JP_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'JP_Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		JP_Installer::maybe_upgrade();
		JP_Sync::init();
		JP_Router::init();
		JP_SEO::init();
		JP_REST::init();
		JP_Shortcodes::init();
		JP_Leads::init();
		if ( is_admin() ) {
			JP_Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'jetplus-airports', 'JP_CLI' );
		}
	}
);
