<?php
/**
 * HTML rendering for airport pages, shortcodes and the directory.
 * Every section is filterable via `jp_airports_sections`.
 */

defined( 'ABSPATH' ) || exit;

class JP_View {

	public static function enqueue() {
		wp_enqueue_style( 'jp-airports', JP_AIRPORTS_URL . 'assets/css/airports.css', array(), JP_AIRPORTS_VERSION );
	}

	public static function enqueue_search() {
		self::enqueue();
		wp_enqueue_script( 'jp-airports-search', JP_AIRPORTS_URL . 'assets/js/search.js', array(), JP_AIRPORTS_VERSION, true );
		wp_localize_script(
			'jp-airports-search',
			'jpAirports',
			array(
				'endpoint' => esc_url_raw( rest_url( 'jetplus/v1/airports' ) ),
				'noResult' => __( 'No airports found', 'jetplus-airports' ),
			)
		);
	}

	/* ------------------------------------------------------------ full page */

	public static function airport_page( $a ) {
		self::enqueue();
		$sections = array(
			'header'      => array( __CLASS__, 'section_header' ),
			'facts'       => array( __CLASS__, 'section_facts' ),
			'services'    => array( __CLASS__, 'section_services' ),
			'runways'     => array( __CLASS__, 'section_runways' ),
			'weather'     => array( __CLASS__, 'section_weather' ),
			'frequencies' => array( __CLASS__, 'section_frequencies' ),
			'map'         => array( __CLASS__, 'section_map' ),
			'about'       => array( __CLASS__, 'section_about' ),
			'nearby'      => array( __CLASS__, 'section_nearby' ),
			'lead'        => array( __CLASS__, 'section_lead' ),
			'sources'     => array( __CLASS__, 'section_sources' ),
		);
		$sections = apply_filters( 'jp_airports_sections', $sections, $a );

		$html = '<article class="jp-airport" data-icao="' . esc_attr( $a->icao ) . '">';
		foreach ( $sections as $cb ) {
			if ( is_callable( $cb ) ) {
				$html .= (string) call_user_func( $cb, $a );
			}
		}
		return $html . '</article>';
	}

	/**
	 * Renders selected sections only (shortcode).
	 */
	public static function airport_sections( $a, array $only ) {
		self::enqueue();
		$map = array(
			'header'      => 'section_header',
			'facts'       => 'section_facts',
			'services'    => 'section_services',
			'runways'     => 'section_runways',
			'weather'     => 'section_weather',
			'frequencies' => 'section_frequencies',
			'map'         => 'section_map',
			'about'       => 'section_about',
			'nearby'      => 'section_nearby',
			'lead'        => 'section_lead',
			'sources'     => 'section_sources',
		);
		$html = '<div class="jp-airport jp-airport--embed">';
		foreach ( $only as $s ) {
			$s = trim( $s, " \t\n\r\0\x0B" );
			if ( isset( $map[ $s ] ) ) {
				$html .= call_user_func( array( __CLASS__, $map[ $s ] ), $a );
			}
		}
		return $html . '</div>';
	}

	/* -------------------------------------------------------------- sections */

	public static function section_header( $a ) {
		$codes = array();
		if ( $a->icao ) {
			$codes[] = array( 'ICAO', $a->icao );
		}
		if ( $a->iata ) {
			$codes[] = array( 'IATA', $a->iata );
		}
		if ( ! $a->icao && $a->ident ) {
			$codes[] = array( __( 'Ident', 'jetplus-airports' ), $a->ident );
		}

		$hero = '';
		if ( ! empty( $a->override['hero_image_id'] ) ) {
			$hero = wp_get_attachment_image( (int) $a->override['hero_image_id'], 'large', false, array( 'class' => 'jp-airport__hero', 'loading' => 'eager' ) );
		}

		ob_start();
		?>
		<header class="jp-airport__header">
			<?php echo $hero; // phpcs:ignore WordPress.Security.EscapeOutput -- core-generated markup. ?>
			<h1 class="jp-airport__title"><?php echo esc_html( $a->name ); ?></h1>
			<p class="jp-airport__codes">
				<?php foreach ( $codes as $c ) : ?>
					<span class="jp-chip"><small><?php echo esc_html( $c[0] ); ?></small> <?php echo esc_html( $c[1] ); ?></span>
				<?php endforeach; ?>
				<span class="jp-chip jp-chip--muted"><?php echo esc_html( JP_Repository::type_label( $a->type ) ); ?></span>
			</p>
			<p class="jp-airport__location"><?php echo esc_html( self::location_line( $a ) ); ?></p>
			<?php $lt = self::local_time( $a ); ?>
			<?php if ( $lt ) : ?>
				<p class="jp-airport__time"><?php echo esc_html( sprintf( /* translators: 1: local time, 2: UTC offset */ __( 'Local time %1$s (%2$s)', 'jetplus-airports' ), $lt['time'], $lt['offset'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( 'closed' === $a->type ) : ?>
				<p class="jp-notice jp-notice--warn"><?php esc_html_e( 'This airport is reported as closed.', 'jetplus-airports' ); ?></p>
			<?php endif; ?>
			<p><a class="jp-button" href="#jp-lead"><?php echo esc_html( sprintf( /* translators: %s: airport code or name */ __( 'Request handling or a charter quote for %s', 'jetplus-airports' ), $a->icao ?: $a->name ) ); ?></a></p>
		</header>
		<?php
		return ob_get_clean();
	}

	public static function section_facts( $a ) {
		$rows = array();
		if ( $a->icao ) {
			$rows[ __( 'ICAO code', 'jetplus-airports' ) ] = $a->icao;
		}
		if ( $a->iata ) {
			$rows[ __( 'IATA code', 'jetplus-airports' ) ] = $a->iata;
		}
		if ( $a->local_code && $a->local_code !== $a->icao ) {
			$rows[ __( 'Local code', 'jetplus-airports' ) ] = $a->local_code;
		}
		$rows[ __( 'Type', 'jetplus-airports' ) ] = JP_Repository::type_label( $a->type );
		if ( null !== $a->elevation_ft ) {
			$rows[ __( 'Elevation', 'jetplus-airports' ) ] = sprintf( '%s ft (%s m)', number_format_i18n( (int) $a->elevation_ft ), number_format_i18n( round( $a->elevation_ft * 0.3048 ) ) );
		}
		$rows[ __( 'Coordinates', 'jetplus-airports' ) ] = self::dms( $a->lat, $a->lon ) . ' (' . round( (float) $a->lat, 5 ) . ', ' . round( (float) $a->lon, 5 ) . ')';
		if ( $a->timezone ) {
			$lt = self::local_time( $a );
			$rows[ __( 'Time zone', 'jetplus-airports' ) ] = $a->timezone . ( $lt ? ' (' . $lt['offset'] . ')' : '' );
		}
		if ( $a->max_runway_ft ) {
			$rows[ __( 'Longest runway', 'jetplus-airports' ) ] = sprintf( '%s ft (%s m)', number_format_i18n( (int) $a->max_runway_ft ), number_format_i18n( round( $a->max_runway_ft * 0.3048 ) ) );
		}
		$rows[ __( 'Scheduled airline service', 'jetplus-airports' ) ] = $a->scheduled_service ? __( 'Yes', 'jetplus-airports' ) : __( 'No', 'jetplus-airports' );

		$o = $a->override;
		foreach ( array(
			'opening_hours' => __( 'Operating hours', 'jetplus-airports' ),
			'customs'       => __( 'Customs / immigration', 'jetplus-airports' ),
			'fuel'          => __( 'Fuel', 'jetplus-airports' ),
		) as $k => $label ) {
			if ( ! empty( $o[ $k ] ) ) {
				$rows[ $label ] = $o[ $k ];
			}
		}

		$html = '<section class="jp-section jp-facts"><h2>' . esc_html__( 'Airport information', 'jetplus-airports' ) . '</h2><dl class="jp-dl">';
		foreach ( $rows as $k => $v ) {
			$html .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>';
		}
		if ( $a->home_link ) {
			$html .= '<dt>' . esc_html__( 'Website', 'jetplus-airports' ) . '</dt><dd><a href="' . esc_url( $a->home_link ) . '" rel="nofollow noopener" target="_blank">' . esc_html( wp_parse_url( $a->home_link, PHP_URL_HOST ) ) . '</a></dd>';
		}
		return $html . '</dl></section>';
	}

	public static function section_services( $a ) {
		$o      = $a->override;
		$blocks = array(
			'services'       => __( 'Our services at this airport', 'jetplus-airports' ),
			'handling_notes' => __( 'Ground handling', 'jetplus-airports' ),
			'fbo_info'       => __( 'FBO / handling agents', 'jetplus-airports' ),
			'slot_ppr_notes' => __( 'Slots, PPR and permits', 'jetplus-airports' ),
		);
		$html = '';
		foreach ( $blocks as $k => $title ) {
			if ( ! empty( $o[ $k ] ) ) {
				$html .= '<div class="jp-service"><h3>' . esc_html( $title ) . '</h3>' . wp_kses_post( wpautop( $o[ $k ] ) ) . '</div>';
			}
		}
		if ( ! $html ) {
			return '';
		}
		$brand = JP_Settings::get( 'brand_name' );
		return '<section class="jp-section jp-services"><h2>' . esc_html( sprintf( /* translators: 1: brand, 2: airport */ __( '%1$s at %2$s', 'jetplus-airports' ), $brand, $a->name ) ) . '</h2>' . $html . '</section>';
	}

	public static function section_runways( $a ) {
		$runways = JP_Repository::runways( (int) $a->id );
		if ( ! $runways ) {
			return '';
		}
		$html  = '<section class="jp-section jp-runways"><h2>' . esc_html__( 'Runways', 'jetplus-airports' ) . '</h2>';
		$html .= '<div class="jp-table-wrap"><table class="jp-table"><thead><tr><th>' . esc_html__( 'Runway', 'jetplus-airports' ) . '</th><th>' . esc_html__( 'Length × width', 'jetplus-airports' ) . '</th><th>' . esc_html__( 'Surface', 'jetplus-airports' ) . '</th><th>' . esc_html__( 'Lighting', 'jetplus-airports' ) . '</th><th>' . esc_html__( 'Indicative suitability', 'jetplus-airports' ) . '</th></tr></thead><tbody>';
		foreach ( $runways as $r ) {
			$ident = trim( ( $r->le_ident ?: '' ) . ( $r->he_ident ? '/' . $r->he_ident : '' ), '/' );
			$dims  = $r->length_ft ? number_format_i18n( (int) $r->length_ft ) . ' ft' . ( $r->width_ft ? ' × ' . number_format_i18n( (int) $r->width_ft ) . ' ft' : '' ) . ' (' . number_format_i18n( round( $r->length_ft * 0.3048 ) ) . ' m)' : '—';
			$html .= '<tr' . ( $r->closed ? ' class="jp-closed"' : '' ) . '><td>' . esc_html( $ident ?: '—' ) . ( $r->closed ? ' <em>(' . esc_html__( 'closed', 'jetplus-airports' ) . ')</em>' : '' ) . '</td>'
				. '<td>' . esc_html( $dims ) . '</td>'
				. '<td>' . esc_html( self::surface_label( $r->surface ) ) . '</td>'
				. '<td>' . ( $r->lighted ? esc_html__( 'Lit', 'jetplus-airports' ) : esc_html__( 'Unlit', 'jetplus-airports' ) ) . '</td>'
				. '<td>' . esc_html( $r->closed ? '—' : self::suitability( $r ) ) . '</td></tr>';
		}
		$html .= '</tbody></table></div><p class="jp-small">' . esc_html__( 'Suitability is a rough guide by runway length and surface only. Actual performance depends on aircraft type, weight, elevation, temperature and operator limits.', 'jetplus-airports' ) . '</p></section>';
		return $html;
	}

	public static function section_frequencies( $a ) {
		$freqs = JP_Repository::frequencies( (int) $a->id );
		if ( ! $freqs ) {
			return '';
		}
		$html = '<section class="jp-section jp-frequencies"><h2>' . esc_html__( 'Radio frequencies', 'jetplus-airports' ) . '</h2><div class="jp-table-wrap"><table class="jp-table"><thead><tr><th>' . esc_html__( 'Type', 'jetplus-airports' ) . '</th><th>' . esc_html__( 'Description', 'jetplus-airports' ) . '</th><th>MHz</th></tr></thead><tbody>';
		foreach ( $freqs as $f ) {
			$html .= '<tr><td>' . esc_html( $f->type ) . '</td><td>' . esc_html( $f->description ) . '</td><td>' . esc_html( null !== $f->mhz ? rtrim( rtrim( number_format( (float) $f->mhz, 3, '.', '' ), '0' ), '.' ) : '—' ) . '</td></tr>';
		}
		return $html . '</tbody></table></div></section>';
	}

	public static function section_weather( $a ) {
		$station = self::weather_station( $a );
		if ( ! $station ) {
			return '';
		}
		$metar = JP_Weather::metar( $station );
		$taf   = JP_Weather::taf( $station );
		if ( ! $metar && ! $taf ) {
			return '';
		}
		$html = '<section class="jp-section jp-weather"><h2>' . esc_html__( 'Current weather', 'jetplus-airports' ) . '</h2>';
		if ( $metar ) {
			$summary = JP_Weather::summarize( $metar );
			if ( $summary ) {
				$labels = array(
					'category'    => __( 'Flight category', 'jetplus-airports' ),
					'wind'        => __( 'Wind', 'jetplus-airports' ),
					'visibility'  => __( 'Visibility', 'jetplus-airports' ),
					'clouds'      => __( 'Clouds', 'jetplus-airports' ),
					'temperature' => __( 'Temperature', 'jetplus-airports' ),
					'qnh'         => 'QNH',
				);
				$html .= '<dl class="jp-dl jp-dl--compact">';
				foreach ( $labels as $k => $label ) {
					if ( isset( $summary[ $k ] ) ) {
						$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $summary[ $k ] ) . '</dd>';
					}
				}
				$html .= '</dl>';
			}
			if ( ! empty( $metar['rawOb'] ) ) {
				$html .= '<p class="jp-raw"><strong>METAR</strong> <code>' . esc_html( $metar['rawOb'] ) . '</code></p>';
			}
		}
		if ( $taf && ! empty( $taf['rawTAF'] ) ) {
			$html .= '<p class="jp-raw"><strong>TAF</strong> <code>' . esc_html( $taf['rawTAF'] ) . '</code></p>';
		}
		$html .= '<p class="jp-small">' . sprintf(
			/* translators: %s: link to aviationweather.gov */
			esc_html__( 'Source: %s. Updated every few minutes. Not for flight planning.', 'jetplus-airports' ),
			'<a href="https://aviationweather.gov/" rel="nofollow noopener" target="_blank">NOAA Aviation Weather Center</a>'
		) . '</p>';
		return $html . '</section>';
	}

	public static function section_map( $a ) {
		$lat  = (float) $a->lat;
		$lon  = (float) $a->lon;
		$d    = 'large_airport' === $a->type ? 0.04 : 0.02;
		$bbox = implode( ',', array( $lon - $d * 1.6, $lat - $d, $lon + $d * 1.6, $lat + $d ) );
		$src  = add_query_arg(
			array(
				'bbox'   => $bbox,
				'layer'  => 'mapnik',
				'marker' => $lat . ',' . $lon,
			),
			'https://www.openstreetmap.org/export/embed.html'
		);
		$link = sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=14/%1$s/%2$s', $lat, $lon );
		return '<section class="jp-section jp-map"><h2>' . esc_html__( 'Map', 'jetplus-airports' ) . '</h2>'
			. '<iframe class="jp-map__frame" loading="lazy" title="' . esc_attr( sprintf( /* translators: %s: airport */ __( 'Map of %s', 'jetplus-airports' ), $a->name ) ) . '" src="' . esc_url( $src ) . '"></iframe>'
			. '<p class="jp-small"><a href="' . esc_url( $link ) . '" rel="nofollow noopener" target="_blank">' . esc_html__( 'View larger map', 'jetplus-airports' ) . '</a> · © <a href="https://www.openstreetmap.org/copyright" rel="nofollow noopener" target="_blank">OpenStreetMap</a> contributors</p></section>';
	}

	public static function section_about( $a ) {
		if ( ! empty( $a->override['description'] ) ) {
			return '<section class="jp-section jp-about"><h2>' . esc_html( sprintf( /* translators: %s: airport */ __( 'About %s', 'jetplus-airports' ), $a->name ) ) . '</h2>' . wp_kses_post( wpautop( $a->override['description'] ) ) . '</section>';
		}
		$wiki = JP_Wiki::summary( $a );
		if ( ! $wiki ) {
			return '';
		}
		$img = $wiki['thumbnail'] ? '<img class="jp-about__img" src="' . esc_url( $wiki['thumbnail'] ) . '" alt="' . esc_attr( $a->name ) . '" loading="lazy">' : '';
		return '<section class="jp-section jp-about"><h2>' . esc_html( sprintf( /* translators: %s: airport */ __( 'About %s', 'jetplus-airports' ), $a->name ) ) . '</h2>' . $img
			. '<p>' . esc_html( $wiki['extract'] ) . '</p>'
			. '<p class="jp-small">' . sprintf(
				/* translators: %s: Wikipedia article link */
				esc_html__( 'Text from %s, licensed under CC BY-SA 4.0.', 'jetplus-airports' ),
				'<a href="' . esc_url( $wiki['url'] ) . '" rel="nofollow noopener" target="_blank">Wikipedia</a>'
			) . '</p></section>';
	}

	public static function section_nearby( $a ) {
		$near = JP_Repository::nearby( $a, 120, 8 );
		if ( ! $near ) {
			return '';
		}
		$html = '<section class="jp-section jp-nearby"><h2>' . esc_html__( 'Nearby airports', 'jetplus-airports' ) . '</h2><ul class="jp-list">';
		foreach ( $near as $n ) {
			$code  = $n->icao ?: $n->ident;
			$html .= '<li><a href="' . esc_url( JP_Repository::url( $n ) ) . '">' . esc_html( $n->name ) . '</a> <span class="jp-muted">' . esc_html( $code . ( $n->iata ? ' / ' . $n->iata : '' ) ) . ' · ' . esc_html( number_format_i18n( (float) $n->distance_nm, 0 ) ) . ' NM</span></li>';
		}
		return $html . '</ul></section>';
	}

	public static function section_lead( $a ) {
		return '<section class="jp-section jp-lead" id="jp-lead"><h2>' . esc_html( sprintf( /* translators: %s: airport */ __( 'Flying to %s?', 'jetplus-airports' ), $a->name ) ) . '</h2>' . JP_Leads::form( $a ) . '</section>';
	}

	public static function section_sources( $a ) {
		$sync = JP_Importer::last_sync();
		$date = ! empty( $sync['started_at'] ) ? wp_date( get_option( 'date_format' ), (int) $sync['started_at'] ) : '';
		$html = '<footer class="jp-section jp-sources jp-small"><p>'
			. sprintf(
				/* translators: %s: OurAirports link */
				esc_html__( 'Airport, runway and frequency data: %s (public domain).', 'jetplus-airports' ),
				'<a href="https://ourairports.com/" rel="nofollow noopener" target="_blank">OurAirports</a>'
			);
		if ( $date ) {
			/* translators: %s: date */
			$html .= ' ' . esc_html( sprintf( __( 'Last updated %s.', 'jetplus-airports' ), $date ) );
		}
		$html .= '</p><p>' . esc_html__( 'Information is provided for general reference only and must not be used for navigation or flight planning. Always check the official AIP and NOTAMs.', 'jetplus-airports' ) . '</p></footer>';
		return $html;
	}

	/* ------------------------------------------------------------ directory */

	public static function directory_page( $q ) {
		self::enqueue_search();
		$html  = '<div class="jp-directory"><h1>' . esc_html__( 'Airport directory', 'jetplus-airports' ) . '</h1>';
		$html .= self::search_form( $q );
		if ( '' !== $q ) {
			$results = JP_Repository::search( $q, 50 );
			$html   .= '<h2>' . esc_html( sprintf( /* translators: %s: search term */ __( 'Results for “%s”', 'jetplus-airports' ), $q ) ) . '</h2>' . self::airport_list( $results, __( 'No airports found.', 'jetplus-airports' ) );
		}
		$featured = JP_Repository::featured( 60 );
		if ( $featured ) {
			$html .= '<h2>' . esc_html__( 'Featured airports', 'jetplus-airports' ) . '</h2>' . self::airport_list( $featured, '' );
		}
		return $html . '</div>';
	}

	public static function search_form( $q = '', $placeholder = '' ) {
		self::enqueue_search();
		$placeholder = $placeholder ?: __( 'Search by airport name, city, ICAO or IATA code…', 'jetplus-airports' );
		return '<form class="jp-search" role="search" method="get" action="' . esc_url( home_url( user_trailingslashit( JP_Settings::get( 'base_slug' ) ) ) ) . '">'
			. '<label class="screen-reader-text" for="jp-search-input">' . esc_html__( 'Search airports', 'jetplus-airports' ) . '</label>'
			. '<input id="jp-search-input" class="jp-search__input" type="search" name="q" autocomplete="off" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr( $placeholder ) . '">'
			. '<button class="jp-button" type="submit">' . esc_html__( 'Search', 'jetplus-airports' ) . '</button>'
			. '<ul class="jp-search__results" hidden></ul></form>';
	}

	public static function airport_list( $rows, $empty ) {
		if ( ! $rows ) {
			return $empty ? '<p>' . esc_html( $empty ) . '</p>' : '';
		}
		$html = '<ul class="jp-list jp-list--cols">';
		foreach ( $rows as $r ) {
			$codes = trim( ( $r->icao ?: $r->ident ) . ( $r->iata ? ' / ' . $r->iata : '' ), " \t\n\r\0\x0B" );
			$html .= '<li><a href="' . esc_url( JP_Repository::url( $r ) ) . '">' . esc_html( $r->name ) . '</a> <span class="jp-muted">' . esc_html( $codes . ( $r->municipality ? ' · ' . $r->municipality : '' ) . ( $r->iso_country ? ', ' . $r->iso_country : '' ) ) . '</span></li>';
		}
		return $html . '</ul>';
	}

	/* --------------------------------------------------------------- helpers */

	public static function location_line( $a ) {
		$parts = array_filter( array( $a->municipality, $a->region_name !== $a->municipality ? $a->region_name : '', $a->country_name ?: $a->iso_country ) );
		return implode( ', ', array_unique( $parts ) );
	}

	public static function local_time( $a ) {
		if ( ! $a->timezone ) {
			return null;
		}
		try {
			$tz  = new DateTimeZone( $a->timezone );
			$now = new DateTime( 'now', $tz );
		} catch ( Exception $e ) {
			return null;
		}
		$off = $tz->getOffset( $now );
		$sign = $off < 0 ? '-' : '+';
		$off  = abs( $off );
		return array(
			'time'   => $now->format( 'H:i' ),
			'offset' => 'UTC' . $sign . sprintf( '%d', intdiv( $off, 3600 ) ) . ( $off % 3600 ? ':' . sprintf( '%02d', ( $off % 3600 ) / 60 ) : '' ),
		);
	}

	public static function dms( $lat, $lon ) {
		$fmt = static function ( $v, $pos, $neg ) {
			$h   = $v >= 0 ? $pos : $neg;
			$v   = abs( (float) $v );
			$d   = floor( $v );
			$m   = floor( ( $v - $d ) * 60 );
			$s   = round( ( $v - $d - $m / 60 ) * 3600 );
			if ( $s >= 60 ) {
				$s = 0;
				++$m;
			}
			if ( $m >= 60 ) {
				$m = 0;
				++$d;
			}
			return sprintf( '%d°%02d′%02d″%s', $d, $m, $s, $h );
		};
		return $fmt( $lat, 'N', 'S' ) . ' ' . $fmt( $lon, 'E', 'W' );
	}

	public static function is_paved( $surface ) {
		return (bool) preg_match( '/^(ASP|CON|PEM|BIT|TAR|asph|conc|tarmac|paved|bitum)/i', (string) $surface );
	}

	public static function surface_label( $surface ) {
		$map = array(
			'ASP' => __( 'Asphalt', 'jetplus-airports' ),
			'CON' => __( 'Concrete', 'jetplus-airports' ),
			'PEM' => __( 'Paved (partially concrete/asphalt)', 'jetplus-airports' ),
			'BIT' => __( 'Bitumen', 'jetplus-airports' ),
			'GRS' => __( 'Grass', 'jetplus-airports' ),
			'GRE' => __( 'Gravel', 'jetplus-airports' ),
			'GVL' => __( 'Gravel', 'jetplus-airports' ),
			'TURF' => __( 'Turf', 'jetplus-airports' ),
			'DIRT' => __( 'Dirt', 'jetplus-airports' ),
			'WATER' => __( 'Water', 'jetplus-airports' ),
		);
		$key = strtoupper( trim( (string) $surface, " \t\n\r\0\x0B" ) );
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		$first = strtoupper( strtok( $key, '-/ ' ) ?: '' );
		return $map[ $first ] ?? ( $surface ? ucfirst( strtolower( $surface ) ) : '—' );
	}

	public static function suitability( $r ) {
		$len = (int) $r->length_ft;
		if ( ! $len ) {
			return '—';
		}
		if ( ! self::is_paved( $r->surface ) ) {
			return $len >= 2500 ? __( 'Turboprops / piston aircraft (unpaved)', 'jetplus-airports' ) : __( 'Light piston aircraft (unpaved)', 'jetplus-airports' );
		}
		if ( $len >= 7000 ) {
			return __( 'All business jets incl. ultra-long-range', 'jetplus-airports' );
		}
		if ( $len >= 5000 ) {
			return __( 'Super-midsize and most large-cabin jets', 'jetplus-airports' );
		}
		if ( $len >= 4000 ) {
			return __( 'Light and midsize jets', 'jetplus-airports' );
		}
		if ( $len >= 3000 ) {
			return __( 'Very light jets and turboprops', 'jetplus-airports' );
		}
		return __( 'Turboprops / piston aircraft', 'jetplus-airports' );
	}

	public static function weather_station( $a ) {
		foreach ( array( $a->icao, $a->gps_code, $a->ident ) as $c ) {
			if ( $c && preg_match( '/^[A-Z]{4}$/', $c ) ) {
				return $c;
			}
		}
		return '';
	}

	public static function meta_description( $a ) {
		$bits = array();
		$code = trim( ( $a->icao ?: '' ) . ( $a->iata ? ' / ' . $a->iata : '' ), ' /' );
		$bits[] = sprintf( '%s%s, %s.', $a->name, $code ? " ({$code})" : '', self::location_line( $a ) );
		if ( $a->max_runway_ft ) {
			/* translators: %s: runway length */
			$bits[] = sprintf( __( 'Longest runway %s ft.', 'jetplus-airports' ), number_format_i18n( (int) $a->max_runway_ft ) );
		}
		$bits[] = __( 'Runways, frequencies, live weather and private jet handling.', 'jetplus-airports' );
		return wp_html_excerpt( implode( ' ', $bits ), 158, '…' );
	}
}
