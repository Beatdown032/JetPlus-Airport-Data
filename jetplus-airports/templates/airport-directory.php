<?php
/**
 * Airport directory / search page (/{base}/).
 *
 * Override by copying to: your-theme/jetplus-airports/airport-directory.php
 */

defined( 'ABSPATH' ) || exit;

$jp_q       = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$jp_content = '<article class="jp-airport">' . JP_View::directory_page( $jp_q ) . '</article>';

JP_Router::render_in_theme( $jp_content );
