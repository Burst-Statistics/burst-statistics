<?php
namespace Burst\Admin\Cron;

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Executes registered daily jobs sequentially through a time-budgeted queue.
 *
 * Jobs register via the burst_daily_jobs filter with callback, weight, and order.
 * The daily event enqueues jobs in priority order. A single runner event executes
 * tasks within a 20-second time budget per tick, yields after heavy jobs so
 * iterative chains do not overlap, and records per-job telemetry in Admin_Options.
 *
 * A heavy job that waits for an active chain does not hold up the jobs behind it:
 * light jobs run past it, later heavy jobs keep their order behind it. A heavy job
 * is never blocked by its own chain (its `chain_hooks`), and runs anyway once it
 * has waited MAX_HEAVY_WAIT, so a chain that never ends cannot starve the queue.
 */
class Job_Runner {

	public const CRON_HOOK            = 'burst_daily_job_runner';
	public const QUEUE_KEY            = 'daily_job_queue';
	public const QUEUED_AT_KEY        = 'daily_job_queued_at';
	public const TELEMETRY_KEY        = 'daily_job_telemetry';
	public const LOCK_KEY             = 'burst_running_daily_queue';
	public const TIME_BUDGET          = 20;
	public const RESCHEDULE_DELAY     = 120;
	public const ACTIVE_CHAIN_HORIZON = 15 * MINUTE_IN_SECONDS;
	public const MAX_HEAVY_WAIT       = 6 * HOUR_IN_SECONDS;
	public const WEIGHT_LIGHT         = 'light';
	public const WEIGHT_HEAVY         = 'heavy';

	/**
	 * Register cron action hooks.
	 */
	public static function init(): void {
		add_action( 'burst_daily', [ self::class, 'enqueue_daily_jobs' ] );
		add_action( self::CRON_HOOK, [ self::class, 'run_queue' ] );
	}

	/**
	 * Retrieve and sort all registered daily jobs.
	 *
	 * @return array<string, array{callback: callable, weight: string, order: int, chain_hooks: string[]}>
	 */
	public static function get_registered_jobs(): array {
		/**
		 * Filters the list of registered daily jobs.
		 *
		 * `chain_hooks` lists the cron hooks of the job's own iteration chain. A job
		 * that continues its own chain is not blocked by it; the job's callback must
		 * guard against running concurrently with that chain itself.
		 *
		 * @param array<string, array{callback: callable, weight?: string, order?: int, chain_hooks?: string[]}> $jobs Registered jobs.
		 */
		$filtered = (array) apply_filters( 'burst_daily_jobs', [] );
		$jobs     = [];

		foreach ( $filtered as $id => $config ) {
			if ( ! is_string( $id ) || '' === $id || ! is_array( $config ) ) {
				continue;
			}

			$callback = $config['callback'] ?? null;
			if ( ! is_callable( $callback ) ) {
				continue;
			}

			$weight = isset( $config['weight'] ) && self::WEIGHT_HEAVY === $config['weight']
				? self::WEIGHT_HEAVY
				: self::WEIGHT_LIGHT;

			$order = isset( $config['order'] ) && is_numeric( $config['order'] )
				? (int) $config['order']
				: 100;

			$chain_hooks = isset( $config['chain_hooks'] ) && is_array( $config['chain_hooks'] )
				? array_values( array_filter( $config['chain_hooks'], 'is_string' ) )
				: [];

			$jobs[ $id ] = [
				'callback'    => $callback,
				'weight'      => $weight,
				'order'       => $order,
				'chain_hooks' => $chain_hooks,
			];
		}

		uasort(
			$jobs,
			static function ( array $a, array $b ): int {
				return $a['order'] <=> $b['order'];
			}
		);

		return $jobs;
	}

	/**
	 * Enqueue all registered daily jobs when burst_daily fires.
	 */
	public static function enqueue_daily_jobs(): void {
		if ( ! apply_filters( 'burst_distribute_daily_jobs', true ) ) {
			self::run_all_synchronously();
			return;
		}

		$registered = self::get_registered_jobs();
		if ( empty( $registered ) ) {
			return;
		}

		self::enqueue_job_ids( array_keys( $registered ), $registered );
	}

	/**
	 * Enqueue a single registered daily job through the coordinated runner queue.
	 *
	 * @param string $job_id Registered job ID.
	 * @return bool True if the job was queued or executed, false on invalid job or lock failure.
	 */
	public static function enqueue_job( string $job_id ): bool {
		$registered = self::get_registered_jobs();
		if ( ! isset( $registered[ $job_id ] ) ) {
			return false;
		}

		if ( ! apply_filters( 'burst_distribute_daily_jobs', true ) ) {
			if ( self::WEIGHT_HEAVY === $registered[ $job_id ]['weight'] && self::is_heavy_chain_active( $registered[ $job_id ]['chain_hooks'] ) ) {
				return self::enqueue_job_ids( [ $job_id ], $registered, self::RESCHEDULE_DELAY );
			}
			self::run_all_synchronously( [ $job_id ] );
			return true;
		}

		return self::enqueue_job_ids( [ $job_id ], $registered );
	}

	/**
	 * Merge job IDs into the persisted queue under the queue-state lock and ensure CRON_HOOK is scheduled.
	 *
	 * Records when each job was first queued, so a heavy job that keeps waiting
	 * can be released after MAX_HEAVY_WAIT; re-queuing a waiting job keeps its time.
	 *
	 * @param string[]                                                                                    $job_ids    Job IDs to enqueue.
	 * @param array<string, array{callback: callable, weight: string, order: int, chain_hooks: string[]}> $registered Registered jobs.
	 * @param int                                                                                         $delay      Seconds from now to schedule CRON_HOOK when unscheduled.
	 * @return bool True when queue persistence succeeded, false on lock timeout or write failure.
	 */
	private static function enqueue_job_ids( array $job_ids, array $registered, int $delay = 0 ): bool {
		return self::with_queue_lock(
			static function () use ( $job_ids, $registered, $delay ): bool {
				$existing = self::get_queue( true );
				$merged   = array_values( array_unique( array_merge( $existing, $job_ids ) ) );

				// Sort merged queue by registered job order.
				usort(
					$merged,
					static function ( string $a, string $b ) use ( $registered ): int {
						$order_a = $registered[ $a ]['order'] ?? 100;
						$order_b = $registered[ $b ]['order'] ?? 100;
						return $order_a <=> $order_b;
					}
				);

				$queued_at = self::get_queued_at( true );
				$now       = time();
				foreach ( $merged as $job_id ) {
					if ( ! isset( $queued_at[ $job_id ] ) ) {
						$queued_at[ $job_id ] = $now;
					}
				}
				$queued_at = array_intersect_key( $queued_at, array_flip( $merged ) );

				if ( ! self::persist_queue( $merged, $queued_at ) ) {
					return false;
				}

				if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
					wp_schedule_single_event( $now + max( 0, $delay ), self::CRON_HOOK );
				}

				return true;
			},
			false
		);
	}

	/**
	 * Check whether any of the given cron hooks are scheduled to run within the horizon timestamp.
	 *
	 * Distinguishes active chain iterations (due now or within a few minutes) from long
	 * retry backoff waits such as a stalled migration scheduled for tomorrow.
	 *
	 * @param string[] $hooks   Cron hook names.
	 * @param int      $horizon Latest Unix timestamp considered active.
	 */
	public static function has_scheduled_hook_within( array $hooks, int $horizon ): bool {
		$crons = _get_cron_array();
		if ( empty( $crons ) || ! is_array( $crons ) ) {
			return false;
		}

		foreach ( $crons as $timestamp => $cron ) {
			if ( ! is_numeric( $timestamp ) || ! is_array( $cron ) ) {
				continue;
			}
			if ( (int) $timestamp > $horizon ) {
				continue;
			}
			foreach ( $hooks as $hook ) {
				if ( ! empty( $cron[ $hook ] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Check whether an ongoing heavy background chain is actively scheduled or running.
	 *
	 * @param string[] $ignore_hooks Cron hooks of the caller's own chain, which do not count as blocking.
	 * @return bool True when another heavy chain is active.
	 */
	public static function is_heavy_chain_active( array $ignore_hooks = [] ): bool {
		$iteration_hooks = [
			'burst_archive_iteration',
			'burst_upgrade_iteration',
			'burst_visitor_bitmaps_iteration',
			'burst_detect_malicious_data',
			'burst_check_for_anomalies',
			'burst_process_quick_wins_single_event',
			'burst_ai_crawler_backfill',
			'burst_ai_crawler_fold_pages',
			'burst_ai_crawler_page_retention',
			'burst_import_iteration',
			'burst_export_cron_iteration',
			'burst_year_in_review_iteration',
		];
		$iteration_hooks = array_values( array_diff( $iteration_hooks, $ignore_hooks ) );

		$is_active = self::has_scheduled_hook_within( $iteration_hooks, time() + self::ACTIVE_CHAIN_HORIZON );

		if ( ! $is_active && (
			(bool) get_transient( 'burst_upgrade_running' )
			|| (bool) get_transient( 'burst_running_archiver' )
			|| (bool) get_transient( 'burst_running_restore' )
			|| (bool) get_transient( 'burst_running_delete' )
			|| (bool) get_transient( 'burst_archive_locked' )
		) ) {
			$is_active = true;
		}

		/**
		 * Filter whether any heavy chain is currently active.
		 *
		 * @param bool     $is_active    True if an iteration chain is running.
		 * @param string[] $ignore_hooks Cron hooks of the caller's own chain, which do not count as blocking.
		 */
		return (bool) apply_filters( 'burst_is_heavy_chain_active', $is_active, $ignore_hooks );
	}

	/**
	 * Process the daily job queue within the configured time budget.
	 *
	 * @return array<string, array{status: string, duration: float, error: ?string}>
	 */
	public static function run_queue(): array {
		if ( ! self::acquire_lock() ) {
			return [];
		}

		$acquired_transient = false;
		try {
			if ( (bool) get_transient( self::LOCK_KEY ) ) {
				self::reconcile_queue_schedule( false );
				return [];
			}

			if ( empty( self::get_queue( true ) ) ) {
				return [];
			}

			set_transient( self::LOCK_KEY, true, self::TIME_BUDGET + 10 );
			$acquired_transient = true;

			$registered = self::get_registered_jobs();
			$start_time = microtime( true );
			$results    = [];

			while ( ( microtime( true ) - $start_time ) < self::TIME_BUDGET ) {
				$decision = self::pop_next_job( $registered );
				if ( 'empty' === $decision['action'] ) {
					break;
				}
				if ( 'yield' === $decision['action'] ) {
					return $results;
				}

				$job_id   = $decision['job_id'];
				$is_heavy = $decision['is_heavy'];

				$results[ $job_id ] = self::execute_job( $job_id, $decision['job'] );

				// Yield immediately after a heavy job finishes so its follow-up chain gets full resources.
				if ( $is_heavy ) {
					break;
				}
			}

			self::reconcile_queue_schedule( true );

			return $results;
		} finally {
			if ( $acquired_transient ) {
				delete_transient( self::LOCK_KEY );
			}
			self::release_lock();
		}
	}

	/**
	 * Reconcile the runner cron schedule against fresh queue state under the queue-state lock.
	 *
	 * @param bool $clear_if_empty Whether to unschedule CRON_HOOK when the queue is empty.
	 */
	private static function reconcile_queue_schedule( bool $clear_if_empty ): void {
		$reconciled = self::with_queue_lock(
			static function () use ( $clear_if_empty ): bool {
				if ( empty( self::get_queue( true ) ) ) {
					if ( $clear_if_empty ) {
						wp_clear_scheduled_hook( self::CRON_HOOK );
					}
				} else {
					self::schedule_next_run();
				}
				return true;
			},
			false
		);

		if ( ! $reconciled ) {
			self::schedule_next_run();
		}
	}

	/**
	 * Pop the next runnable job from fresh persisted queue state under the queue-state lock.
	 *
	 * Unregistered IDs are pruned. The job that runs is chosen by select_runnable_index(),
	 * so a blocked heavy job does not hold up the runnable jobs queued behind it.
	 *
	 * @param array<string, array{callback: callable, weight: string, order: int, chain_hooks: string[]}> $registered Registered jobs.
	 * @return array{action: string, job_id?: string, job?: array{callback: callable, weight: string, order: int, chain_hooks: string[]}, is_heavy?: bool}
	 */
	private static function pop_next_job( array $registered ): array {
		$decision = self::with_queue_lock(
			static function () use ( $registered ): array {
				$stored_queue = self::get_queue( true );
				$queue        = array_values(
					array_filter(
						$stored_queue,
						static function ( $job_id ) use ( $registered ): bool {
							return is_string( $job_id ) && isset( $registered[ $job_id ] );
						}
					)
				);
				$queued_at    = array_intersect_key( self::get_queued_at( true ), array_flip( $queue ) );

				if ( $queue !== $stored_queue && ! self::persist_queue( $queue, $queued_at ) ) {
					self::schedule_next_run();
					return [ 'action' => 'yield' ];
				}

				if ( empty( $queue ) ) {
					return [ 'action' => 'empty' ];
				}

				$index = self::select_runnable_index( $queue, $registered, $queued_at );

				// Only heavy jobs waiting for an active chain are left: yield and reschedule.
				if ( null === $index ) {
					self::schedule_next_run();
					return [ 'action' => 'yield' ];
				}

				$job_id   = $queue[ $index ];
				$job      = $registered[ $job_id ];
				$is_heavy = self::WEIGHT_HEAVY === $job['weight'];

				// Dequeue and persist before execution; yield if persistence fails so the callback
				// is never dispatched while still in the persisted queue.
				array_splice( $queue, $index, 1 );
				unset( $queued_at[ $job_id ] );
				if ( ! self::persist_queue( $queue, $queued_at ) ) {
					self::schedule_next_run();
					return [ 'action' => 'yield' ];
				}

				// Schedule the continuation tick before running the callback so a hard PHP fatal
				// (OOM or timeout) cannot strand remaining queued jobs until the next daily run.
				if ( ! empty( $queue ) ) {
					self::schedule_next_run();
				}

				return [
					'action'   => 'run',
					'job_id'   => $job_id,
					'job'      => $job,
					'is_heavy' => $is_heavy,
				];
			},
			null
		);

		if ( null === $decision ) {
			self::schedule_next_run();
			return [ 'action' => 'yield' ];
		}

		return $decision;
	}

	/**
	 * Find the queue position of the first job that may run now.
	 *
	 * Light jobs always may run. A heavy job waits while another heavy chain is active,
	 * unless it has waited MAX_HEAVY_WAIT since it was queued. Once a heavy job waits,
	 * the heavy jobs behind it wait too, so heavy jobs keep their registered order;
	 * light jobs behind it still run.
	 *
	 * @param string[]                                                                                    $queue      Queued job IDs, all registered.
	 * @param array<string, array{callback: callable, weight: string, order: int, chain_hooks: string[]}> $registered Registered jobs.
	 * @param array<string, int>                                                                          $queued_at  Unix time each job was queued.
	 * @return int|null Queue index of the job to run, or null when no job may run now.
	 */
	private static function select_runnable_index( array $queue, array $registered, array $queued_at ): ?int {
		$heavy_waiting = false;
		$now           = time();

		foreach ( $queue as $index => $job_id ) {
			$job = $registered[ $job_id ];
			if ( self::WEIGHT_HEAVY !== $job['weight'] ) {
				return $index;
			}
			if ( $heavy_waiting ) {
				continue;
			}

			$is_overdue = isset( $queued_at[ $job_id ] ) && ( $now - (int) $queued_at[ $job_id ] ) >= self::MAX_HEAVY_WAIT;
			if ( $is_overdue || ! self::is_heavy_chain_active( $job['chain_hooks'] ) ) {
				return $index;
			}
			$heavy_waiting = true;
		}

		return null;
	}

	/**
	 * Write the queue and the queued-at times together, so they cannot drift apart.
	 *
	 * Must run under the queue-state lock.
	 *
	 * @param string[]           $queue     Queued job IDs.
	 * @param array<string, int> $queued_at Unix time each queued job was queued.
	 * @return bool True when both values are stored.
	 */
	private static function persist_queue( array $queue, array $queued_at ): bool {
		return Admin_Options::merge(
			Admin_Option_Category::CORE,
			[
				self::QUEUE_KEY     => array_values( $queue ),
				self::QUEUED_AT_KEY => $queued_at,
			]
		);
	}

	/**
	 * Build a site-specific MySQL advisory lock name for queue-state read/modify/write mutations.
	 */
	private static function queue_lock_name(): string {
		global $wpdb;
		return 'burst_daily_qstate_' . substr( hash( 'sha256', $wpdb->prefix . ':daily_qstate' ), 0, 32 );
	}

	/**
	 * Execute a short queue-state mutation under a dedicated site-specific lock.
	 *
	 * Refuses to execute the callback on lock timeout so stale unlocked reads
	 * never overwrite concurrent queue or telemetry mutations.
	 *
	 * @template TReturn
	 * @template TTimeout
	 * @param callable(): TReturn $callback   Queue-state operation.
	 * @param TTimeout            $on_timeout Value returned when lock acquisition fails.
	 * @return TReturn|TTimeout
	 */
	private static function with_queue_lock( callable $callback, $on_timeout = null ) {
		global $wpdb;
		$lock_name = self::queue_lock_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Short mutex serializing queue mutations across cron/CLI.
		$acquired = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 2 )', $lock_name ) );
		if ( ! $acquired ) {
			return $on_timeout;
		}

		try {
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases queue-state advisory lock.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock_name ) );
		}
	}

	/**
	 * Build a site-specific MySQL advisory lock name for daily queue execution.
	 */
	private static function lock_name(): string {
		global $wpdb;
		return 'burst_daily_queue_' . substr( hash( 'sha256', $wpdb->prefix . ':daily_queue' ), 0, 32 );
	}

	/**
	 * Acquire a non-blocking, atomic, site-specific lock before reading the queue.
	 */
	private static function acquire_lock(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic cross-process site mutex.
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', self::lock_name() ) );
	}

	/**
	 * Release the site-specific daily queue lock.
	 */
	private static function release_lock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the matching advisory lock.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name() ) );
	}

	/**
	 * Schedule the next runner tick if not already queued.
	 */
	public static function schedule_next_run(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + self::RESCHEDULE_DELAY, self::CRON_HOOK );
		}
	}

	/**
	 * Execute registered jobs synchronously.
	 *
	 * Used for CLI commands, testing environments, or when distribution is disabled.
	 *
	 * @param string[] $job_ids Optional subset of job IDs to run. Defaults to all registered jobs in order.
	 * @return array<string, array{status: string, duration: float, error: ?string}>
	 */
	public static function run_all_synchronously( array $job_ids = [] ): array {
		$registered = self::get_registered_jobs();
		$to_run     = empty( $job_ids ) ? array_keys( $registered ) : $job_ids;
		$results    = [];

		foreach ( $to_run as $job_id ) {
			if ( ! isset( $registered[ $job_id ] ) ) {
				continue;
			}

			$results[ $job_id ] = self::execute_job( $job_id, $registered[ $job_id ] );
		}

		// Remove executed jobs from the persisted queue under the queue-state lock.
		self::with_queue_lock(
			static function () use ( $results ): void {
				$queue = self::get_queue( true );
				if ( empty( $queue ) ) {
					return;
				}

				$remaining_queue = array_values( array_diff( $queue, array_keys( $results ) ) );
				$queued_at       = array_intersect_key( self::get_queued_at( true ), array_flip( $remaining_queue ) );
				if ( self::persist_queue( $remaining_queue, $queued_at ) && empty( $remaining_queue ) ) {
					wp_clear_scheduled_hook( self::CRON_HOOK );
				}
			}
		);

		return $results;
	}

	/**
	 * Execute a single job, firing lifecycle actions and tracking telemetry.
	 *
	 * @param string                                                                       $job_id Job ID.
	 * @param array{callback: callable, weight: string, order: int, chain_hooks: string[]} $job    Job configuration.
	 * @return array{status: string, duration: float, error: ?string}
	 */
	private static function execute_job( string $job_id, array $job ): array {
		// Mark as running before execution and clear stale duration/error from prior runs.
		self::update_job_telemetry(
			$job_id,
			[
				'status'   => 'running',
				'duration' => null,
				'error'    => null,
				'last_run' => time(),
			]
		);

		$job_start = microtime( true );
		$status    = 'completed';
		$error     = null;

		try {
			/**
			 * Action fired immediately before running a daily job.
			 *
			 * @param string $job_id The job ID.
			 */
			do_action( 'burst_before_daily_job', $job_id );

			call_user_func( $job['callback'] );

			/**
			 * Action fired immediately after a daily job successfully runs.
			 *
			 * @param string $job_id The job ID.
			 */
			do_action( 'burst_after_daily_job', $job_id );
		} catch ( \Throwable $e ) {
			$status = 'failed';
			$error  = $e->getMessage();

			/**
			 * Action fired when a daily job throws an exception.
			 *
			 * @param string     $job_id The job ID.
			 * @param \Throwable $e      The caught exception.
			 */
			do_action( 'burst_daily_job_failed', $job_id, $e );
		}

		$duration = microtime( true ) - $job_start;

		self::update_job_telemetry(
			$job_id,
			[
				'status'   => $status,
				'duration' => $duration,
				'error'    => $error,
				'last_run' => time(),
			]
		);

		return [
			'status'   => $status,
			'duration' => $duration,
			'error'    => $error,
		];
	}

	/**
	 * Retrieve all job telemetry from Admin_Options (DIAGNOSTICS).
	 *
	 * @param bool $force Whether to bypass request and object caches.
	 * @return array<string, array{status?: string, duration?: ?float, error?: ?string, last_run?: int}>
	 */
	public static function get_telemetry( bool $force = false ): array {
		return (array) Admin_Options::get( Admin_Option_Category::DIAGNOSTICS, self::TELEMETRY_KEY, [], $force );
	}

	/**
	 * Update telemetry data for a specific job in Admin_Options (DIAGNOSTICS).
	 *
	 * @param string               $job_id Job ID.
	 * @param array<string, mixed> $data   Telemetry data. Explained: array of telemetry values (status, duration, error, last_run).
	 */
	public static function update_job_telemetry( string $job_id, array $data ): void {
		self::with_queue_lock(
			static function () use ( $job_id, $data ): void {
				$telemetry            = self::get_telemetry( true );
				$existing             = $telemetry[ $job_id ] ?? [];
				$telemetry[ $job_id ] = array_merge( $existing, $data );

				Admin_Options::update( Admin_Option_Category::DIAGNOSTICS, self::TELEMETRY_KEY, $telemetry );
			}
		);
	}

	/**
	 * Retrieve current queued job IDs.
	 *
	 * @param bool $force Whether to bypass request and object caches.
	 * @return string[]
	 */
	public static function get_queue( bool $force = false ): array {
		return (array) Admin_Options::get( Admin_Option_Category::CORE, self::QUEUE_KEY, [], $force );
	}

	/**
	 * Retrieve the Unix time each queued job was first queued.
	 *
	 * @param bool $force Whether to bypass request and object caches.
	 * @return array<string, int>
	 */
	public static function get_queued_at( bool $force = false ): array {
		return (array) Admin_Options::get( Admin_Option_Category::CORE, self::QUEUED_AT_KEY, [], $force );
	}

	/**
	 * Clear the queue.
	 */
	public static function clear_queue(): void {
		self::with_queue_lock(
			static function (): bool {
				return self::persist_queue( [], [] );
			},
			false
		);
	}
}
