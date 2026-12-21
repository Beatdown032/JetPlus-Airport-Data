<?php
/**
 * Airport page template.
 *
 * Override by copying to: your-theme/jetplus-airports/single-airport.php
 * The current airport is JP_Router::current_airport(). Render sections with JP_View::airport_page().
 */

defined( 'ABSPATH' ) || exit;

$jp_airport = JP_Router::current_airport();

// Build content first so styles/scripts are enqueued before wp_head().
$jp_content = JP_View::airport_page( $jp_airport );

JP_Router::render_in_theme( $jp_content );
