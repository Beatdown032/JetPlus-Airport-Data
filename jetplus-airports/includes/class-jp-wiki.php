<?php
/**
 * Wikipedia summary + lead image for an airport (CC BY-SA text; attribution is rendered).
 */

defined( 'ABSPATH' ) || exit;

class JP_Wiki {

	/**
	 * @return array|null { extract, title, url, thumbnail }
	 */
	public static function summary( $airport ) {
		if ( ! JP_Settings::get( 'wiki_enabled' ) || empty( $airport->wikipedia_link ) ) {
			return null;
		}
		$parts = wp_parse_url( $airport->wikipedia_link );
		if ( empty( $parts['host'] ) || ! preg_match( '/^([a-z-]+)\.wikipedia\.org$/', $parts['host'], $m ) || empty( $parts['path'] ) || 0 !== strpos( $parts['path'], '/wiki/' ) ) {
			return null;
		}
		$lang  = $m[1];
		$title = substr( $parts['path'], 6 );
		$key   = 'jp_wiki_' . md5( $lang . $title );

		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return $cached ? $cached : null;
		}

		$resp = wp_remote_get(
			"https://{$lang}.wikipedia.org/api/rest_v1/page/summary/" . rawurlencode( rawurldecode( $title ) ),
			array(
				'timeout'    => 5,
				'user-agent' => 'JetPlusAirports/' . JP_AIRPORTS_VERSION . ' (WordPress)',
			)
		);

		$data = array();
		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$j = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( is_array( $j ) && ! empty( $j['extract'] ) && ( $j['type'] ?? '' ) !== 'disambiguation' ) {
				$data = array(
					'extract'   => $j['extract'],
					'title'     => $j['title'] ?? '',
					'url'       => $j['content_urls']['desktop']['page'] ?? $airport->wikipedia_link,
					'thumbnail' => $j['thumbnail']['source'] ?? '',
				);
			}
		}
		set_transient( $key, $data, is_wp_error( $resp ) ? HOUR_IN_SECONDS : 30 * DAY_IN_SECONDS );
		return $data ? $data : null;
	}
}
