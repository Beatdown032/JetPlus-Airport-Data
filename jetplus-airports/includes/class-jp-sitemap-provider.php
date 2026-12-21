<?php
/**
 * Core WordPress sitemap provider (/wp-sitemap-airports-1.xml) listing indexable airports.
 * Yoast/Rank Math replace core sitemaps; see README for adding these URLs there.
 */

defined( 'ABSPATH' ) || exit;

class JP_Sitemap_Provider extends WP_Sitemaps_Provider {

	const PER_PAGE = 2000;

	public function __construct() {
		$this->name        = 'airports';
		$this->object_type = 'airports';
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		$urls = array();
		foreach ( JP_Repository::indexable_page( (int) $page_num, self::PER_PAGE ) as $slug ) {
			$urls[] = array( 'loc' => JP_Repository::url( (object) array( 'slug' => $slug ) ) );
		}
		return $urls;
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return (int) ceil( JP_Repository::indexable_count() / self::PER_PAGE );
	}
}
