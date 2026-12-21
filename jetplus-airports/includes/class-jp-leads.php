<?php
/**
 * Lead capture on airport pages: stores each request as a private "Airport lead" post
 * and emails it to the configured address. A form plugin shortcode can replace the
 * built-in form (Settings → Lead form shortcode).
 */

defined( 'ABSPATH' ) || exit;

class JP_Leads {

	const CPT    = 'jp_airport_lead';
	const ACTION = 'jp_airport_lead';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::CPT, array( __CLASS__, 'meta_box' ) );
	}

	public static function services() {
		return apply_filters(
			'jp_airports_lead_services',
			array(
				'handling' => __( 'Ground handling', 'jetplus-airports' ),
				'charter'  => __( 'Private jet charter', 'jetplus-airports' ),
				'permits'  => __( 'Landing / overflight permits', 'jetplus-airports' ),
				'fuel'     => __( 'Fuel', 'jetplus-airports' ),
				'other'    => __( 'Other', 'jetplus-airports' ),
			)
		);
	}

	public static function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Airport leads', 'jetplus-airports' ),
					'singular_name' => __( 'Airport lead', 'jetplus-airports' ),
					'menu_name'     => __( 'Leads', 'jetplus-airports' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'jp-airports',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'    => true,
			)
		);
	}

	public static function form( $a ) {
		$custom = JP_Settings::get( 'lead_form_shortcode' );
		if ( $custom ) {
			return do_shortcode( $custom );
		}

		$status = isset( $_GET['jp_lead'] ) ? sanitize_key( $_GET['jp_lead'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$notice = '';
		if ( 'sent' === $status ) {
			$notice = '<p class="jp-notice jp-notice--ok" role="status">' . esc_html__( 'Thank you – your request has been sent. Our team will contact you shortly.', 'jetplus-airports' ) . '</p>';
		} elseif ( 'error' === $status ) {
			$notice = '<p class="jp-notice jp-notice--warn" role="alert">' . esc_html__( 'Sorry, your request could not be sent. Please check the form and try again.', 'jetplus-airports' ) . '</p>';
		}

		$opts = '';
		foreach ( self::services() as $k => $label ) {
			$opts .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}

		return $notice . '<form class="jp-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. wp_nonce_field( self::ACTION, '_jp_nonce', true, false )
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="airport_id" value="' . (int) $a->id . '">'
			. '<p class="jp-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>'
			. '<div class="jp-form__grid">'
			. '<p><label>' . esc_html__( 'Name', 'jetplus-airports' ) . ' *<input type="text" name="lead_name" required maxlength="100" autocomplete="name"></label></p>'
			. '<p><label>' . esc_html__( 'Email', 'jetplus-airports' ) . ' *<input type="email" name="lead_email" required maxlength="150" autocomplete="email"></label></p>'
			. '<p><label>' . esc_html__( 'Phone / WhatsApp', 'jetplus-airports' ) . '<input type="tel" name="lead_phone" maxlength="40" autocomplete="tel"></label></p>'
			. '<p><label>' . esc_html__( 'Company / operator', 'jetplus-airports' ) . '<input type="text" name="lead_company" maxlength="120" autocomplete="organization"></label></p>'
			. '<p><label>' . esc_html__( 'Service', 'jetplus-airports' ) . '<select name="lead_service">' . $opts . '</select></label></p>'
			. '<p><label>' . esc_html__( 'Date of arrival', 'jetplus-airports' ) . '<input type="date" name="lead_date"></label></p>'
			. '<p><label>' . esc_html__( 'Aircraft type / registration', 'jetplus-airports' ) . '<input type="text" name="lead_aircraft" maxlength="80"></label></p>'
			. '<p><label>' . esc_html__( 'Passengers', 'jetplus-airports' ) . '<input type="number" name="lead_pax" min="0" max="999"></label></p>'
			. '</div>'
			. '<p><label>' . esc_html__( 'Message', 'jetplus-airports' ) . '<textarea name="lead_message" rows="4" maxlength="3000"></textarea></label></p>'
			. '<p class="jp-small">' . esc_html__( 'We use these details only to answer your request.', 'jetplus-airports' ) . '</p>'
			. '<p><button class="jp-button" type="submit">' . esc_html__( 'Send request', 'jetplus-airports' ) . '</button></p>'
			. '</form>';
	}

	public static function handle() {
		$airport = JP_Repository::get( isset( $_POST['airport_id'] ) ? absint( $_POST['airport_id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$back    = $airport ? JP_Repository::url( $airport ) : home_url( '/' );
		$fail    = add_query_arg( 'jp_lead', 'error', $back ) . '#jp-lead';

		// Nonces are checked for logged-in users only: for visitors they add no CSRF protection and
		// would break the form on page-cached pages once the cached nonce expires. Visitors are
		// covered by the honeypot and the rate limit below.
		$nonce_ok = ! is_user_logged_in() || ( isset( $_POST['_jp_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['_jp_nonce'] ), self::ACTION ) );
		if ( ! $nonce_ok || ! $airport ) {
			wp_safe_redirect( $fail );
			exit;
		}
		// Honeypot: pretend success for bots.
		if ( ! empty( $_POST['website'] ) ) {
			wp_safe_redirect( add_query_arg( 'jp_lead', 'sent', $back ) . '#jp-lead' );
			exit;
		}
		// Basic rate limit: 5 requests per IP per hour.
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$rl    = 'jp_lead_rl_' . md5( $ip );
		$count = (int) get_transient( $rl );
		if ( $count >= 5 ) {
			wp_safe_redirect( $fail );
			exit;
		}
		set_transient( $rl, $count + 1, HOUR_IN_SECONDS );

		$services = self::services();
		$f        = array(
			'name'     => sanitize_text_field( wp_unslash( $_POST['lead_name'] ?? '' ) ),
			'email'    => sanitize_email( wp_unslash( $_POST['lead_email'] ?? '' ) ),
			'phone'    => sanitize_text_field( wp_unslash( $_POST['lead_phone'] ?? '' ) ),
			'company'  => sanitize_text_field( wp_unslash( $_POST['lead_company'] ?? '' ) ),
			'service'  => sanitize_key( $_POST['lead_service'] ?? '' ),
			'date'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_POST['lead_date'] ?? '' ) ? sanitize_text_field( wp_unslash( $_POST['lead_date'] ) ) : '',
			'aircraft' => sanitize_text_field( wp_unslash( $_POST['lead_aircraft'] ?? '' ) ),
			'pax'      => isset( $_POST['lead_pax'] ) && '' !== $_POST['lead_pax'] ? (string) absint( $_POST['lead_pax'] ) : '',
			'message'  => sanitize_textarea_field( wp_unslash( $_POST['lead_message'] ?? '' ) ),
		);
		if ( '' === $f['name'] || ! is_email( $f['email'] ) ) {
			wp_safe_redirect( $fail );
			exit;
		}
		$f['service_label'] = $services[ $f['service'] ] ?? $f['service'];
		$code               = $airport->icao ?: $airport->ident;

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'private',
				/* translators: 1: service, 2: airport code, 3: name */
				'post_title'  => sprintf( __( '%1$s at %2$s – %3$s', 'jetplus-airports' ), $f['service_label'], $code, $f['name'] ),
			),
			true
		);
		if ( ! is_wp_error( $post_id ) ) {
			foreach ( $f as $k => $v ) {
				update_post_meta( $post_id, '_jp_' . $k, $v );
			}
			update_post_meta( $post_id, '_jp_airport_id', (int) $airport->id );
			update_post_meta( $post_id, '_jp_airport_code', $code );
		}

		$lines = array(
			'Airport: ' . $airport->name . ' (' . $code . ')',
			'Page: ' . JP_Repository::url( $airport ),
			'Service: ' . $f['service_label'],
			'Name: ' . $f['name'],
			'Email: ' . $f['email'],
			'Phone: ' . $f['phone'],
			'Company: ' . $f['company'],
			'Date: ' . $f['date'],
			'Aircraft: ' . $f['aircraft'],
			'Passengers: ' . $f['pax'],
			'',
			$f['message'],
		);
		wp_mail(
			JP_Settings::get( 'lead_email' ),
			/* translators: 1: service, 2: airport code */
			sprintf( __( 'New airport lead: %1$s at %2$s', 'jetplus-airports' ), $f['service_label'], $code ),
			implode( "\n", $lines ),
			array( 'Reply-To: ' . $f['name'] . ' <' . $f['email'] . '>' )
		);

		do_action( 'jp_airports_lead_created', $post_id, $f, $airport );

		wp_safe_redirect( add_query_arg( 'jp_lead', 'sent', $back ) . '#jp-lead' );
		exit;
	}

	/* --------------------------------------------------------------- admin */

	public static function columns( $cols ) {
		return array(
			'cb'       => $cols['cb'] ?? '',
			'title'    => __( 'Lead', 'jetplus-airports' ),
			'jp_email' => __( 'Email', 'jetplus-airports' ),
			'jp_phone' => __( 'Phone', 'jetplus-airports' ),
			'jp_date'  => __( 'Arrival', 'jetplus-airports' ),
			'date'     => __( 'Received', 'jetplus-airports' ),
		);
	}

	public static function column( $col, $post_id ) {
		$map = array( 'jp_email' => '_jp_email', 'jp_phone' => '_jp_phone', 'jp_date' => '_jp_date' );
		if ( isset( $map[ $col ] ) ) {
			echo esc_html( get_post_meta( $post_id, $map[ $col ], true ) );
		}
	}

	public static function meta_box() {
		add_meta_box(
			'jp_lead_details',
			__( 'Request details', 'jetplus-airports' ),
			static function ( $post ) {
				$fields = array(
					'airport_code'  => __( 'Airport', 'jetplus-airports' ),
					'service_label' => __( 'Service', 'jetplus-airports' ),
					'name'          => __( 'Name', 'jetplus-airports' ),
					'email'         => __( 'Email', 'jetplus-airports' ),
					'phone'         => __( 'Phone', 'jetplus-airports' ),
					'company'       => __( 'Company', 'jetplus-airports' ),
					'date'          => __( 'Arrival date', 'jetplus-airports' ),
					'aircraft'      => __( 'Aircraft', 'jetplus-airports' ),
					'pax'           => __( 'Passengers', 'jetplus-airports' ),
					'message'       => __( 'Message', 'jetplus-airports' ),
				);
				echo '<table class="form-table"><tbody>';
				foreach ( $fields as $k => $label ) {
					echo '<tr><th>' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( get_post_meta( $post->ID, '_jp_' . $k, true ) ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			},
			self::CPT,
			'normal',
			'high'
		);
	}
}
