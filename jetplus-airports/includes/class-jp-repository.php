<?php
/**
 * Read/write access to airport data. All SQL lives here.
 */

defined( 'ABSPATH' ) || exit;

class JP_Repository {

	const OVERRIDE_FIELDS = array( 'description', 'services', 'handling_notes', 'fbo_info', 'fuel', 'customs', 'opening_hours', 'slot_ppr_notes', 'hero_image_id', 'is_featured', 'noindex' );

	private static function t( $k ) {
		$t = JP_Installer::tables();
		return $t[ $k ];
	}

	/* ------------------------------------------------------------- lookups */

	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'airports' ) . ' WHERE id = %d', $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function get_by_slug( $slug ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'airports' ) . ' WHERE slug = %s ORDER BY id LIMIT 1', $slug ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Finds an airport by ICAO, IATA, OurAirports ident or GPS/local code (in that order of preference).
	 */
	public static function get_by_code( $code ) {
		global $wpdb;
		$code = strtoupper( trim( (string) $code, " \t\n\r\0\x0B" ) );
		if ( '' === $code || ! preg_match( '/^[A-Z0-9-]{2,16}$/', $code ) ) {
			return null;
		}
		$a   = self::t( 'airports' );
		$sql = $wpdb->prepare(
			"SELECT * FROM {$a} WHERE icao = %s OR iata = %s OR ident = %s OR gps_code = %s
			 ORDER BY (icao = %s) DESC, (iata = %s) DESC, (ident = %s) DESC,
			          FIELD(type,'large_airport','medium_airport','small_airport','seaplane_base','heliport','balloonport','closed')
			 LIMIT 1",
			$code, $code, $code, $code, $code, $code, $code
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::hydrate( $wpdb->get_row( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function runways( $airport_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'runways' ) . ' WHERE airport_id = %d ORDER BY closed ASC, length_ft DESC', $airport_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function frequencies( $airport_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'frequencies' ) . ' WHERE airport_id = %d ORDER BY type, mhz', $airport_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Nearby airports in nautical miles (bounding box pre-filter, then great-circle distance).
	 */
	public static function nearby( $airport, $radius_nm = 100, $limit = 8, array $types = array( 'large_airport', 'medium_airport' ) ) {
		global $wpdb;
		$lat  = (float) $airport->lat;
		$lon  = (float) $airport->lon;
		$dlat = $radius_nm / 60;
		$dlon = $radius_nm / max( 1, 60 * cos( deg2rad( $lat ) ) );
		$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$a    = self::t( 'airports' );

		$params = array_merge(
			array( $lat, $lon, $lat, $lat - $dlat, $lat + $dlat, $lon - $dlon, $lon + $dlon, (int) $airport->id ),
			$types,
			array( (float) $radius_nm, (int) $limit )
		);
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$sql = $wpdb->prepare(
			"SELECT id, ident, icao, iata, name, slug, type, municipality, iso_country, max_runway_ft,
			        3440.065 * ACOS( LEAST( 1, COS(RADIANS(%f)) * COS(RADIANS(lat)) * COS(RADIANS(lon) - RADIANS(%f))
			                              + SIN(RADIANS(%f)) * SIN(RADIANS(lat)) ) ) AS distance_nm
			 FROM {$a}
			 WHERE lat BETWEEN %f AND %f AND lon BETWEEN %f AND %f AND id <> %d AND type IN ({$in})
			 HAVING distance_nm <= %f
			 ORDER BY distance_nm
			 LIMIT %d",
			$params
		);
		// phpcs:enable
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Search by code or name. Codes rank first, then larger airports.
	 */
	public static function search( $q, $limit = 10, $offset = 0, array $types = array() ) {
		global $wpdb;
		$q = trim( (string) $q, " \t\n\r\0\x0B" );
		if ( mb_strlen( $q ) < 2 ) {
			return array();
		}
		$a     = self::t( 'airports' );
		$code  = strtoupper( $q );
		$like  = '%' . $wpdb->esc_like( $q ) . '%';
		$start = $wpdb->esc_like( $q ) . '%';
		$where = '';
		if ( $types ) {
			$where = ' AND type IN (' . implode( ',', array_map( static function ( $t ) use ( $wpdb ) {
				return $wpdb->prepare( '%s', $t );
			}, $types ) ) . ')';
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			"SELECT id, ident, icao, iata, name, slug, type, municipality, iso_country, country_name
			 FROM {$a}
			 WHERE ( icao = %s OR iata = %s OR ident = %s OR name LIKE %s OR municipality LIKE %s ){$where}
			 ORDER BY (icao = %s OR iata = %s OR ident = %s) DESC,
			          FIELD(type,'large_airport','medium_airport','small_airport','seaplane_base','heliport','balloonport','closed'),
			          (name LIKE %s) DESC, name
			 LIMIT %d OFFSET %d",
			$code, $code, $code, $like, $start, $code, $code, $code, $start, (int) $limit, (int) $offset
		);
		// phpcs:enable
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function count( array $types = array() ) {
		global $wpdb;
		$a = self::t( 'airports' );
		if ( ! $types ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$a}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$a} WHERE type IN ({$in})", $types ) ); // phpcs:ignore WordPress.DB
	}

	public static function counts_by_type() {
		global $wpdb;
		$a = self::t( 'airports' );
		return $wpdb->get_results( "SELECT type, COUNT(*) AS n FROM {$a} GROUP BY type ORDER BY n DESC", OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Admin browse list. Returns [ rows, total ].
	 */
	public static function admin_list( $q, $type, $featured_only, $page, $per_page ) {
		global $wpdb;
		$a     = self::t( 'airports' );
		$o     = self::t( 'overrides' );
		$where = array( '1=1' );
		if ( '' !== $q ) {
			$code    = strtoupper( $q );
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where[] = $wpdb->prepare( '(a.icao = %s OR a.iata = %s OR a.ident = %s OR a.name LIKE %s OR a.municipality LIKE %s)', $code, $code, $code, $like, $like );
		}
		if ( $type ) {
			$where[] = $wpdb->prepare( 'a.type = %s', $type );
		}
		if ( $featured_only ) {
			$where[] = 'o.airport_id IS NOT NULL';
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$a} a LEFT JOIN {$o} o ON o.airport_id = a.id WHERE {$w}" );
		$rows  = $wpdb->get_results(
			"SELECT a.id, a.ident, a.icao, a.iata, a.name, a.slug, a.type, a.municipality, a.iso_country, a.max_runway_ft,
			        o.airport_id AS has_override, o.is_featured, o.noindex
			 FROM {$a} a LEFT JOIN {$o} o ON o.airport_id = a.id
			 WHERE {$w}
			 ORDER BY FIELD(a.type,'large_airport','medium_airport','small_airport','seaplane_base','heliport','balloonport','closed'), a.name
			 " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, max( 0, ( $page - 1 ) * $per_page ) )
		);
		// phpcs:enable
		return array( $rows, $total );
	}

	/* ------------------------------------------------------------- indexing */

	/**
	 * SQL condition (on alias a = airports, o = overrides) for pages that should be indexed.
	 */
	public static function indexable_sql() {
		global $wpdb;
		$s     = JP_Settings::all();
		$conds = array( 'o.is_featured = 1' );
		if ( $s['index_types'] ) {
			$conds[] = 'a.type IN (' . implode( ',', array_map( static function ( $t ) use ( $wpdb ) {
				return $wpdb->prepare( '%s', $t );
			}, $s['index_types'] ) ) . ')';
		}
		if ( $s['index_min_runway_ft'] > 0 ) {
			$conds[] = $wpdb->prepare( "(a.type <> 'closed' AND a.max_runway_ft >= %d)", $s['index_min_runway_ft'] );
		}
		return '(' . implode( ' OR ', $conds ) . ') AND COALESCE(o.noindex, 0) = 0';
	}

	public static function is_indexable( $airport ) {
		$s = JP_Settings::all();
		if ( ! empty( $airport->override['noindex'] ) ) {
			return false;
		}
		if ( ! empty( $airport->override['is_featured'] ) || in_array( $airport->type, $s['index_types'], true ) ) {
			return true;
		}
		return $s['index_min_runway_ft'] > 0 && 'closed' !== $airport->type && (int) $airport->max_runway_ft >= $s['index_min_runway_ft'];
	}

	public static function indexable_page( $page, $per_page ) {
		global $wpdb;
		$a = self::t( 'airports' );
		$o = self::t( 'overrides' );
		$sql = "SELECT a.slug FROM {$a} a LEFT JOIN {$o} o ON o.airport_id = a.id WHERE " . self::indexable_sql()
			. $wpdb->prepare( ' ORDER BY a.id LIMIT %d OFFSET %d', $per_page, max( 0, ( $page - 1 ) * $per_page ) );
		return $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function indexable_count() {
		global $wpdb;
		$a = self::t( 'airports' );
		$o = self::t( 'overrides' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$a} a LEFT JOIN {$o} o ON o.airport_id = a.id WHERE " . self::indexable_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/* ------------------------------------------------------------ overrides */

	public static function get_override( $airport_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'overrides' ) . ' WHERE airport_id = %d', $airport_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $row ? $row : array();
	}

	public static function save_override( $airport_id, array $data ) {
		global $wpdb;
		$row = array( 'airport_id' => (int) $airport_id );
		foreach ( self::OVERRIDE_FIELDS as $f ) {
			$row[ $f ] = $data[ $f ] ?? null;
		}
		$row['hero_image_id'] = $row['hero_image_id'] ? (int) $row['hero_image_id'] : null;
		$row['is_featured']   = empty( $row['is_featured'] ) ? 0 : 1;
		$row['noindex']       = empty( $row['noindex'] ) ? 0 : 1;
		$row['updated_by']    = get_current_user_id();
		$row['updated_at']    = current_time( 'mysql', true );
		$ok = false !== $wpdb->replace( self::t( 'overrides' ), $row );
		do_action( 'jp_airports_override_saved', (int) $airport_id, $row );
		return $ok;
	}

	public static function featured( $limit = 50 ) {
		global $wpdb;
		$a = self::t( 'airports' );
		$o = self::t( 'overrides' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT a.* FROM {$a} a JOIN {$o} o ON o.airport_id = a.id WHERE o.is_featured = 1 ORDER BY a.name LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* --------------------------------------------------------------- helpers */

	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row->override = self::get_override( (int) $row->id );
		return apply_filters( 'jp_airports_airport', $row );
	}

	public static function type_label( $type ) {
		$labels = array(
			'large_airport'  => __( 'Large airport', 'jetplus-airports' ),
			'medium_airport' => __( 'Medium airport', 'jetplus-airports' ),
			'small_airport'  => __( 'Small airport', 'jetplus-airports' ),
			'seaplane_base'  => __( 'Seaplane base', 'jetplus-airports' ),
			'heliport'       => __( 'Heliport', 'jetplus-airports' ),
			'balloonport'    => __( 'Balloon port', 'jetplus-airports' ),
			'closed'         => __( 'Closed', 'jetplus-airports' ),
		);
		return $labels[ $type ] ?? $type;
	}

	public static function url( $airport ) {
		return home_url( user_trailingslashit( JP_Settings::get( 'base_slug' ) . '/' . $airport->slug ) );
	}
}
