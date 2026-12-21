<?php
/**
 * Daily WP-Cron sync.
 */

defined( 'ABSPATH' ) || exit;

class JP_Sync {

	const HOOK = 'jp_airports_daily_sync';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_cron' ) );
		add_action( 'update_option_' . JP_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	public static function schedule() {
		if ( JP_Settings::get( 'auto_sync' ) && ! wp_next_scheduled( self::HOOK ) ) {
			// 03:17 site time tomorrow: off-peak and not on the hour.
			$ts = strtotime( 'tomorrow 03:17', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
			wp_schedule_event( $ts, 'daily', self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function reschedule() {
		self::unschedule();
		self::schedule();
	}

	public static function run_cron() {
		$importer = new JP_Importer();
		$importer->run();
	}
}
