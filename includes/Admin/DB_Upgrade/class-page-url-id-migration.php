<?php
/**
 * SQL operations for the upgrade runner's page dictionary tasks.
 *
 * @package Burst
 */
namespace Burst\Admin\DB_Upgrade;

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Admin\Statistics\Page_Url_Read_Selection;
use Burst\Traits\Database_Helper;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Prepare dictionary-reference storage and fill one range supplied by the batch runner.
 */
final class Page_Url_Id_Migration {
	use Database_Helper;
	use Page_Dictionary_Seed;

	/**
	 * Initial upgrade task.
	 */
	public const TASK = 'statistics_page_url_id';

	/**
	 * Bounded maintenance task for late or failed dictionary references.
	 */
	public const REPAIR_TASK = 'repair_page_url_ids';

	/**
	 * Admin_Options key (CORE) holding the UTC day the daily maintenance
	 * last probed, so it runs once a day on any dispatcher path.
	 */
	private const PROBED_ON_KEY = 'page_url_id_probed_on';

	/**
	 * Seconds the read index build waits after it lost its lock wait to a
	 * running query, before it tries again.
	 */
	private const INDEX_RETRY_DELAY = 3600;

	/**
	 * Lost lock waits the index build backs off for before a further one
	 * counts as a failure: a site whose queries keep overlapping the commit
	 * then reaches the stalled notice instead of rebuilding every hour.
	 */
	private const MAX_INDEX_DEFERRALS = 6;

	/**
	 * Server errors for an ALTER the table cannot run with ALGORITHM=INSTANT
	 * (MySQL/MariaDB 1845 and 1846: not supported for this table, e.g.
	 * MyISAM, ROW_FORMAT=COMPRESSED or a FULLTEXT index; MySQL 4092: the
	 * table used up its instant row versions).
	 */
	private const INSTANT_REFUSED_ERRORS = [ 1845, 1846, 4092 ];

	/**
	 * ER_LOCK_WAIT_TIMEOUT: a metadata lock wait ran out.
	 */
	private const LOCK_WAIT_TIMEOUT_ERROR = 1205;

	/**
	 * Whether this worker is processing maintenance rather than the initial cutoff.
	 */
	private bool $is_repair;

	/**
	 * Whether prepare() put the migration on hold in this run, so the caller
	 * acts on this run's refusal, not on a hold flag left from before.
	 */
	private bool $held_in_run = false;

	/**
	 * Select the initial or maintenance task's metadata.
	 *
	 * @param bool $is_repair Whether to repair references after the initial migration.
	 */
	public function __construct( bool $is_repair = false ) {
		$this->is_repair = $is_repair;
	}

	/**
	 * Prepare the column and return the fixed ID boundary for this task.
	 *
	 * Failures are returned to the shared runner's retry handling. A table
	 * that refuses the instant column add (see INSTANT_REFUSED_ERRORS) puts
	 * the migration on hold instead, which the caller completes the task on.
	 *
	 * @return int|false Upper ID boundary, or false on failure.
	 * @throws RuntimeException Internally caught and exposed to the upgrade runner.
	 */
	public function prepare(): int|false {
		global $wpdb;
		try {
			$added    = $this->expand();
			$state    = $this->metadata( $this->task() );
			$boundary = $this->is_repair ? 'scan_bound' : 'cutoff_id';
			if ( ! isset( $state[ $boundary ] ) ) {
				$state[ $boundary ] = $this->read_number( "SELECT COALESCE(MAX(ID),0) FROM {$wpdb->prefix}burst_statistics" );
				if ( ! $this->is_repair ) {
					$state['cutoff_time'] = time();
				}
				if ( ! $this->save_metadata( $this->task(), $state ) ) {
					throw new RuntimeException( esc_html__( 'Unable to save the page dictionary migration boundary.', 'burst-statistics' ) );
				}
			}
			if ( $added ) {
				self::bump_db_cache_generation();
			}
			$this->publish_writes_ready();
			return (int) $state[ $boundary ];
		} catch ( RuntimeException $error ) {
			if ( in_array( $error->getCode(), self::INSTANT_REFUSED_ERRORS, true ) ) {
				$this->held_in_run = $this->hold();
			}
			$wpdb->last_error = $error->getMessage();
			return false;
		}
	}

	/**
	 * Fill one primary-key range without changing the recorded legacy fields.
	 *
	 * @param int $last Exclusive lower primary-key bound.
	 * @param int $end Inclusive upper primary-key bound.
	 * @return int|false Updated rows, or false to retain the runner's watermark.
	 * @throws RuntimeException Internally caught and exposed to the upgrade runner.
	 */
	public function backfill( int $last, int $end ): int|false {
		global $wpdb;
		try {
			$previous = $this->read_number( 'SELECT @@SESSION.innodb_lock_wait_timeout' );
			try {
				$this->write( 'SET SESSION innodb_lock_wait_timeout=2' );
				// Register the urls with the post id their hits carry, by the
				// seed's rule; a plain insert would give them page_id 0, and
				// dictionary reads would then group those hits under the url
				// instead of the post. The insert below adds what the seed
				// leaves out (404 urls), without a post id.
				if ( false === $this->seed_page_urls_batch( $last, $end, true ) ) {
					throw new RuntimeException( esc_html( $wpdb->last_error ) );
				}
				$this->write( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}burst_page_urls (page_url,page_id) SELECT DISTINCT page_url,0 FROM {$wpdb->prefix}burst_statistics WHERE ID>%d AND ID<=%d AND page_url_id=0 AND page_url<>''", $last, $end ) );
				$this->write( $wpdb->prepare( "UPDATE {$wpdb->prefix}burst_statistics s JOIN {$wpdb->prefix}burst_page_urls d ON d.page_url=s.page_url SET s.page_url_id=d.ID WHERE s.ID>%d AND s.ID<=%d AND s.page_url_id=0", $last, $end ) );
				$updated = (int) $wpdb->rows_affected;
			} finally {
				$this->write( $wpdb->prepare( 'SET SESSION innodb_lock_wait_timeout=%d', $previous ) );
			}
			if ( $this->read_number( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_statistics WHERE ID>%d AND ID<=%d AND page_url_id=0 AND page_url<>''", $last, $end ) ) > 0 ) {
				throw new RuntimeException( esc_html__( 'The bounded page dictionary backfill still contains unresolved URLs.', 'burst-statistics' ) );
			}
			$unresolvable = $this->read_number( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_statistics WHERE ID>%d AND ID<=%d AND page_url_id=0 AND page_url=''", $last, $end ) );
			if ( $unresolvable > 0 ) {
				$state                            = $this->metadata( $this->task() );
				$state['last_unresolvable_range'] = [
					'from_id' => $last + 1,
					'to_id'   => $end,
					'rows'    => $unresolvable,
				];
				if ( ! $this->save_metadata( $this->task(), $state ) ) {
					throw new RuntimeException( esc_html__( 'Unable to record unresolved page dictionary inputs.', 'burst-statistics' ) );
				}
			}
			return $updated;
		} catch ( RuntimeException $error ) {
			$wpdb->last_error = $error->getMessage();
			return false;
		}
	}

	/**
	 * Record how far this run verified references, so the daily repair only
	 * scans newer hits, and close a hold the run has resolved. A repair moves
	 * its start the way a quiet probe does (see advance_probe()): to the bound
	 * probed before it, one probe behind, so a hit still being written while
	 * it finished is probed again, and a rescan_from_start() written
	 * meanwhile survives. Without that, a day with a missing hit would leave
	 * the start where it was, and a site with one every day would rescan
	 * everything since the migration each day.
	 *
	 * The initial task first builds the read index and, once the coverage is
	 * stored, switches page reads to the dictionary. Hits that still lack a
	 * reference keep their legacy page_id in those reads.
	 *
	 * @return bool|string Whether the coverage is stored (false keeps the task
	 *                     pending), or DB_Upgrade::COMPLETION_DEFERRED while
	 *                     the index build waits for a quieter moment.
	 */
	public function complete(): bool|string {
		if ( ! $this->is_repair ) {
			$index = $this->add_read_index();
			if ( true !== $index ) {
				return $index;
			}
		}
		$state = $this->metadata( $this->task() );
		if ( $this->is_repair ) {
			$start = (int) ( $state['scanned_to'] ?? $this->metadata( self::TASK )['scanned_to'] ?? 0 );
			$state = $this->advance_probe( $state, $start, (int) ( $state['scan_bound'] ?? 0 ) );
		} else {
			$state['scanned_to'] = (int) ( $state['cutoff_id'] ?? 0 );
		}
		unset( $state['scan_bound'], $state['held'], $state['index_retry_after'], $state['index_deferrals'] );
		if ( ! $this->save_metadata( $this->task(), $state ) ) {
			return false;
		}
		if ( $this->is_repair ) {
			return true;
		}
		update_option( Page_Url_Read_Selection::MODE_OPTION, 'dictionary', false );
		return 'dictionary' === get_option( Page_Url_Read_Selection::MODE_OPTION );
	}

	/**
	 * Build the index dictionary page filters range-scan, online: reads and
	 * hit writes continue during the build. The short lock wait keeps the
	 * ALTER from queueing every hit write behind a long dashboard query. The
	 * build needs the table's metadata lock again to commit, so a query still
	 * running at that moment fails the finished build; that is no fault of
	 * the build, so it backs off for INDEX_RETRY_DELAY instead of spending the
	 * retry budget, up to MAX_INDEX_DEFERRALS times. Any other failure leaves
	 * the task pending for the runner's retry.
	 *
	 * @return bool|string Whether the index exists, or
	 *                     DB_Upgrade::COMPLETION_DEFERRED after a lost lock wait.
	 */
	private function add_read_index(): bool|string {
		global $wpdb;
		$index_name = $this->index_name_for_columns( Page_Url_Read_Selection::INDEX_COLUMNS );
		if ( $this->index_exists( 'burst_statistics', $index_name ) ) {
			return true;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- some hosts disable it; a failure only shortens the budget.
			@set_time_limit( 0 );
		}
		ignore_user_abort( true );
		try {
			$previous = $this->read_number( 'SELECT @@SESSION.lock_wait_timeout' );
			try {
				$this->write( 'SET SESSION lock_wait_timeout=2' );
				$this->write( "ALTER TABLE {$wpdb->prefix}burst_statistics ADD INDEX {$index_name} (" . implode( ', ', Page_Url_Read_Selection::INDEX_COLUMNS ) . '), ALGORITHM=INPLACE, LOCK=NONE' );
			} finally {
				$this->write( $wpdb->prepare( 'SET SESSION lock_wait_timeout=%d', $previous ) );
			}
		} catch ( RuntimeException $error ) {
			$wpdb->last_error = $error->getMessage();
			$state            = $this->metadata( self::TASK );
			$deferrals        = (int) ( $state['index_deferrals'] ?? 0 );
			if ( self::LOCK_WAIT_TIMEOUT_ERROR !== $error->getCode() || $deferrals >= self::MAX_INDEX_DEFERRALS ) {
				return false;
			}
			$state['index_deferrals']   = $deferrals + 1;
			$state['index_retry_after'] = time() + self::INDEX_RETRY_DELAY;
			return $this->save_metadata( self::TASK, $state ) ? DB_Upgrade::COMPLETION_DEFERRED : false;
		}
		return $this->index_exists( 'burst_statistics', $index_name );
	}

	/**
	 * Whether the read index build is backing off after it lost its lock
	 * wait, see add_read_index(). The task skips its turns until then.
	 *
	 * @return bool True while the initial task's backoff runs.
	 */
	public function index_build_deferred(): bool {
		return ! $this->is_repair && (int) ( $this->metadata( self::TASK )['index_retry_after'] ?? 0 ) > time();
	}

	/**
	 * Make the next daily repair probe from the first ID, after hits were
	 * restored below its start or a reset restarted the IDs. Stored in the
	 * metadata rather than the task watermark, so a repair batch running at
	 * the same time cannot overwrite it. The running repair's bound goes
	 * too: it can lie above the restarted IDs, and its completion would
	 * record it as probed. prepare() reads a fresh bound on the next batch.
	 * Nothing to do before the migration has added the column: the initial
	 * task covers those hits.
	 */
	public function rescan_from_start(): void {
		if ( ! $this->page_url_id_writes_ready() ) {
			return;
		}
		$state               = $this->metadata( self::REPAIR_TASK );
		$state['scanned_to'] = 0;
		unset( $state['probed_to'], $state['scan_bound'] );
		$this->save_metadata( self::REPAIR_TASK, $state );
	}

	/**
	 * Hold the migration on a server that cannot add the column instantly,
	 * instead of failing every attempt until the task is marked stalled. A
	 * table that refuses it on a capable server is held by prepare().
	 *
	 * @return bool Whether the task should complete without migrating.
	 */
	public function hold_if_unsupported(): bool {
		if ( $this->supports_instant_add_column() || $this->column_exists( 'burst_statistics', 'page_url_id' ) ) {
			return false;
		}
		return $this->hold();
	}

	/**
	 * Switch a statistics table the install just created to dictionary
	 * page writes and reads. The schema gave it the column, and it holds no
	 * hits to backfill, so no task runs. The read index is built here when
	 * the install skipped it: add_index() does nothing for a user who cannot
	 * manage Burst, and a later install no longer lists the index for an
	 * existing table. The initial task is recorded as covering nothing yet:
	 * the daily repair then probes every hit for a missing reference (see
	 * repair_start()).
	 * Side effects: writes the task metadata, the autoloaded write flag and
	 * the read mode option. When the column or the index cannot be put in
	 * place, it arms the migration task instead, which adds both online and
	 * backfills any hits; legacy page writes and reads stay correct meanwhile.
	 *
	 * @throws RuntimeException Internally caught and logged.
	 */
	public function activate_for_new_table(): void {
		if ( ! $this->column_exists( 'burst_statistics', 'page_url_id' ) || true !== $this->add_read_index() ) {
			self::error_log( 'The new statistics table misses the page_url_id column or its read index; the page dictionary migration adds them.' );
			$this->arm_db_upgrade( self::TASK );
			return;
		}
		try {
			if ( ! $this->save_metadata(
				self::TASK,
				[
					'cutoff_id'  => 0,
					'scanned_to' => 0,
				]
			) ) {
				throw new RuntimeException( esc_html__( 'Unable to save the page dictionary migration boundary.', 'burst-statistics' ) );
			}
			$this->publish_writes_ready();
		} catch ( RuntimeException $error ) {
			self::error_log( $error->getMessage() );
			return;
		}
		update_option( Page_Url_Read_Selection::MODE_OPTION, 'dictionary', false );
	}

	/**
	 * Whether the migration is waiting for a server or table that can add the
	 * column instantly. Read by the dashboard gate, so it stays one option read.
	 */
	public function is_held(): bool {
		return isset( $this->metadata( self::TASK )['held'] );
	}

	/**
	 * Whether a held migration may try again: on a server that supports
	 * instant DDL. A table that refused it is retried once a day this way,
	 * which costs one refused ALTER and resumes after the table is rebuilt.
	 */
	public function can_resume(): bool {
		return $this->is_held() && $this->supports_instant_add_column();
	}

	/**
	 * Whether prepare() put the migration on hold in this run.
	 *
	 * @return bool True when this run's instant column add was refused.
	 */
	public function held_in_run(): bool {
		return $this->held_in_run;
	}

	/**
	 * Lift the hold once the migration is armed again; prepare() holds it
	 * again if the table still refuses the instant column add. Side effect:
	 * writes the initial task's metadata. A failed write only leaves a stale
	 * flag that complete() clears: the armed task, not the flag, drives it.
	 */
	public function release_hold(): void {
		$state = $this->metadata( self::TASK );
		if ( ! isset( $state['held'] ) ) {
			return;
		}
		unset( $state['held'] );
		$this->save_metadata( self::TASK, $state );
	}

	/**
	 * Whether the statistics table lost the column after the migration
	 * published it: hit writes or page reads still use page_url_id while
	 * the table has none. That happens when the burst tables are restored
	 * from a backup made before the migration while the options stay, as
	 * dbDelta never adds the column to an existing table. Every hit insert
	 * and dictionary page read then fails until restart() runs.
	 *
	 * @return bool True when the published column is missing.
	 */
	public function column_lost(): bool {
		$is_published = $this->page_url_id_writes_ready() || ( new Page_Url_Read_Selection() )->is_enabled();
		return $is_published
			&& $this->table_exists( 'burst_statistics' )
			&& ! $this->column_exists( 'burst_statistics', 'page_url_id' );
	}

	/**
	 * Return a table that lost the column to the state before the
	 * migration, so the armed initial task adds it again and backfills
	 * every hit. Side effects: the task metadata of both tasks is cleared
	 * (the old cutoff and scan positions describe the table that is gone),
	 * then hit writes and page reads switch back to the legacy columns and
	 * the db cache generation is bumped, so no cached page identifiers of
	 * the old table are used.
	 *
	 * The metadata goes first: while the options still publish the column,
	 * column_lost() keeps reporting the table, so a failed write or a
	 * request that dies here is retried on the next dispatcher run.
	 *
	 * @return bool Whether the metadata was cleared; false leaves the column published.
	 */
	public function restart(): bool {
		if ( ! $this->save_metadata( self::TASK, [] ) || ! $this->save_metadata( self::REPAIR_TASK, [] ) ) {
			self::error_log( 'The statistics table lost its page_url_id column, but the page dictionary migration state could not be reset; retrying on the next run.' );
			return false;
		}
		update_option( 'burst_page_url_id_write_ready', false, true );
		update_option( Page_Url_Read_Selection::MODE_OPTION, 'legacy', false );
		self::bump_db_cache_generation();
		self::error_log( 'The statistics table lost its page_url_id column, probably restored from an older backup; the page dictionary migration runs again.' );
		return true;
	}

	/**
	 * Whether the daily maintenance probe has not run yet today (UTC).
	 *
	 * @return bool True when today's probe is still to run.
	 */
	public function probe_due(): bool {
		return gmdate( 'Y-m-d' ) !== Admin_Options::get( Admin_Option_Category::CORE, self::PROBED_ON_KEY );
	}

	/**
	 * Stamp today as probed, before the probe runs: a probe that fails is not
	 * retried until the next day. Side effect: writes the CORE admin options.
	 */
	public function mark_probed(): void {
		Admin_Options::update( Admin_Option_Category::CORE, self::PROBED_ON_KEY, gmdate( 'Y-m-d' ) );
	}

	/**
	 * Put the migration on hold until the daily probe can resume it.
	 *
	 * @return bool Whether the hold is stored.
	 */
	private function hold(): bool {
		$state         = $this->metadata( self::TASK );
		$state['held'] = time();
		return $this->save_metadata( self::TASK, $state );
	}

	/**
	 * Exclusive start of the next daily repair: where the last completed run
	 * stopped, when a newer hit still lacks its dictionary reference. Hits
	 * restored below that point are rescanned by the archive restore itself.
	 *
	 * Side effect: when nothing is missing, the repair metadata moves the
	 * start to the bound probed the previous day, so the probe reads about a
	 * day of hits instead of everything since the migration. Lagging one
	 * probe behind lets a hit that was still being written get probed again.
	 *
	 * @return int|null Start ID, or null when the migration has not completed, the probe failed or nothing needs repair.
	 */
	public function repair_start(): ?int {
		global $wpdb;
		$initial = $this->metadata( self::TASK );
		if ( ! isset( $initial['scanned_to'] ) ) {
			return null;
		}
		$repair = $this->metadata( self::REPAIR_TASK );
		$start  = (int) ( $repair['scanned_to'] ?? $initial['scanned_to'] );
		try {
			$max     = $this->read_number( "SELECT COALESCE(MAX(ID),0) FROM {$wpdb->prefix}burst_statistics" );
			$missing = $this->read_number( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}burst_statistics WHERE ID > %d AND ID <= %d AND page_url_id = 0 AND page_url <> '' LIMIT 1", $start, $max ) );
		} catch ( RuntimeException $error ) {
			return null;
		}
		if ( $missing > 0 ) {
			return $start;
		}
		$this->save_metadata( self::REPAIR_TASK, $this->advance_probe( $repair, $start, $max ) );
		return null;
	}

	/**
	 * Move the repair start one probe behind: to the bound probed before,
	 * which a repair or a quiet probe verified, and record the new bound.
	 *
	 * @param array<string, mixed> $repair Repair metadata.
	 * @param int                  $start  Start the probe or repair ran from.
	 * @param int                  $bound  Highest ID it verified.
	 * @return array<string, mixed> Updated repair metadata.
	 */
	private function advance_probe( array $repair, int $start, int $bound ): array {
		$repair['scanned_to'] = max( $start, (int) ( $repair['probed_to'] ?? $start ) );
		$repair['probed_to']  = $bound;
		return $repair;
	}

	/**
	 * Return the metadata key for this SQL worker.
	 */
	private function task(): string {
		return $this->is_repair ? self::REPAIR_TASK : self::TASK;
	}

	/**
	 * Read a task's metadata from the backend option store.
	 *
	 * @param string $task Task slug.
	 * @return array<string, mixed> Cutoff, coverage, hold and unresolved-range metadata.
	 */
	private function metadata( string $task ): array {
		return (array) Admin_Options::get( Admin_Option_Category::CORE, $task . '_metadata', [] );
	}

	/**
	 * Persist task-specific metadata in the backend option store, which keeps
	 * it off the autoloaded options of tracking requests.
	 *
	 * @param string               $task  Task slug.
	 * @param array<string, mixed> $state Cutoff, coverage, hold or unresolved-range metadata.
	 * @return bool Whether the requested metadata is stored.
	 */
	private function save_metadata( string $task, array $state ): bool {
		return Admin_Options::update( Admin_Option_Category::CORE, $task . '_metadata', $state );
	}

	/**
	 * Verify publication, since update_option() also returns false for unchanged values.
	 *
	 * @throws RuntimeException When tracking cannot observe column readiness.
	 */
	private function publish_writes_ready(): void {
		update_option( 'burst_page_url_id_write_ready', true, true );
		if ( ! $this->page_url_id_writes_ready() ) {
			throw new RuntimeException( esc_html__( 'Unable to publish page_url_id write readiness; migration is held.', 'burst-statistics' ) );
		}
	}

	/**
	 * Add the column only through explicit instant DDL with bounded lock waiting.
	 *
	 * @return bool Whether the column was added in this iteration.
	 * @throws RuntimeException When the server or table cannot support instant add.
	 */
	private function expand(): bool {
		global $wpdb;
		if ( $this->column_exists( 'burst_statistics', 'page_url_id' ) ) {
			return false;
		}
		update_option( 'burst_page_url_id_write_ready', false, true );
		if ( ! $this->supports_instant_add_column() ) {
			throw new RuntimeException( esc_html__( 'Instant page_url_id addition requires MySQL 8.0.32+ or MariaDB 10.4+.', 'burst-statistics' ) );
		}
		$previous = $this->read_number( 'SELECT @@SESSION.lock_wait_timeout' );
		try {
			$this->write( 'SET SESSION lock_wait_timeout=2' );
			$this->write( "ALTER TABLE {$wpdb->prefix}burst_statistics ADD COLUMN page_url_id INT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT" );
		} finally {
			$this->write( $wpdb->prepare( 'SET SESSION lock_wait_timeout=%d', $previous ) );
		}
		if ( ! $this->column_exists( 'burst_statistics', 'page_url_id' ) ) {
			throw new RuntimeException( esc_html__( 'The page_url_id column could not be verified.', 'burst-statistics' ) );
		}
		return true;
	}

	/**
	 * Read one bounded upgrade value without interpreting SQL failure as zero.
	 *
	 * @param string $sql Prepared or fixed upgrade SELECT.
	 * @return int Numeric result.
	 * @throws RuntimeException When the query fails.
	 */
	private function read_number( string $sql ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Upgrade-only prepared scalar query.
		$value = $wpdb->get_var( $sql );
		if ( '' !== $wpdb->last_error ) {
			throw new RuntimeException( esc_html( $wpdb->last_error ) );
		}
		return (int) $value;
	}

	/**
	 * Execute migration SQL without treating a failed statement as success.
	 *
	 * @param string $sql Prepared or fixed upgrade SQL.
	 * @throws RuntimeException When the database rejects a statement; its code is the server error number.
	 */
	private function write( string $sql ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Upgrade-only prepared SQL and fixed DDL.
		if ( false === $wpdb->query( $sql ) ) {
			throw new RuntimeException( esc_html( $wpdb->last_error ), absint( $this->last_error_number() ) );
		}
	}

	/**
	 * The server error number of the last statement: the callers tell a
	 * refused instant ALTER or a lost lock wait from other failures by it,
	 * since the message text depends on the server's language.
	 *
	 * @return int Error number, 0 when unknown.
	 */
	private function last_error_number(): int {
		global $wpdb;
		$connection = $wpdb->__get( 'dbh' );
		// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- wpdb keeps no error number; this only reads it from wpdb's own connection.
		return $connection instanceof \mysqli ? mysqli_errno( $connection ) : 0;
	}
}
