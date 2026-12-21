<?php
/**
 * Removes plugin data on delete, only when the "Delete data" setting is on.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$jp_settings = get_option( 'jp_airports_settings', array() );
if ( empty( $jp_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'jp_airports', 'jp_runways', 'jp_frequencies', 'jp_airport_overrides' ) as $jp_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$jp_table}" ); // phpcs:ignore WordPress.DB
}

$jp_leads = get_posts(
	array(
		'post_type'   => 'jp_airport_lead',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
foreach ( $jp_leads as $jp_lead ) {
	wp_delete_post( $jp_lead, true );
}

foreach ( array( 'jp_airports_settings', 'jp_airports_db_version', 'jp_airports_last_sync', 'jp_airports_flush_rules' ) as $jp_option ) {
	delete_option( $jp_option );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_jp\_%' OR option_name LIKE '\_transient\_timeout\_jp\_%'" ); // phpcs:ignore WordPress.DB
wp_clear_scheduled_hook( 'jp_airports_daily_sync' );
