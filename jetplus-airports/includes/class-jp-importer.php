<?php
/**
 * Imports OurAirports CSV exports (public domain) into the plugin tables.
 *
 * Streams each CSV with fgetcsv (low memory), upserts in batches, then deletes rows
 * that were not present in this run. JetPlus overrides live in their own table and
 * are never touched here.
 */

defined( 'ABSPATH' ) || exit;

class JP_Importer {

	const BATCH     = 500;
	const LOCK      = 'jp_airports_sync_lock';
	const LAST_SYNC = 'jp_airports_last_sync';

	/** @var callable|null */
	private $logger;

	/** @var int */
	private $run_id;

	/** @var array */
	private $tmp_files = array();

	public function __construct( $logger = null ) {
		$this->logger = $logger;
	}

	private function log( $msg ) {
		if ( $this->logger ) {
			call_user_func( $this->logger, $msg );
		}
	}

	/**
	 * Runs a full import.
	 *
	 * @param array $args { source_dir?: string  Local folder holding the CSVs (skips downloading). }
	 * @return array|WP_Error Stats.
	 */
	public function run( array $args = array() ) {
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'jp_locked', __( 'A sync is already running.', 'jetplus-airports' ) );
		}
		set_transient( self::LOCK, 1, HOUR_IN_SECONDS );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		wp_raise_memory_limit( 'admin' );

		$started      = microtime( true );
		$this->run_id = time();
		$settings     = JP_Settings::all();
		$stats        = array( 'started_at' => $this->run_id );

		try {
			$files = $this->fetch_files( $settings, $args['source_dir'] ?? '' );

			$countries = $this->read_name_map( $files['countries.csv'], 'code', 'name' );
			$regions   = $this->read_name_map( $files['regions.csv'], 'code', 'name' );
			$timezones = $files['timezones'] ? $this->read_name_map( $files['timezones'], 'icao', 'tz' ) : array();
			$this->log( sprintf( 'Loaded %d countries, %d regions, %d timezones.', count( $countries ), count( $regions ), count( $timezones ) ) );

			$airport_ids          = $this->import_airports( $files['airports.csv'], $settings['import_types'], $countries, $regions, $timezones );
			$stats['airports']    = count( $airport_ids );
			$stats['runways']     = $this->import_runways( $files['runways.csv'], $airport_ids );
			$stats['frequencies'] = $this->import_frequencies( $files['airport-frequencies.csv'], $airport_ids );
			$stats['deleted']     = $this->delete_stale();
			$this->update_max_runway();

			$stats['status'] = 'ok';
		} catch ( Exception $e ) {
			$stats['status'] = 'error';
			$stats['error']  = $e->getMessage();
			$this->log( 'ERROR: ' . $e->getMessage() );
		}

		$this->cleanup();
		delete_transient( self::LOCK );

		$stats['duration_s'] = round( microtime( true ) - $started, 1 );
		update_option( self::LAST_SYNC, $stats, false );
		do_action( 'jp_airports_after_sync', $stats );

		return 'ok' === $stats['status'] ? $stats : new WP_Error( 'jp_sync_failed', $stats['error'], $stats );
	}

	/* ------------------------------------------------------------------ files */

	private function fetch_files( array $settings, $source_dir ) {
		$names = array( 'airports.csv', 'runways.csv', 'airport-frequencies.csv', 'countries.csv', 'regions.csv' );
		$files = array();

		if ( $source_dir ) {
			$source_dir = trailingslashit( $source_dir );
			foreach ( $names as $name ) {
				if ( ! is_readable( $source_dir . $name ) ) {
					throw new Exception( "Missing {$source_dir}{$name}" );
				}
				$files[ $name ] = $source_dir . $name;
			}
			$files['timezones'] = is_readable( $source_dir . 'timezones.csv' ) ? $source_dir . 'timezones.csv' : '';
			return $files;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		foreach ( $names as $name ) {
			$files[ $name ] = $this->download( $settings['source_base_url'] . $name );
		}

		// Timezones are optional: a failure here must not stop the import.
		$files['timezones'] = '';
		if ( $settings['timezone_source_url'] ) {
			try {
				$files['timezones'] = $this->download( $settings['timezone_source_url'] );
			} catch ( Exception $e ) {
				$this->log( 'Timezone source skipped: ' . $e->getMessage() );
			}
		}
		return $files;
	}

	private function download( $url ) {
		$this->log( "Downloading {$url}" );
		$tmp = download_url( $url, 300 );
		if ( is_wp_error( $tmp ) ) {
			throw new Exception( "Download failed for {$url}: " . $tmp->get_error_message() );
		}
		$this->tmp_files[] = $tmp;
		return $tmp;
	}

	private function cleanup() {
		foreach ( $this->tmp_files as $f ) {
			if ( file_exists( $f ) ) {
				wp_delete_file( $f );
			}
		}
		$this->tmp_files = array();
	}

	/**
	 * Yields each CSV row as an associative array keyed by the header.
	 */
	private function rows( $file, array $required ) {
		$fh = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			throw new Exception( "Cannot open {$file}" );
		}
		$header = fgetcsv( $fh, 0, ',', '"', '\\' );
		if ( ! $header ) {
			throw new Exception( "Empty CSV {$file}" );
		}
		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] ); // strip BOM
		$missing   = array_diff( $required, $header );
		if ( $missing ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			throw new Exception( basename( $file ) . ' is missing columns: ' . implode( ', ', $missing ) );
		}
		$n = count( $header );
		while ( ( $row = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) {
			if ( count( $row ) !== $n ) {
				continue;
			}
			yield array_combine( $header, $row );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	private function read_name_map( $file, $key_col, $val_col ) {
		$map = array();
		foreach ( $this->rows( $file, array( $key_col, $val_col ) ) as $r ) {
			if ( '' !== $r[ $key_col ] && '' !== $r[ $val_col ] ) {
				$map[ $r[ $key_col ] ] = $r[ $val_col ];
			}
		}
		return $map;
	}

	/* --------------------------------------------------------------- imports */

	private function import_airports( $file, array $types, array $countries, array $regions, array $timezones ) {
		$t       = JP_Installer::tables();
		$types   = array_flip( $types );
		$ids     = array();
		$batch   = array();
		$columns = array(
			'id' => 'd', 'ident' => 's', 'icao' => 's', 'iata' => 's', 'gps_code' => 's', 'local_code' => 's',
			'type' => 's', 'name' => 's', 'slug' => 's', 'lat' => 'f', 'lon' => 'f', 'elevation_ft' => 'd',
			'continent' => 's', 'iso_country' => 's', 'country_name' => 's', 'iso_region' => 's', 'region_name' => 's',
			'municipality' => 's', 'scheduled_service' => 'd', 'timezone' => 's', 'home_link' => 's',
			'wikipedia_link' => 's', 'keywords' => 's', 'last_seen' => 'd',
		);
		$required = array( 'id', 'ident', 'type', 'name', 'latitude_deg', 'longitude_deg', 'elevation_ft', 'continent', 'iso_country', 'iso_region', 'municipality', 'scheduled_service', 'gps_code', 'iata_code', 'local_code', 'home_link', 'wikipedia_link', 'keywords' );

		foreach ( $this->rows( $file, $required ) as $r ) {
			if ( ! isset( $types[ $r['type'] ] ) || '' === $r['latitude_deg'] || '' === $r['longitude_deg'] ) {
				continue;
			}
			// Newer exports have an explicit icao_code column; older ones only gps_code.
			$icao = isset( $r['icao_code'] ) ? $r['icao_code'] : '';
			if ( '' === $icao && preg_match( '/^[A-Z]{4}$/', $r['gps_code'] ) && $r['gps_code'] === $r['ident'] ) {
				$icao = $r['gps_code'];
			}
			$tz = $timezones[ $r['ident'] ] ?? ( $icao ? ( $timezones[ $icao ] ?? null ) : null );

			$batch[] = array(
				'id'                => (int) $r['id'],
				'ident'             => $r['ident'],
				'icao'              => $icao ?: null,
				'iata'              => preg_match( '/^[A-Z0-9]{3}$/', $r['iata_code'] ) ? $r['iata_code'] : null,
				'gps_code'          => $r['gps_code'] ?: null,
				'local_code'        => $r['local_code'] ?: null,
				'type'              => $r['type'],
				'name'              => $r['name'],
				'slug'              => self::make_slug( $r['name'], $r['ident'] ),
				'lat'               => (float) $r['latitude_deg'],
				'lon'               => (float) $r['longitude_deg'],
				'elevation_ft'      => '' === $r['elevation_ft'] ? null : (int) $r['elevation_ft'],
				'continent'         => $r['continent'] ?: null,
				'iso_country'       => $r['iso_country'] ?: null,
				'country_name'      => $countries[ $r['iso_country'] ] ?? null,
				'iso_region'        => $r['iso_region'] ?: null,
				'region_name'       => $regions[ $r['iso_region'] ] ?? null,
				'municipality'      => $r['municipality'] ?: null,
				'scheduled_service' => 'yes' === $r['scheduled_service'] ? 1 : 0,
				'timezone'          => $tz,
				'home_link'         => $r['home_link'] ? substr( $r['home_link'], 0, 255 ) : null,
				'wikipedia_link'    => $r['wikipedia_link'] ? substr( $r['wikipedia_link'], 0, 255 ) : null,
				'keywords'          => $r['keywords'] ?: null,
				'last_seen'         => $this->run_id,
			);
			$ids[ (int) $r['id'] ] = true;

			if ( count( $batch ) >= self::BATCH ) {
				$this->upsert( $t['airports'], $columns, $batch );
				$batch = array();
			}
		}
		$this->upsert( $t['airports'], $columns, $batch );
		$this->log( sprintf( 'Airports imported: %d', count( $ids ) ) );

		if ( count( $ids ) < 100 ) {
			throw new Exception( 'Airport file looks incomplete (' . count( $ids ) . ' rows); stale rows were kept.' );
		}
		return $ids;
	}

	private function import_runways( $file, array $airport_ids ) {
		$t       = JP_Installer::tables();
		$n       = 0;
		$batch   = array();
		$columns = array(
			'id' => 'd', 'airport_id' => 'd', 'length_ft' => 'd', 'width_ft' => 'd', 'surface' => 's', 'lighted' => 'd',
			'closed' => 'd', 'le_ident' => 's', 'le_heading' => 'f', 'he_ident' => 's', 'he_heading' => 'f', 'last_seen' => 'd',
		);
		$required = array( 'id', 'airport_ref', 'length_ft', 'width_ft', 'surface', 'lighted', 'closed', 'le_ident', 'le_heading_degT', 'he_ident', 'he_heading_degT' );

		foreach ( $this->rows( $file, $required ) as $r ) {
			if ( ! isset( $airport_ids[ (int) $r['airport_ref'] ] ) ) {
				continue;
			}
			$batch[] = array(
				'id'         => (int) $r['id'],
				'airport_id' => (int) $r['airport_ref'],
				'length_ft'  => '' === $r['length_ft'] ? null : (int) $r['length_ft'],
				'width_ft'   => '' === $r['width_ft'] ? null : (int) $r['width_ft'],
				'surface'    => $r['surface'] ? substr( $r['surface'], 0, 60 ) : null,
				'lighted'    => (int) $r['lighted'] ? 1 : 0,
				'closed'     => (int) $r['closed'] ? 1 : 0,
				'le_ident'   => $r['le_ident'] ? substr( $r['le_ident'], 0, 8 ) : null,
				'le_heading' => is_numeric( $r['le_heading_degT'] ) ? (float) $r['le_heading_degT'] : null,
				'he_ident'   => $r['he_ident'] ? substr( $r['he_ident'], 0, 8 ) : null,
				'he_heading' => is_numeric( $r['he_heading_degT'] ) ? (float) $r['he_heading_degT'] : null,
				'last_seen'  => $this->run_id,
			);
			++$n;
			if ( count( $batch ) >= self::BATCH ) {
				$this->upsert( $t['runways'], $columns, $batch );
				$batch = array();
			}
		}
		$this->upsert( $t['runways'], $columns, $batch );
		$this->log( "Runways imported: {$n}" );
		return $n;
	}

	private function import_frequencies( $file, array $airport_ids ) {
		$t        = JP_Installer::tables();
		$n        = 0;
		$batch    = array();
		$columns  = array( 'id' => 'd', 'airport_id' => 'd', 'type' => 's', 'description' => 's', 'mhz' => 'f', 'last_seen' => 'd' );
		$required = array( 'id', 'airport_ref', 'type', 'description', 'frequency_mhz' );

		foreach ( $this->rows( $file, $required ) as $r ) {
			if ( ! isset( $airport_ids[ (int) $r['airport_ref'] ] ) ) {
				continue;
			}
			$batch[] = array(
				'id'          => (int) $r['id'],
				'airport_id'  => (int) $r['airport_ref'],
				'type'        => $r['type'] ? substr( $r['type'], 0, 30 ) : null,
				'description' => $r['description'] ? substr( $r['description'], 0, 150 ) : null,
				'mhz'         => is_numeric( $r['frequency_mhz'] ) ? (float) $r['frequency_mhz'] : null,
				'last_seen'   => $this->run_id,
			);
			++$n;
			if ( count( $batch ) >= self::BATCH ) {
				$this->upsert( $t['frequencies'], $columns, $batch );
				$batch = array();
			}
		}
		$this->upsert( $t['frequencies'], $columns, $batch );
		$this->log( "Frequencies imported: {$n}" );
		return $n;
	}

	/* --------------------------------------------------------------- helpers */

	public static function make_slug( $name, $ident ) {
		$base = sanitize_title( remove_accents( $name ) );
		$base = substr( $base, 0, 150 );
		return trim( $base . '-' . strtolower( sanitize_title( $ident ) ), '-' );
	}

	/**
	 * Multi-row INSERT … ON DUPLICATE KEY UPDATE with proper NULL handling.
	 */
	private function upsert( $table, array $columns, array $rows ) {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		$values = array();
		foreach ( $rows as $row ) {
			$parts = array();
			foreach ( $columns as $col => $fmt ) {
				$v = $row[ $col ];
				if ( null === $v ) {
					$parts[] = 'NULL';
				} elseif ( 'd' === $fmt ) {
					$parts[] = (string) (int) $v;
				} elseif ( 'f' === $fmt ) {
					$parts[] = sprintf( '%.7F', (float) $v );
				} else {
					$parts[] = "'" . esc_sql( $v ) . "'";
				}
			}
			$values[] = '(' . implode( ',', $parts ) . ')';
		}
		$cols    = array_keys( $columns );
		$updates = array();
		foreach ( $cols as $c ) {
			if ( 'id' !== $c ) {
				$updates[] = "`{$c}`=VALUES(`{$c}`)";
			}
		}
		$sql = "INSERT INTO {$table} (`" . implode( '`,`', $cols ) . '`) VALUES ' . implode( ',', $values )
			. ' ON DUPLICATE KEY UPDATE ' . implode( ',', $updates );

		if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- values escaped above.
			throw new Exception( "Database error on {$table}: " . $wpdb->last_error );
		}
	}

	private function delete_stale() {
		global $wpdb;
		$t       = JP_Installer::tables();
		$deleted = 0;
		foreach ( array( 'frequencies', 'runways', 'airports' ) as $k ) {
			$deleted += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t[$k]} WHERE last_seen <> %d", $this->run_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$this->log( "Stale rows removed: {$deleted}" );
		return $deleted;
	}

	private function update_max_runway() {
		global $wpdb;
		$t = JP_Installer::tables();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$t['airports']} SET max_runway_ft = NULL" );
		$wpdb->query(
			"UPDATE {$t['airports']} a
			 JOIN ( SELECT airport_id, MAX(length_ft) AS m FROM {$t['runways']} WHERE closed = 0 GROUP BY airport_id ) r
			   ON r.airport_id = a.id
			 SET a.max_runway_ft = r.m"
		);
		// phpcs:enable
	}

	public static function last_sync() {
		return get_option( self::LAST_SYNC, array() );
	}
}
