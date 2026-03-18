<?php
defined( 'ABSPATH' ) || exit;

/**
 * Manages the WP-Cron schedule for automatic image cleanup.
 */
class DOSPI_Cron {

	const HOOK = 'dospi_auto_cleanup';

	public static function init() {
		add_action( self::HOOK, [ 'DOSPI_Processor', 'run_auto_cleanup' ] );
		add_filter( 'cron_schedules', [ __CLASS__, 'add_schedules' ] );
	}

	/**
	 * Register a weekly cron interval (WordPress only ships with daily/twicedaily/hourly).
	 *
	 * @param  array $schedules
	 * @return array
	 */
	public static function add_schedules( $schedules ) {
		$schedules['dospi_weekly'] = [
			'interval' => WEEK_IN_SECONDS,
			'display'  => __( 'Once Weekly', 'dospi' ),
		];

		return $schedules;
	}

	/**
	 * Schedule the cleanup event if it isn't already scheduled.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			$frequency = get_option( 'dospi_cron_frequency', 'daily' );
			wp_schedule_event( time(), $frequency, self::HOOK );
		}
	}

	/**
	 * Remove the scheduled event.
	 */
	public static function unschedule() {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * Change the cron frequency, rescheduling immediately.
	 *
	 * @param string $frequency WP cron interval key.
	 */
	public static function reschedule( $frequency = 'daily' ) {
		self::unschedule();
		wp_schedule_event( time(), $frequency, self::HOOK );
	}

	/**
	 * Return a human-readable description of the next scheduled run.
	 *
	 * @return string
	 */
	public static function next_run_label() {
		$timestamp = wp_next_scheduled( self::HOOK );

		if ( ! $timestamp ) {
			return __( 'Not scheduled', 'dospi' );
		}

		return sprintf(
			/* translators: relative time, e.g. "in 3 hours" */
			__( 'In %s', 'dospi' ),
			human_time_diff( time(), $timestamp )
		);
	}
}
