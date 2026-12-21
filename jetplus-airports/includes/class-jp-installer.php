<?php
/**
 * Creates and upgrades the plugin's custom tables.
 */

defined( 'ABSPATH' ) || exit;

class JP_Installer {

	public static function tables() {
		global $wpdb;
		return array(
			'airports'    => $wpdb->prefix . 'jp_airports',
			'runways'     => $wpdb->prefix . 'jp_runways',
			'frequencies' => $wpdb->prefix . 'jp_frequencies',
			'overrides'   => $wpdb->prefix . 'jp_airport_overrides',
		);
	}

	public static function activate() {
		self::create_tables();
		JP_Router::add_rewrite_rules();
		flush_rewrite_rules();
		JP_Sync::schedule();
	}

	public static function deactivate() {
		JP_Sync::unschedule();
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'jp_airports_db_version' ) !== JP_AIRPORTS_DB_VERSION ) {
			self::create_tables();
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();

		// Imported data: overwritten by every sync. last_seen marks rows present in the latest import.
		dbDelta(
			"CREATE TABLE {$t['airports']} (
  id int(10) unsigned NOT NULL,
  ident varchar(16) NOT NULL,
  icao char(4) DEFAULT NULL,
  iata char(3) DEFAULT NULL,
  gps_code varchar(16) DEFAULT NULL,
  local_code varchar(16) DEFAULT NULL,
  type varchar(20) NOT NULL,
  name varchar(255) NOT NULL,
  slug varchar(190) NOT NULL,
  lat decimal(10,7) NOT NULL,
  lon decimal(10,7) NOT NULL,
  elevation_ft int(11) DEFAULT NULL,
  continent char(2) DEFAULT NULL,
  iso_country char(2) DEFAULT NULL,
  country_name varchar(100) DEFAULT NULL,
  iso_region varchar(10) DEFAULT NULL,
  region_name varchar(120) DEFAULT NULL,
  municipality varchar(120) DEFAULT NULL,
  scheduled_service tinyint(1) NOT NULL DEFAULT 0,
  timezone varchar(64) DEFAULT NULL,
  home_link varchar(255) DEFAULT NULL,
  wikipedia_link varchar(255) DEFAULT NULL,
  keywords text,
  max_runway_ft int(11) DEFAULT NULL,
  last_seen int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY ident (ident),
  KEY slug (slug),
  KEY icao (icao),
  KEY iata (iata),
  KEY iso_country (iso_country),
  KEY type (type),
  KEY lat_lon (lat,lon)
) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['runways']} (
  id int(10) unsigned NOT NULL,
  airport_id int(10) unsigned NOT NULL,
  length_ft int(11) DEFAULT NULL,
  width_ft int(11) DEFAULT NULL,
  surface varchar(60) DEFAULT NULL,
  lighted tinyint(1) NOT NULL DEFAULT 0,
  closed tinyint(1) NOT NULL DEFAULT 0,
  le_ident varchar(8) DEFAULT NULL,
  le_heading decimal(5,1) DEFAULT NULL,
  he_ident varchar(8) DEFAULT NULL,
  he_heading decimal(5,1) DEFAULT NULL,
  last_seen int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY airport_id (airport_id)
) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['frequencies']} (
  id int(10) unsigned NOT NULL,
  airport_id int(10) unsigned NOT NULL,
  type varchar(30) DEFAULT NULL,
  description varchar(150) DEFAULT NULL,
  mhz decimal(7,3) DEFAULT NULL,
  last_seen int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY airport_id (airport_id)
) $charset;"
		);

		// JetPlus-owned data: never touched by the sync.
		dbDelta(
			"CREATE TABLE {$t['overrides']} (
  airport_id int(10) unsigned NOT NULL,
  description longtext,
  services longtext,
  handling_notes longtext,
  fbo_info longtext,
  fuel varchar(190) DEFAULT NULL,
  customs varchar(190) DEFAULT NULL,
  opening_hours varchar(190) DEFAULT NULL,
  slot_ppr_notes text,
  hero_image_id bigint(20) unsigned DEFAULT NULL,
  is_featured tinyint(1) NOT NULL DEFAULT 0,
  noindex tinyint(1) NOT NULL DEFAULT 0,
  updated_by bigint(20) unsigned DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (airport_id),
  KEY is_featured (is_featured)
) $charset;"
		);

		update_option( 'jp_airports_db_version', JP_AIRPORTS_DB_VERSION );
	}

	public static function drop_tables() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		delete_option( 'jp_airports_db_version' );
	}
}
