<?php
/**
 * Live METAR/TAF from the NOAA Aviation Weather Center Data API (free, no key).
 * https://aviationweather.gov/data/api/
 */

defined( 'ABSPATH' ) || exit;

class JP_Weather {

	const API = 'https://aviationweather.gov/api/data/';

	/**
	 * @return array|null Decoded METAR record, or null when the station has none.
	 */
	public static function metar( $icao ) {
		return self::fetch( 'metar', $icao );
	}

	public static function taf( $icao ) {
		return self::fetch( 'taf', $icao );
	}

	private static function fetch( $product, $icao ) {
		$icao = strtoupper( (string) $icao );
		if ( ! JP_Settings::get( 'weather_enabled' ) || ! preg_match( '/^[A-Z0-9]{4}$/', $icao ) ) {
			return null;
		}
		$key    = "jp_{$product}_{$icao}";
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return $cached ? $cached : null;
		}

		$url  = add_query_arg( array( 'ids' => $icao, 'format' => 'json' ), self::API . $product );
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'    => 6,
				'user-agent' => 'JetPlusAirports/' . JP_AIRPORTS_VERSION . ' (WordPress)',
			)
		);

		$data = array();
		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$json = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( is_array( $json ) && isset( $json[0] ) && is_array( $json[0] ) ) {
				$data = $json[0];
			}
		}

		// Cache misses too (shorter), so stations without reports don't hit the API on every view.
		$ttl = $data ? (int) JP_Settings::get( 'weather_cache_min' ) * MINUTE_IN_SECONDS : 2 * HOUR_IN_SECONDS;
		if ( is_wp_error( $resp ) ) {
			$ttl = 5 * MINUTE_IN_SECONDS;
		}
		set_transient( $key, $data, $ttl );
		return $data ? $data : null;
	}

	/**
	 * Human-readable summary lines from a METAR JSON record.
	 */
	public static function summarize( array $m ) {
		$out = array();
		if ( isset( $m['fltCat'] ) && '' !== $m['fltCat'] ) {
			$out['category'] = $m['fltCat'];
		}
		if ( isset( $m['wdir'], $m['wspd'] ) ) {
			$dir          = is_numeric( $m['wdir'] ) ? sprintf( '%03d°', $m['wdir'] ) : (string) $m['wdir'];
			$gust         = ! empty( $m['wgst'] ) ? ' G' . (int) $m['wgst'] : '';
			$out['wind']  = 0 === (int) $m['wspd'] ? __( 'Calm', 'jetplus-airports' ) : "{$dir} " . (int) $m['wspd'] . $gust . ' kt';
		}
		if ( isset( $m['visib'] ) && '' !== $m['visib'] ) {
			$out['visibility'] = $m['visib'] . ' SM';
		}
		if ( isset( $m['temp'] ) && is_numeric( $m['temp'] ) ) {
			$out['temperature'] = round( $m['temp'] ) . '°C' . ( isset( $m['dewp'] ) && is_numeric( $m['dewp'] ) ? ' / ' . round( $m['dewp'] ) . '°C ' . __( 'dew point', 'jetplus-airports' ) : '' );
		}
		if ( isset( $m['altim'] ) && is_numeric( $m['altim'] ) ) {
			$out['qnh'] = round( $m['altim'] ) . ' hPa';
		}
		if ( ! empty( $m['clouds'] ) && is_array( $m['clouds'] ) ) {
			$layers = array();
			foreach ( $m['clouds'] as $c ) {
				if ( isset( $c['cover'] ) ) {
					$layers[] = $c['cover'] . ( isset( $c['base'] ) ? ' ' . (int) $c['base'] . ' ft' : '' );
				}
			}
			if ( $layers ) {
				$out['clouds'] = implode( ', ', $layers );
			}
		}
		return $out;
	}
}
