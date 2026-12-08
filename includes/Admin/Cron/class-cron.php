<?php
namespace Burst\Admin\Cron;

use Burst\Frontend\Tracking\High_Traffic_Buffer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Cron {
	/**
	 * Constructor
	 */
	public function init(): void {
		add_action( 'init', [ $this, 'schedule_cron' ], 10, 2 );
		add_action( 'admin_init', [ $this, 'maybe_handle_cron_task' ], 10, 2 );
		add_filter( 'cron_schedules', [ $this, 'filter_cron_schedules' ], 10, 2 );
		add_action( 'burst_every_hour', [ $this, 'test_hourly_cron' ] );
		High_Traffic_Buffer::init();
		Job_Runner::init();
	}

	/**
	 * Check if the hourly cron is working.
	 */
	public function test_hourly_cron(): void {
		update_option( 'burst_last_cron_hit', time(), false );
	}

	/**
	 * Schedule cron jobs
	 *
	 * Else start the functions.
	 */
	public function schedule_cron(): void {
		// First run 5 seconds in the future, not at time(): scheduling happens
		// on the (re)activation request, and a first run in the same instant
		// races the table install — the hooks would fire against tables that
		// are still being (re)created.
		$first_run = time() + 5;
		if ( ! wp_next_scheduled( 'burst_every_ten_minutes' ) ) {
			wp_schedule_event( $first_run, 'burst_every_ten_minutes', 'burst_every_ten_minutes' );
		}

		if ( ! wp_next_scheduled( 'burst_every_hour' ) ) {
			wp_schedule_event( $first_run, 'burst_every_hour', 'burst_every_hour' );
		}
		if ( ! wp_next_scheduled( 'burst_daily' ) ) {
			wp_schedule_event( $first_run, 'burst_daily', 'burst_daily' );
		}
		if ( ! wp_next_scheduled( 'burst_weekly' ) ) {
			wp_schedule_event( $first_run, 'burst_weekly', 'burst_weekly' );
		}
		if ( ! wp_next_scheduled( 'burst_monthly' ) ) {
			wp_schedule_event( $first_run, 'burst_monthly', 'burst_monthly' );
		}

		// With the mode off the processor is left alone: it ingests what is still
		// buffered and then stops itself.
		if ( High_Traffic_Buffer::is_buffer_enabled() && ! wp_next_scheduled( 'burst_process_buffer' ) ) {
			wp_schedule_event( $first_run, 'burst_every_minute', 'burst_process_buffer' );
		}
	}

	/**
	 * Check if the cron has run within the specified threshold.
	 *
	 * @param int $threshold Max seconds since last cron hit. Defaults to 24 hours.
	 * @return bool True if cron was active within the threshold.
	 */
	public static function is_cron_active( int $threshold = DAY_IN_SECONDS ): bool {
		$now           = time();
		$last_cron_hit = get_option( 'burst_last_cron_hit', 0 );
		$diff          = $now - $last_cron_hit;
		return $diff <= $threshold;
	}

	/**
	 * Check if the cron has run the last 24 hours
	 */
	public function maybe_handle_cron_task(): void {
		$cron_active     = self::is_cron_active();
		$cron_task_added = \Burst\burst_loader()->admin->tasks->has_task( 'cron' );
		if ( $cron_active && $cron_task_added ) {
			\Burst\burst_loader()->admin->tasks->dismiss_task( 'cron' );
		}

		if ( ! $cron_active && ! $cron_task_added ) {
			\Burst\burst_loader()->admin->tasks->add_task( 'cron' );
		}
	}

	/**
	 * Filter to add custom cron schedules.
	 *
	 * @param array<string, array{interval: int, display: string}> $schedules An array of existing cron schedules.
	 * @return array<string, array{interval: int, display: string}> Modified cron schedules.
	 */
	public function filter_cron_schedules( array $schedules ): array {
		$schedules['burst_daily']             = [
			'interval' => DAY_IN_SECONDS,
			'display'  => 'Once every day',
		];
		$schedules['burst_every_ten_minutes'] = [
			'interval' => 10 * MINUTE_IN_SECONDS,
			'display'  => 'Once every 10 minutes',
		];
		$schedules['burst_every_hour']        = [
			'interval' => HOUR_IN_SECONDS,
			'display'  => 'Once every hour',
		];
		$schedules['burst_weekly']            = [
			'interval' => WEEK_IN_SECONDS,
			'display'  => 'Once every week',
		];
		$schedules['burst_every_minute']      = [
			'interval' => MINUTE_IN_SECONDS,
			'display'  => 'Once every minute',
		];
		$schedules['burst_monthly']           = [
			'interval' => MONTH_IN_SECONDS,
			'display'  => 'Once every month',
		];

		return $schedules;
	}
}
