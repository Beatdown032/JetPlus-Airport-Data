<?php
/**
 * WP-CLI commands.
 *
 *   wp jetplus-airports sync [--source-dir=<dir>]
 *   wp jetplus-airports stats
 *   wp jetplus-airports get <code>
 */

defined( 'ABSPATH' ) || exit;

class JP_CLI {

	/**
	 * Imports airports, runways and frequencies from OurAirports.
	 *
	 * ## OPTIONS
	 *
	 * [--source-dir=<dir>]
	 * : Read the CSV files from a local folder instead of downloading them
	 * (airports.csv, runways.csv, airport-frequencies.csv, countries.csv, regions.csv, optional timezones.csv).
	 */
	public function sync( $args, $assoc ) {
		$importer = new JP_Importer(
			static function ( $msg ) {
				WP_CLI::log( $msg );
			}
		);
		$res = $importer->run( array( 'source_dir' => $assoc['source-dir'] ?? '' ) );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_message() );
		}
		WP_CLI::success( sprintf( '%d airports, %d runways, %d frequencies, %d stale rows removed in %ss.', $res['airports'], $res['runways'], $res['frequencies'], $res['deleted'], $res['duration_s'] ) );
	}

	/**
	 * Shows airport counts by type and the number of indexable pages.
	 */
	public function stats() {
		$rows = array();
		foreach ( JP_Repository::counts_by_type() as $type => $r ) {
			$rows[] = array( 'type' => $type, 'count' => $r->n );
		}
		$rows[] = array( 'type' => 'indexable pages', 'count' => JP_Repository::indexable_count() );
		WP_CLI\Utils\format_items( 'table', $rows, array( 'type', 'count' ) );
	}

	/**
	 * Shows one airport as JSON.
	 *
	 * ## OPTIONS
	 *
	 * <code>
	 * : ICAO, IATA or OurAirports ident.
	 */
	public function get( $args ) {
		$a = JP_Repository::get_by_code( $args[0] );
		if ( ! $a ) {
			WP_CLI::error( 'Airport not found.' );
		}
		$a->url         = JP_Repository::url( $a );
		$a->runways     = JP_Repository::runways( (int) $a->id );
		$a->frequencies = JP_Repository::frequencies( (int) $a->id );
		WP_CLI::line( wp_json_encode( $a, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
