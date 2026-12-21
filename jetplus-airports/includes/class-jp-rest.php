<?php
/**
 * Public read-only REST API.
 *
 * GET /wp-json/jetplus/v1/airports?search=dubai&limit=10
 * GET /wp-json/jetplus/v1/airports/OMDB
 */

defined( 'ABSPATH' ) || exit;

class JP_REST {

	const NS = 'jetplus/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/airports',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit'  => array(
						'type'    => 'integer',
						'default' => 10,
						'minimum' => 1,
						'maximum' => 50,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/airports/(?P<code>[A-Za-z0-9-]{2,16})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'single' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function search( WP_REST_Request $req ) {
		$rows = JP_Repository::search( $req['search'], (int) $req['limit'] );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'           => (int) $r->id,
				'name'         => $r->name,
				'icao'         => $r->icao,
				'iata'         => $r->iata,
				'ident'        => $r->ident,
				'type'         => $r->type,
				'municipality' => $r->municipality,
				'country'      => $r->iso_country,
				'url'          => JP_Repository::url( $r ),
			);
		}
		$resp = rest_ensure_response( $out );
		$resp->header( 'Cache-Control', 'public, max-age=3600' );
		return $resp;
	}

	public static function single( WP_REST_Request $req ) {
		$a = JP_Repository::get_by_code( $req['code'] );
		if ( ! $a ) {
			return new WP_Error( 'jp_not_found', __( 'Airport not found.', 'jetplus-airports' ), array( 'status' => 404 ) );
		}
		$data = array(
			'id'                => (int) $a->id,
			'ident'             => $a->ident,
			'icao'              => $a->icao,
			'iata'              => $a->iata,
			'name'              => $a->name,
			'type'              => $a->type,
			'lat'               => (float) $a->lat,
			'lon'               => (float) $a->lon,
			'elevation_ft'      => null === $a->elevation_ft ? null : (int) $a->elevation_ft,
			'municipality'      => $a->municipality,
			'region'            => $a->region_name,
			'country'           => $a->iso_country,
			'country_name'      => $a->country_name,
			'timezone'          => $a->timezone,
			'scheduled_service' => (bool) $a->scheduled_service,
			'longest_runway_ft' => $a->max_runway_ft ? (int) $a->max_runway_ft : null,
			'url'               => JP_Repository::url( $a ),
			'runways'           => array_map(
				static function ( $r ) {
					return array(
						'ident'     => trim( $r->le_ident . '/' . $r->he_ident, '/' ),
						'length_ft' => $r->length_ft ? (int) $r->length_ft : null,
						'width_ft'  => $r->width_ft ? (int) $r->width_ft : null,
						'surface'   => $r->surface,
						'lighted'   => (bool) $r->lighted,
						'closed'    => (bool) $r->closed,
					);
				},
				JP_Repository::runways( (int) $a->id )
			),
			'frequencies'       => array_map(
				static function ( $f ) {
					return array(
						'type'        => $f->type,
						'description' => $f->description,
						'mhz'         => null === $f->mhz ? null : (float) $f->mhz,
					);
				},
				JP_Repository::frequencies( (int) $a->id )
			),
			'source'            => 'OurAirports (public domain)',
		);
		$resp = rest_ensure_response( apply_filters( 'jp_airports_rest_airport', $data, $a ) );
		$resp->header( 'Cache-Control', 'public, max-age=3600' );
		return $resp;
	}
}
