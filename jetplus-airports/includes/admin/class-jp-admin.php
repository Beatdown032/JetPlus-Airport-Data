<?php
/**
 * Admin screens: airport list + override editor, sync status, settings.
 */

defined( 'ABSPATH' ) || exit;

class JP_Admin {

	const SLUG = 'jp-airports';

	/** Capability for editing airport content (filterable). Settings/sync need manage_options. */
	public static function edit_cap() {
		return apply_filters( 'jp_airports_edit_capability', 'edit_others_posts' );
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_jp_airports_save', array( __CLASS__, 'save_override' ) );
		add_action( 'admin_post_jp_airports_sync', array( __CLASS__, 'sync_now' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'empty_notice' ) );
	}

	public static function menu() {
		add_menu_page( __( 'Airports', 'jetplus-airports' ), __( 'Airports', 'jetplus-airports' ), self::edit_cap(), self::SLUG, array( __CLASS__, 'page_airports' ), 'dashicons-airplane', 26 );
		add_submenu_page( self::SLUG, __( 'Airports', 'jetplus-airports' ), __( 'All airports', 'jetplus-airports' ), self::edit_cap(), self::SLUG, array( __CLASS__, 'page_airports' ) );
		add_submenu_page( self::SLUG, __( 'Data sync', 'jetplus-airports' ), __( 'Data sync', 'jetplus-airports' ), 'manage_options', self::SLUG . '-sync', array( __CLASS__, 'page_sync' ) );
		add_submenu_page( self::SLUG, __( 'Airport settings', 'jetplus-airports' ), __( 'Settings', 'jetplus-airports' ), 'manage_options', self::SLUG . '-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'jp-airports-admin', JP_AIRPORTS_URL . 'assets/css/admin.css', array(), JP_AIRPORTS_VERSION );
		if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_media();
			wp_enqueue_script( 'jp-airports-admin', JP_AIRPORTS_URL . 'assets/js/admin.js', array( 'jquery' ), JP_AIRPORTS_VERSION, true );
		}
	}

	public static function empty_notice() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, self::SLUG ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( 0 === JP_Repository::count() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'No airport data yet. Run the first sync to import airports.', 'jetplus-airports' ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-sync' ) ) . '">' . esc_html__( 'Go to Data sync', 'jetplus-airports' ) . '</a></p></div>';
		}
	}

	/* ------------------------------------------------------------ list */

	public static function page_airports() {
		if ( isset( $_GET['action'], $_GET['id'] ) && 'edit' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_edit( absint( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$q        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$type     = isset( $_GET['type'] ) && in_array( $_GET['type'], JP_Settings::ALL_TYPES, true ) ? sanitize_key( $_GET['type'] ) : '';
		$edited   = ! empty( $_GET['edited'] );
		$paged    = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		// phpcs:enable
		$per_page = 50;
		list( $rows, $total ) = JP_Repository::admin_list( $q, $type, $edited, $paged, $per_page );
		$pages    = (int) ceil( $total / $per_page );
		$base     = admin_url( 'admin.php?page=' . self::SLUG );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Airports', 'jetplus-airports' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( home_url( user_trailingslashit( JP_Settings::get( 'base_slug' ) ) ) ); ?>" target="_blank"><?php esc_html_e( 'View directory', 'jetplus-airports' ); ?></a>
			<hr class="wp-header-end">
			<form method="get" class="jp-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="search" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Name, city, ICAO, IATA…', 'jetplus-airports' ); ?>">
				<select name="type">
					<option value=""><?php esc_html_e( 'All types', 'jetplus-airports' ); ?></option>
					<?php foreach ( JP_Settings::ALL_TYPES as $t ) : ?>
						<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $type, $t ); ?>><?php echo esc_html( JP_Repository::type_label( $t ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<label><input type="checkbox" name="edited" value="1" <?php checked( $edited ); ?>> <?php esc_html_e( 'With JetPlus content only', 'jetplus-airports' ); ?></label>
				<?php submit_button( __( 'Filter', 'jetplus-airports' ), 'secondary', '', false ); ?>
			</form>
			<p><?php echo esc_html( sprintf( /* translators: %s: count */ _n( '%s airport', '%s airports', $total, 'jetplus-airports' ), number_format_i18n( $total ) ) ); ?></p>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Name', 'jetplus-airports' ); ?></th>
					<th>ICAO</th><th>IATA</th>
					<th><?php esc_html_e( 'Type', 'jetplus-airports' ); ?></th>
					<th><?php esc_html_e( 'Location', 'jetplus-airports' ); ?></th>
					<th><?php esc_html_e( 'Longest runway', 'jetplus-airports' ); ?></th>
					<th><?php esc_html_e( 'JetPlus content', 'jetplus-airports' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No airports found.', 'jetplus-airports' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><strong><a href="<?php echo esc_url( add_query_arg( array( 'action' => 'edit', 'id' => $r->id ), $base ) ); ?>"><?php echo esc_html( $r->name ); ?></a></strong>
							<div class="row-actions"><a href="<?php echo esc_url( add_query_arg( array( 'action' => 'edit', 'id' => $r->id ), $base ) ); ?>"><?php esc_html_e( 'Edit content', 'jetplus-airports' ); ?></a> | <a href="<?php echo esc_url( JP_Repository::url( $r ) ); ?>" target="_blank"><?php esc_html_e( 'View', 'jetplus-airports' ); ?></a></div></td>
						<td><?php echo esc_html( $r->icao ?: '—' ); ?></td>
						<td><?php echo esc_html( $r->iata ?: '—' ); ?></td>
						<td><?php echo esc_html( JP_Repository::type_label( $r->type ) ); ?></td>
						<td><?php echo esc_html( trim( $r->municipality . ', ' . $r->iso_country, ', ' ) ); ?></td>
						<td><?php echo $r->max_runway_ft ? esc_html( number_format_i18n( (int) $r->max_runway_ft ) . ' ft' ) : '—'; ?></td>
						<td><?php
							$flags = array();
							if ( $r->has_override ) {
								$flags[] = __( 'Edited', 'jetplus-airports' );
							}
							if ( $r->is_featured ) {
								$flags[] = __( 'Featured', 'jetplus-airports' );
							}
							if ( $r->noindex ) {
								$flags[] = 'noindex';
							}
							echo esc_html( $flags ? implode( ', ', $flags ) : '—' );
						?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------ edit */

	private static function page_edit( $id ) {
		$a = JP_Repository::get( $id );
		if ( ! $a ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Airport not found.', 'jetplus-airports' ) . '</p></div>';
			return;
		}
		$o = wp_parse_args( $a->override, array_fill_keys( JP_Repository::OVERRIDE_FIELDS, '' ) );
		?>
		<div class="wrap jp-edit">
			<h1><?php echo esc_html( sprintf( /* translators: %s: airport */ __( 'Edit %s', 'jetplus-airports' ), $a->name ) ); ?></h1>
			<?php if ( ! empty( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'jetplus-airports' ); ?> <a href="<?php echo esc_url( JP_Repository::url( $a ) ); ?>" target="_blank"><?php esc_html_e( 'View page', 'jetplus-airports' ); ?></a></p></div>
			<?php endif; ?>

			<div class="jp-edit__imported">
				<h2><?php esc_html_e( 'Imported data (read-only, refreshed daily from OurAirports)', 'jetplus-airports' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						implode(
							' · ',
							array_filter(
								array(
									'ICAO ' . ( $a->icao ?: '—' ),
									'IATA ' . ( $a->iata ?: '—' ),
									JP_Repository::type_label( $a->type ),
									JP_View::location_line( $a ),
									null !== $a->elevation_ft ? $a->elevation_ft . ' ft' : '',
									$a->max_runway_ft ? __( 'Longest runway', 'jetplus-airports' ) . ' ' . $a->max_runway_ft . ' ft' : '',
									$a->timezone,
								)
							)
						)
					);
					?>
				</p>
				<p><a href="<?php echo esc_url( 'https://ourairports.com/airports/' . rawurlencode( $a->ident ) . '/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Wrong imported data? Correct it on OurAirports', 'jetplus-airports' ); ?></a> · <a href="<?php echo esc_url( JP_Repository::url( $a ) ); ?>" target="_blank"><?php esc_html_e( 'View page', 'jetplus-airports' ); ?></a></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'jp_airports_save_' . $a->id ); ?>
				<input type="hidden" name="action" value="jp_airports_save">
				<input type="hidden" name="id" value="<?php echo (int) $a->id; ?>">

				<h2><?php esc_html_e( 'JetPlus content (never overwritten by the sync)', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><?php esc_html_e( 'Visibility', 'jetplus-airports' ); ?></th><td>
						<label><input type="checkbox" name="is_featured" value="1" <?php checked( (int) $o['is_featured'], 1 ); ?>> <?php esc_html_e( 'Featured airport (listed in directory, always indexed)', 'jetplus-airports' ); ?></label><br>
						<label><input type="checkbox" name="noindex" value="1" <?php checked( (int) $o['noindex'], 1 ); ?>> <?php esc_html_e( 'Hide from search engines (noindex)', 'jetplus-airports' ); ?></label>
					</td></tr>
					<tr><th><?php esc_html_e( 'Hero image', 'jetplus-airports' ); ?></th><td>
						<input type="hidden" id="jp-hero-id" name="hero_image_id" value="<?php echo esc_attr( $o['hero_image_id'] ); ?>">
						<div id="jp-hero-preview"><?php echo $o['hero_image_id'] ? wp_get_attachment_image( (int) $o['hero_image_id'], 'medium' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
						<button type="button" class="button" id="jp-hero-select"><?php esc_html_e( 'Select image', 'jetplus-airports' ); ?></button>
						<button type="button" class="button-link-delete" id="jp-hero-remove"><?php esc_html_e( 'Remove', 'jetplus-airports' ); ?></button>
					</td></tr>
					<?php
					$text_fields = array(
						'opening_hours' => __( 'Operating hours', 'jetplus-airports' ),
						'customs'       => __( 'Customs / immigration', 'jetplus-airports' ),
						'fuel'          => __( 'Fuel', 'jetplus-airports' ),
					);
					foreach ( $text_fields as $k => $label ) :
						?>
						<tr><th><label for="jp-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input class="regular-text" id="jp-<?php echo esc_attr( $k ); ?>" type="text" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $o[ $k ] ); ?>" maxlength="190"></td></tr>
					<?php endforeach; ?>
				</tbody></table>

				<?php
				$editors = array(
					'description'    => __( 'About this airport (replaces the Wikipedia summary)', 'jetplus-airports' ),
					'services'       => __( 'Our services at this airport', 'jetplus-airports' ),
					'handling_notes' => __( 'Ground handling', 'jetplus-airports' ),
					'fbo_info'       => __( 'FBO / handling agents', 'jetplus-airports' ),
					'slot_ppr_notes' => __( 'Slots, PPR and permits', 'jetplus-airports' ),
				);
				foreach ( $editors as $k => $label ) {
					echo '<h3>' . esc_html( $label ) . '</h3>';
					wp_editor(
						(string) $o[ $k ],
						'jp_' . $k,
						array(
							'textarea_name' => $k,
							'textarea_rows' => 'description' === $k ? 10 : 6,
							'media_buttons' => 'description' === $k,
						)
					);
				}
				submit_button( __( 'Save airport content', 'jetplus-airports' ) );
				?>
			</form>
		</div>
		<?php
	}

	public static function save_override() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! current_user_can( self::edit_cap() ) || ! check_admin_referer( 'jp_airports_save_' . $id ) || ! JP_Repository::get( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'jetplus-airports' ) );
		}
		$data = array(
			'is_featured'   => ! empty( $_POST['is_featured'] ),
			'noindex'       => ! empty( $_POST['noindex'] ),
			'hero_image_id' => isset( $_POST['hero_image_id'] ) ? absint( $_POST['hero_image_id'] ) : 0,
		);
		foreach ( array( 'opening_hours', 'customs', 'fuel' ) as $k ) {
			$data[ $k ] = isset( $_POST[ $k ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, 190 ) : '';
		}
		foreach ( array( 'description', 'services', 'handling_notes', 'fbo_info', 'slot_ppr_notes' ) as $k ) {
			$data[ $k ] = isset( $_POST[ $k ] ) ? wp_kses_post( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		JP_Repository::save_override( $id, $data );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&action=edit&id=' . $id . '&saved=1' ) );
		exit;
	}

	/* ------------------------------------------------------------ sync */

	public static function page_sync() {
		$sync   = JP_Importer::last_sync();
		$counts = JP_Repository::counts_by_type();
		$next   = wp_next_scheduled( JP_Sync::HOOK );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Airport data sync', 'jetplus-airports' ); ?></h1>
			<?php if ( isset( $_GET['synced'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-<?php echo 'ok' === ( $sync['status'] ?? '' ) ? 'success' : 'error'; ?>"><p><?php echo esc_html( 'ok' === ( $sync['status'] ?? '' ) ? __( 'Sync finished.', 'jetplus-airports' ) : __( 'Sync failed: ', 'jetplus-airports' ) . ( $sync['error'] ?? '' ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Airports, runways and frequencies are imported from the OurAirports open-data files (public domain, updated daily). Your own airport content is stored separately and is never changed by a sync.', 'jetplus-airports' ); ?></p>

			<h2><?php esc_html_e( 'Last sync', 'jetplus-airports' ); ?></h2>
			<?php if ( $sync ) : ?>
				<table class="widefat striped jp-narrow"><tbody>
					<tr><th><?php esc_html_e( 'Started', 'jetplus-airports' ); ?></th><td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $sync['started_at'] ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Status', 'jetplus-airports' ); ?></th><td><?php echo esc_html( $sync['status'] . ( ! empty( $sync['error'] ) ? ' – ' . $sync['error'] : '' ) ); ?></td></tr>
					<?php foreach ( array( 'airports', 'runways', 'frequencies', 'deleted', 'duration_s' ) as $k ) : ?>
						<?php if ( isset( $sync[ $k ] ) ) : ?>
							<tr><th><?php echo esc_html( ucfirst( str_replace( '_s', ' (s)', $k ) ) ); ?></th><td><?php echo esc_html( number_format_i18n( $sync[ $k ], 'duration_s' === $k ? 1 : 0 ) ); ?></td></tr>
						<?php endif; ?>
					<?php endforeach; ?>
				</tbody></table>
			<?php else : ?>
				<p><?php esc_html_e( 'Never run.', 'jetplus-airports' ); ?></p>
			<?php endif; ?>

			<p><?php echo $next ? esc_html( sprintf( /* translators: %s: date */ __( 'Next automatic sync: %s', 'jetplus-airports' ), wp_date( 'Y-m-d H:i', $next ) ) ) : esc_html__( 'Automatic sync is off.', 'jetplus-airports' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'jp_airports_sync' ); ?>
				<input type="hidden" name="action" value="jp_airports_sync">
				<?php submit_button( __( 'Sync now', 'jetplus-airports' ), 'primary', 'submit', false ); ?>
				<span class="description"><?php esc_html_e( 'Takes about 1–3 minutes. On slow hosting use WP-CLI instead: wp jetplus-airports sync', 'jetplus-airports' ); ?></span>
			</form>

			<?php if ( $counts ) : ?>
				<h2><?php esc_html_e( 'Airports in database', 'jetplus-airports' ); ?></h2>
				<table class="widefat striped jp-narrow"><tbody>
					<?php foreach ( $counts as $type => $row ) : ?>
						<tr><th><?php echo esc_html( JP_Repository::type_label( $type ) ); ?></th><td><?php echo esc_html( number_format_i18n( $row->n ) ); ?></td></tr>
					<?php endforeach; ?>
					<tr><th><?php esc_html_e( 'Indexable pages (in sitemap)', 'jetplus-airports' ); ?></th><td><?php echo esc_html( number_format_i18n( JP_Repository::indexable_count() ) ); ?></td></tr>
				</tbody></table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function sync_now() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'jp_airports_sync' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'jetplus-airports' ) );
		}
		ignore_user_abort( true );
		$importer = new JP_Importer();
		$importer->run();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '-sync&synced=1' ) );
		exit;
	}

	/* -------------------------------------------------------- settings */

	public static function register_settings() {
		register_setting(
			'jp_airports',
			JP_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'JP_Settings', 'sanitize' ),
			)
		);
	}

	public static function page_settings() {
		$s    = JP_Settings::all();
		$name = JP_Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Airport settings', 'jetplus-airports' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'jp_airports' ); ?>
				<h2><?php esc_html_e( 'Pages', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><label for="jp-base"><?php esc_html_e( 'URL base', 'jetplus-airports' ); ?></label></th>
						<td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input id="jp-base" type="text" name="<?php echo esc_attr( $name ); ?>[base_slug]" value="<?php echo esc_attr( $s['base_slug'] ); ?>" class="small-text" style="width:10em">/<code>dubai-international-airport-omdb/</code></td></tr>
					<tr><th><label for="jp-brand"><?php esc_html_e( 'Brand name', 'jetplus-airports' ); ?></label></th>
						<td><input id="jp-brand" type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[brand_name]" value="<?php echo esc_attr( $s['brand_name'] ); ?>"></td></tr>
				</tbody></table>

				<h2><?php esc_html_e( 'Data', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><?php esc_html_e( 'Import these types', 'jetplus-airports' ); ?></th><td>
						<?php foreach ( JP_Settings::ALL_TYPES as $t ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[import_types][]" value="<?php echo esc_attr( $t ); ?>" <?php checked( in_array( $t, $s['import_types'], true ) ); ?>> <?php echo esc_html( JP_Repository::type_label( $t ) ); ?></label><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Removing a type deletes those airports at the next sync (your own content for them is kept).', 'jetplus-airports' ); ?></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Automatic daily sync', 'jetplus-airports' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[auto_sync]" value="1" <?php checked( $s['auto_sync'], 1 ); ?>> <?php esc_html_e( 'Enabled', 'jetplus-airports' ); ?></label></td></tr>
					<tr><th><label for="jp-src"><?php esc_html_e( 'OurAirports file location', 'jetplus-airports' ); ?></label></th><td><input id="jp-src" type="url" class="large-text" name="<?php echo esc_attr( $name ); ?>[source_base_url]" value="<?php echo esc_attr( $s['source_base_url'] ); ?>"></td></tr>
					<tr><th><label for="jp-tz"><?php esc_html_e( 'Time zone file (airportsdata CSV)', 'jetplus-airports' ); ?></label></th><td><input id="jp-tz" type="url" class="large-text" name="<?php echo esc_attr( $name ); ?>[timezone_source_url]" value="<?php echo esc_attr( $s['timezone_source_url'] ); ?>"></td></tr>
				</tbody></table>

				<h2><?php esc_html_e( 'Search engines', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><?php esc_html_e( 'Index these types', 'jetplus-airports' ); ?></th><td>
						<?php foreach ( JP_Settings::ALL_TYPES as $t ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[index_types][]" value="<?php echo esc_attr( $t ); ?>" <?php checked( in_array( $t, $s['index_types'], true ) ); ?>> <?php echo esc_html( JP_Repository::type_label( $t ) ); ?></label><br>
						<?php endforeach; ?>
					</td></tr>
					<tr><th><label for="jp-minrwy"><?php esc_html_e( 'Also index airports with a runway of at least', 'jetplus-airports' ); ?></label></th>
						<td><input id="jp-minrwy" type="number" min="0" step="100" class="small-text" style="width:7em" name="<?php echo esc_attr( $name ); ?>[index_min_runway_ft]" value="<?php echo esc_attr( $s['index_min_runway_ft'] ); ?>"> ft <p class="description"><?php esc_html_e( 'Other pages still work but carry noindex and are left out of the sitemap. Featured airports are always indexed.', 'jetplus-airports' ); ?></p></td></tr>
				</tbody></table>

				<h2><?php esc_html_e( 'Live content', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><?php esc_html_e( 'METAR / TAF weather', 'jetplus-airports' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[weather_enabled]" value="1" <?php checked( $s['weather_enabled'], 1 ); ?>> <?php esc_html_e( 'Show (aviationweather.gov, free)', 'jetplus-airports' ); ?></label>
						<p><label><?php esc_html_e( 'Cache for', 'jetplus-airports' ); ?> <input type="number" min="5" max="180" class="small-text" name="<?php echo esc_attr( $name ); ?>[weather_cache_min]" value="<?php echo esc_attr( $s['weather_cache_min'] ); ?>"> <?php esc_html_e( 'minutes', 'jetplus-airports' ); ?></label></p></td></tr>
					<tr><th><?php esc_html_e( 'Wikipedia summary', 'jetplus-airports' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[wiki_enabled]" value="1" <?php checked( $s['wiki_enabled'], 1 ); ?>> <?php esc_html_e( 'Show when no JetPlus description exists', 'jetplus-airports' ); ?></label></td></tr>
				</tbody></table>

				<h2><?php esc_html_e( 'Leads', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><label for="jp-email"><?php esc_html_e( 'Send leads to', 'jetplus-airports' ); ?></label></th><td><input id="jp-email" type="email" class="regular-text" name="<?php echo esc_attr( $name ); ?>[lead_email]" value="<?php echo esc_attr( $s['lead_email'] ); ?>"></td></tr>
					<tr><th><label for="jp-form"><?php esc_html_e( 'Use a form plugin instead', 'jetplus-airports' ); ?></label></th><td><input id="jp-form" type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[lead_form_shortcode]" value="<?php echo esc_attr( $s['lead_form_shortcode'] ); ?>" placeholder='[contact-form-7 id="123"]'><p class="description"><?php esc_html_e( 'Leave empty to use the built-in form (leads are saved under Airports → Leads and emailed).', 'jetplus-airports' ); ?></p></td></tr>
				</tbody></table>

				<h2><?php esc_html_e( 'Uninstall', 'jetplus-airports' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><?php esc_html_e( 'Delete data', 'jetplus-airports' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_on_uninstall]" value="1" <?php checked( $s['delete_on_uninstall'], 1 ); ?>> <?php esc_html_e( 'Delete all airport tables, JetPlus content and leads when the plugin is deleted', 'jetplus-airports' ); ?></label></td></tr>
				</tbody></table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
