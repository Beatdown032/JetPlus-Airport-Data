<?php
/**
 * Shortcodes for use in any page, post or Shortcode block.
 *
 * [jetplus_airport code="OMDB" show="facts,runways,weather"]
 * [jetplus_airport_weather code="OMDB"]
 * [jetplus_airport_search placeholder="Where are you flying?"]
 * [jetplus_featured_airports limit="24"]
 */

defined( 'ABSPATH' ) || exit;

class JP_Shortcodes {

	public static function init() {
		add_shortcode( 'jetplus_airport', array( __CLASS__, 'airport' ) );
		add_shortcode( 'jetplus_airport_weather', array( __CLASS__, 'weather' ) );
		add_shortcode( 'jetplus_airport_search', array( __CLASS__, 'search' ) );
		add_shortcode( 'jetplus_featured_airports', array( __CLASS__, 'featured' ) );
	}

	public static function airport( $atts ) {
		$atts = shortcode_atts(
			array(
				'code' => '',
				'show' => 'facts,runways,frequencies,weather,map',
			),
			$atts,
			'jetplus_airport'
		);
		$a = JP_Repository::get_by_code( $atts['code'] );
		if ( ! $a ) {
			return current_user_can( 'edit_posts' ) ? '<p class="jp-notice">' . esc_html( sprintf( /* translators: %s: code */ __( 'Airport “%s” not found.', 'jetplus-airports' ), $atts['code'] ) ) . '</p>' : '';
		}
		$html  = '<h3 class="jp-embed-title"><a href="' . esc_url( JP_Repository::url( $a ) ) . '">' . esc_html( $a->name ) . '</a></h3>';
		$html .= JP_View::airport_sections( $a, explode( ',', $atts['show'] ) );
		return $html;
	}

	public static function weather( $atts ) {
		$atts = shortcode_atts( array( 'code' => '' ), $atts, 'jetplus_airport_weather' );
		$a    = JP_Repository::get_by_code( $atts['code'] );
		return $a ? JP_View::airport_sections( $a, array( 'weather' ) ) : '';
	}

	public static function search( $atts ) {
		$atts = shortcode_atts( array( 'placeholder' => '' ), $atts, 'jetplus_airport_search' );
		return JP_View::search_form( '', $atts['placeholder'] );
	}

	public static function featured( $atts ) {
		$atts = shortcode_atts( array( 'limit' => 24 ), $atts, 'jetplus_featured_airports' );
		JP_View::enqueue();
		return JP_View::airport_list( JP_Repository::featured( max( 1, (int) $atts['limit'] ) ), '' );
	}
}
