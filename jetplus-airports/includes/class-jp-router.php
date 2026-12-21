<?php
/**
 * Virtual pages: /{base}/{slug}/ for each airport and /{base}/ for the directory.
 * No posts are created; pages are rendered from the custom tables.
 */

defined( 'ABSPATH' ) || exit;

class JP_Router {

	/** @var object|null Airport for the current request. */
	private static $airport = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_query', array( __CLASS__, 'parse_query' ) );
		add_filter( 'pre_handle_404', array( __CLASS__, 'pre_handle_404' ), 10, 2 );
		add_filter( 'posts_pre_query', array( __CLASS__, 'skip_main_query' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'redirect_canonical' ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'update_option_' . JP_Settings::OPTION, array( __CLASS__, 'flag_flush' ), 10, 2 );
	}

	public static function add_rewrite_rules() {
		$base = preg_quote( JP_Settings::get( 'base_slug' ), '#' );
		add_rewrite_rule( "^{$base}/([^/]+)/?$", 'index.php?jp_airport=$matches[1]', 'top' );
		add_rewrite_rule( "^{$base}/?$", 'index.php?jp_airport_index=1', 'top' );
	}

	public static function flag_flush( $old, $new ) {
		if ( ( $old['base_slug'] ?? '' ) !== ( $new['base_slug'] ?? '' ) ) {
			update_option( 'jp_airports_flush_rules', 1 );
		}
	}

	public static function maybe_flush() {
		if ( get_option( 'jp_airports_flush_rules' ) ) {
			delete_option( 'jp_airports_flush_rules' );
			flush_rewrite_rules( false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = 'jp_airport';
		$vars[] = 'jp_airport_index';
		return $vars;
	}

	public static function is_airport_request( $query = null ) {
		$query = $query ? $query : $GLOBALS['wp_query'];
		return $query instanceof WP_Query && ( $query->get( 'jp_airport' ) || $query->get( 'jp_airport_index' ) );
	}

	/**
	 * Resolves the airport and turns the main query into a neutral, non-home, non-404 query.
	 */
	public static function parse_query( $query ) {
		if ( ! $query->is_main_query() || ! self::is_airport_request( $query ) ) {
			return;
		}
		$query->is_home     = false;
		$query->is_archive  = false;
		$query->is_singular = false;
		$query->is_page     = false;

		$slug = $query->get( 'jp_airport' );
		if ( $slug ) {
			self::$airport = JP_Repository::get_by_slug( sanitize_title( $slug ) );
		}
	}

	/** Do not run a posts query for our pages. */
	public static function skip_main_query( $posts, $query ) {
		if ( $query->is_main_query() && self::is_airport_request( $query ) ) {
			$query->found_posts   = 0;
			$query->max_num_pages = 0;
			return array();
		}
		return $posts;
	}

	public static function pre_handle_404( $handled, $query ) {
		if ( self::is_airport_request( $query ) && ( self::$airport || $query->get( 'jp_airport_index' ) ) ) {
			status_header( 200 );
			return true;
		}
		return $handled;
	}

	/**
	 * /airport/omdb/ or /airport/dxb/ → 301 to the canonical slug. Unknown → 404.
	 */
	public static function template_redirect() {
		global $wp_query;
		$slug = get_query_var( 'jp_airport' );
		if ( ! $slug || self::$airport ) {
			return;
		}
		$by_code = JP_Repository::get_by_code( $slug );
		if ( $by_code ) {
			wp_safe_redirect( JP_Repository::url( $by_code ), 301 );
			exit;
		}
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	public static function redirect_canonical( $url ) {
		return self::is_airport_request() ? false : $url;
	}

	public static function template_include( $template ) {
		if ( ! self::is_airport_request() || is_404() ) {
			return $template;
		}
		$file  = self::$airport ? 'single-airport.php' : 'airport-directory.php';
		$theme = locate_template( array( 'jetplus-airports/' . $file ) );
		return $theme ? $theme : JP_AIRPORTS_DIR . 'templates/' . $file;
	}

	public static function body_class( $classes ) {
		if ( self::$airport ) {
			$classes[] = 'jp-airport-page';
			$classes[] = 'jp-airport-' . sanitize_html_class( strtolower( self::$airport->ident ) );
		} elseif ( self::is_airport_request() ) {
			$classes[] = 'jp-airport-directory';
		}
		return $classes;
	}

	/** @return object|null */
	public static function current_airport() {
		return self::$airport;
	}

	/**
	 * Wraps plugin content in the active theme's header/footer (classic or block theme).
	 */
	public static function render_in_theme( $content ) {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			// Render template parts before wp_head so their block styles are enqueued in time.
			ob_start();
			block_template_part( 'header' );
			$header = ob_get_clean();
			ob_start();
			block_template_part( 'footer' );
			$footer = ob_get_clean();
			?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php echo $header; // phpcs:ignore WordPress.Security.EscapeOutput ?>
<main class="jp-main wp-block-group is-layout-constrained has-global-padding"><div class="alignwide"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput ?></div></main>
<?php echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
			<?php
			return;
		}

		get_header();
		echo '<main id="primary" class="site-main jp-main">' . $content . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput
		get_footer();
	}
}
