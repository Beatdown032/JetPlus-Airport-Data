<?php
/**
 * Plugin settings (single option array).
 */

defined( 'ABSPATH' ) || exit;

class JP_Settings {

	const OPTION = 'jp_airports_settings';

	/** Airport types OurAirports uses. */
	const ALL_TYPES = array( 'large_airport', 'medium_airport', 'small_airport', 'seaplane_base', 'heliport', 'balloonport', 'closed' );

	public static function defaults() {
		return array(
			'source_base_url'      => 'https://raw.githubusercontent.com/davidmegginson/ourairports-data/main/',
			'timezone_source_url'  => 'https://raw.githubusercontent.com/mborsetti/airportsdata/main/airportsdata/airports.csv',
			'import_types'         => array( 'large_airport', 'medium_airport', 'small_airport', 'seaplane_base' ),
			'index_types'          => array( 'large_airport', 'medium_airport' ),
			'index_min_runway_ft'  => 4000,
			'base_slug'            => 'airport',
			'auto_sync'            => 1,
			'weather_enabled'      => 1,
			'weather_cache_min'    => 20,
			'wiki_enabled'         => 1,
			'lead_email'           => get_option( 'admin_email' ),
			'lead_form_shortcode'  => '',
			'brand_name'           => get_bloginfo( 'name' ),
			'delete_on_uninstall'  => 0,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function sanitize( $input ) {
		$d   = self::defaults();
		$out = array();

		$out['source_base_url']     = esc_url_raw( trailingslashit( $input['source_base_url'] ?? $d['source_base_url'] ) );
		$out['timezone_source_url'] = esc_url_raw( $input['timezone_source_url'] ?? $d['timezone_source_url'] );

		foreach ( array( 'import_types', 'index_types' ) as $k ) {
			$v         = isset( $input[ $k ] ) && is_array( $input[ $k ] ) ? $input[ $k ] : array();
			$out[ $k ] = array_values( array_intersect( self::ALL_TYPES, array_map( 'sanitize_key', $v ) ) );
		}
		if ( empty( $out['import_types'] ) ) {
			$out['import_types'] = $d['import_types'];
		}

		$out['index_min_runway_ft'] = max( 0, (int) ( $input['index_min_runway_ft'] ?? $d['index_min_runway_ft'] ) );
		$slug                       = sanitize_title( $input['base_slug'] ?? '' );
		$out['base_slug']           = $slug ? $slug : $d['base_slug'];
		$out['weather_cache_min']   = min( 180, max( 5, (int) ( $input['weather_cache_min'] ?? $d['weather_cache_min'] ) ) );

		foreach ( array( 'auto_sync', 'weather_enabled', 'wiki_enabled', 'delete_on_uninstall' ) as $k ) {
			$out[ $k ] = empty( $input[ $k ] ) ? 0 : 1;
		}

		$email               = sanitize_email( $input['lead_email'] ?? '' );
		$out['lead_email']   = is_email( $email ) ? $email : $d['lead_email'];
		$out['lead_form_shortcode'] = sanitize_text_field( $input['lead_form_shortcode'] ?? '' );
		$out['brand_name']   = sanitize_text_field( $input['brand_name'] ?? $d['brand_name'] );

		return $out;
	}
}
