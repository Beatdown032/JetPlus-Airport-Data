<?php
/**
 * Titles, meta description, canonical, robots, Open Graph, JSON-LD and XML sitemap
 * for airport pages. Works standalone and with Yoast SEO / Rank Math.
 */

defined( 'ABSPATH' ) || exit;

class JP_SEO {

	public static function init() {
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_action( 'init', array( __CLASS__, 'register_sitemap' ) );

		// Yoast SEO.
		add_filter( 'wpseo_title', array( __CLASS__, 'title_filter' ) );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'title_filter' ) );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'desc_filter' ) );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'desc_filter' ) );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'canonical_filter' ) );
		add_filter( 'wpseo_opengraph_url', array( __CLASS__, 'canonical_filter' ) );
		add_filter( 'wpseo_robots', array( __CLASS__, 'robots_string_filter' ) );
		// Rank Math.
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'title_filter' ) );
		add_filter( 'rank_math/frontend/description', array( __CLASS__, 'desc_filter' ) );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'canonical_filter' ) );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'robots_array_filter' ) );
	}

	private static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' );
	}

	/* ------------------------------------------------------------ values */

	public static function page_title() {
		$a     = JP_Router::current_airport();
		$brand = JP_Settings::get( 'brand_name' );
		if ( $a ) {
			$code = trim( ( $a->icao ?: '' ) . ( $a->iata ? '/' . $a->iata : '' ), '/' );
			/* translators: 1: airport name, 2: codes, 3: brand */
			return sprintf( __( '%1$s%2$s – Airport Information & Private Jet Handling | %3$s', 'jetplus-airports' ), $a->name, $code ? " ({$code})" : '', $brand );
		}
		/* translators: %s: brand */
		return sprintf( __( 'Airport Directory | %s', 'jetplus-airports' ), $brand );
	}

	public static function description() {
		$a = JP_Router::current_airport();
		return $a ? JP_View::meta_description( $a ) : __( 'Search airports worldwide: runways, radio frequencies, live weather and private jet handling.', 'jetplus-airports' );
	}

	public static function canonical() {
		$a = JP_Router::current_airport();
		return $a ? JP_Repository::url( $a ) : home_url( user_trailingslashit( JP_Settings::get( 'base_slug' ) ) );
	}

	public static function noindex() {
		$a = JP_Router::current_airport();
		if ( $a ) {
			return ! JP_Repository::is_indexable( $a );
		}
		return ! empty( $_GET['q'] ); // phpcs:ignore WordPress.Security.NonceVerification -- search result pages.
	}

	/* ----------------------------------------------------------- filters */

	public static function title( $title ) {
		return JP_Router::is_airport_request() && ! is_404() ? self::page_title() : $title;
	}

	public static function title_filter( $v ) {
		return JP_Router::is_airport_request() && ! is_404() ? self::page_title() : $v;
	}

	public static function desc_filter( $v ) {
		return JP_Router::is_airport_request() && ! is_404() ? self::description() : $v;
	}

	public static function canonical_filter( $v ) {
		return JP_Router::is_airport_request() && ! is_404() ? self::canonical() : $v;
	}

	public static function robots( $robots ) {
		if ( JP_Router::is_airport_request() && ! is_404() && self::noindex() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'], $robots['max-image-preview'] );
		}
		return $robots;
	}

	public static function robots_string_filter( $v ) {
		return JP_Router::is_airport_request() && ! is_404() ? ( self::noindex() ? 'noindex, follow' : 'index, follow' ) : $v;
	}

	public static function robots_array_filter( $v ) {
		if ( JP_Router::is_airport_request() && ! is_404() ) {
			$v           = is_array( $v ) ? $v : array();
			$v['index']  = self::noindex() ? 'noindex' : 'index';
			$v['follow'] = 'follow';
		}
		return $v;
	}

	/* --------------------------------------------------------------- head */

	public static function head() {
		if ( ! JP_Router::is_airport_request() || is_404() ) {
			return;
		}
		if ( ! self::seo_plugin_active() ) {
			printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( self::description() ) );
			printf( "<link rel=\"canonical\" href=\"%s\">\n", esc_url( self::canonical() ) );
			printf( "<meta property=\"og:type\" content=\"website\">\n<meta property=\"og:title\" content=\"%s\">\n<meta property=\"og:description\" content=\"%s\">\n<meta property=\"og:url\" content=\"%s\">\n", esc_attr( self::page_title() ), esc_attr( self::description() ), esc_url( self::canonical() ) );
		}

		$a = JP_Router::current_airport();
		if ( ! $a ) {
			return;
		}
		$ld = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Airport',
			'name'     => $a->name,
			'url'      => JP_Repository::url( $a ),
			'geo'      => array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $a->lat,
				'longitude' => (float) $a->lon,
			),
			'address'  => array_filter(
				array(
					'@type'           => 'PostalAddress',
					'addressLocality' => $a->municipality,
					'addressRegion'   => $a->region_name,
					'addressCountry'  => $a->iso_country,
				)
			),
		);
		if ( $a->icao ) {
			$ld['icaoCode'] = $a->icao;
		}
		if ( $a->iata ) {
			$ld['iataCode'] = $a->iata;
		}
		if ( null !== $a->elevation_ft ) {
			$ld['geo']['elevation'] = round( $a->elevation_ft * 0.3048 ) . ' m';
		}
		$same = array_filter( array( $a->wikipedia_link, $a->home_link ) );
		if ( $same ) {
			$ld['sameAs'] = array_values( $same );
		}
		$ld = apply_filters( 'jp_airports_json_ld', $ld, $a );
		echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}

	/* ------------------------------------------------------------ sitemap */

	public static function register_sitemap() {
		if ( function_exists( 'wp_register_sitemap_provider' ) && class_exists( 'WP_Sitemaps_Provider' ) ) {
			require_once JP_AIRPORTS_DIR . 'includes/class-jp-sitemap-provider.php';
			wp_register_sitemap_provider( 'airports', new JP_Sitemap_Provider() );
		}
	}
}
