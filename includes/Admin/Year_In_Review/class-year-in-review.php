<?php
namespace Burst\Admin\Year_In_Review;

use Burst\Admin\Admin_Options;
use Burst\Admin\Cron\Job_Runner;
use Burst\Admin\Statistics\Post_Visibility;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Traits\Admin_Helper;
use function Burst\burst_loader;

defined( 'ABSPATH' ) || exit;

/**
 * The year in review: an animated story of the site's past year, counted from
 * its own statistics.
 *
 * In January a background job counts the year that just ended. Once it is
 * counted, and only during January, a button on every Burst page, a task and
 * an item in the Burst admin menu point to it. The page itself stays reachable at #/year-in-review until the next
 * year's story replaces it.
 */
class Year_In_Review {
	use Admin_Helper;

	/**
	 * The data type the dashboard reads the story from.
	 */
	public const DATA_TYPE = 'year-in-review';

	/**
	 * Cron hook of the follow-up runs that finish counting a large site.
	 */
	public const ITERATION_HOOK = 'burst_year_in_review_iteration';

	/**
	 * Admin option key in CORE for the last year someone opened the story of.
	 */
	public const VIEWED_KEY = 'year_in_review_viewed';

	/**
	 * Transient that holds the token of the run that counts now.
	 */
	private const LOCK = 'burst_year_in_review_building';

	/**
	 * Register hooks.
	 */
	public function init(): void {
		add_filter( 'burst_year_in_review_sections', [ new Year_In_Review_Sections(), 'register' ] );
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
		add_action( self::ITERATION_HOOK, [ $this, 'build' ] );
		add_action( 'admin_init', [ $this, 'maybe_schedule_build' ] );
		add_action( 'admin_init', [ $this, 'sync_task' ] );
		add_action( 'admin_menu', [ $this, 'add_menu_item' ], 20 );
		add_filter( 'burst_get_data', [ $this, 'get_data' ], 10, 2 );
		add_filter( 'burst_tasks', [ $this, 'add_task' ] );
		add_filter( 'burst_localize_script', [ $this, 'localize' ] );
	}

	/**
	 * Register the daily job that counts the year.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int, chain_hooks?: string[]}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int, chain_hooks?: string[]}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['year_in_review'] = [
			'callback'    => [ $this, 'build' ],
			'weight'      => 'heavy',
			'order'       => 240,
			'chain_hooks' => [ self::ITERATION_HOOK ],
		];
		return $jobs;
	}

	/**
	 * Count the story year when it still has sections to count, and schedule
	 * the next run when this one did not finish.
	 *
	 * A new story is only started in January. Outside January this only adds
	 * the sections a site gained by upgrading to its existing story.
	 *
	 * Side effects: runs statistics queries, writes the story admin options and
	 * schedules cron events.
	 */
	public function build(): void {
		if ( ! $this->needs_build() ) {
			return;
		}
		// One run at a time: the daily job and an iteration can fire together.
		// The lock outlives the longest background query; the draft's retry
		// wait guards a run that outlives even that.
		if ( false !== get_transient( self::LOCK ) ) {
			return;
		}
		$token = wp_generate_password( 12, false );
		set_transient( self::LOCK, $token, HOUR_IN_SECONDS );

		try {
			$outcome = $this->builder()->run( new Year_In_Review_Period( self::story_year() ) );
		} finally {
			// Only release the lock this run holds.
			if ( get_transient( self::LOCK ) === $token ) {
				delete_transient( self::LOCK );
			}
		}

		if ( Year_In_Review_Builder::CONTINUE === $outcome ) {
			$this->schedule_iteration();
			return;
		}
		if ( Year_In_Review_Builder::COMPLETE === $outcome ) {
			// The task appears as soon as the story is ready, not at the next daily run.
			burst_loader()->admin->tasks->schedule_task_validation();
		}
	}

	/**
	 * Start counting soon after an admin opens wp-admin in January, so the story
	 * does not wait for the next daily run after an update.
	 */
	public function maybe_schedule_build(): void {
		if ( false !== wp_next_scheduled( self::ITERATION_HOOK ) || false !== get_transient( self::LOCK ) ) {
			return;
		}
		// Full year scans wait for other heavy chains, as the daily job does.
		if ( Job_Runner::is_heavy_chain_active( [ self::ITERATION_HOOK ] ) || ! $this->needs_build() ) {
			return;
		}
		$this->schedule_iteration();
	}

	/**
	 * Show the task as soon as the story is ready, and remove it as soon as
	 * the entry closes on 1 February, rather than at the next daily task
	 * check. A task the user dismissed stays dismissed.
	 *
	 * Side effects: may write the active task list.
	 */
	public function sync_task(): void {
		$task_id = self::task_id();
		$tasks   = burst_loader()->admin->tasks;
		$is_open = self::is_entry_open();
		// Read the dismissed list directly: is_dismissed_permanently() builds the
		// whole task list, which would run on every admin request in January.
		$is_dismissed = in_array( $task_id, (array) Admin_Options::get( Admin_Option_Category::TASKS, 'permanently_dismissed', [] ), true );
		if ( $is_open && ! $is_dismissed && ! $tasks->has_task( $task_id ) ) {
			$tasks->add_task( $task_id );
		} elseif ( ! $is_open && $tasks->has_task( $task_id ) ) {
			$tasks->dismiss_task( $task_id, false );
		}
	}

	/**
	 * Add "Your 2026 ✨" to the Burst admin menu while the entry is open.
	 *
	 * Side effects: registers an admin submenu item.
	 */
	public function add_menu_item(): void {
		if ( ! self::is_entry_open() || ! $this->user_can_view() ) {
			return;
		}
		add_submenu_page(
			'burst',
			// translators: %d is the year, e.g. 2026.
			sprintf( __( 'Your %d in review', 'burst-statistics' ), self::story_year() ),
			// translators: %d is the year, e.g. 2026. The sparkles mark the item as new.
			sprintf( __( 'Your %d ✨', 'burst-statistics' ), self::story_year() ),
			'view_burst_statistics',
			'burst#/year-in-review',
			'__return_null'
		);
	}

	/**
	 * Serve the story to the dashboard.
	 *
	 * A share link viewer gets it only with a link that shares the year in
	 * review or the link of a year in review report: the share routing maps
	 * this data type to that tab, and user_can_view() runs that check here too,
	 * so the AJAX fallback is covered as well. The viewer never sees sales
	 * (Pro's restrict_sales) or a page that is not public.
	 *
	 * @param array<string, mixed> $data Data from earlier handlers.
	 * @param string               $type The requested data type.
	 * @return array<string, mixed>
	 */
	public function get_data( array $data, string $type ): array {
		if ( self::DATA_TYPE !== $type ) {
			return $data;
		}
		// A share link viewer passes only with a link that shares the year in
		// review: user_can_view() runs the share routing check for this request.
		if ( ! $this->user_can_view() ) {
			return [];
		}

		$year   = self::story_year();
		$status = Year_In_Review_Builder::get_status();
		if ( $year !== $status['year'] ) {
			return [
				'status' => $this->needs_build() || $this->builder()->is_waiting( $year ) ? 'counting' : 'unavailable',
				'year'   => $year,
			];
		}
		if ( ! $status['eligible'] ) {
			return [
				'status' => 'not_enough_data',
				'year'   => $year,
			];
		}

		if ( ! self::is_shareable_link_viewer() ) {
			$this->record_view( $year );
		}
		$story = Year_In_Review_Builder::get_story();
		// A section a site no longer has (after a downgrade) is not served.
		$sections = array_intersect_key( (array) ( $story['sections'] ?? [] ), $this->get_sections() );

		/**
		 * Filter the story before it is served, for example to remove sales for
		 * a user who may not see them.
		 *
		 * @param array<string, mixed> $sections The counted sections.
		 */
		$sections = (array) apply_filters( 'burst_year_in_review_served_sections', $sections );
		$sections = $this->without_hidden_pages( $sections );

		return [
			'status'   => 'ready',
			'year'     => $year,
			'site'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'sections' => array_filter( $sections, static fn( $section ): bool => null !== $section ),
		];
	}

	/**
	 * Leave out the pages a share link may not show: a private post or draft
	 * among the top pages, the most read page or the page of the busiest day.
	 * Other users see every page (see Post_Visibility).
	 *
	 * @param array<string, mixed> $sections The sections to serve.
	 * @return array<string, mixed>
	 */
	private function without_hidden_pages( array $sections ): array {
		$visibility = Post_Visibility::create();
		if ( ! $visibility->is_restricted() ) {
			return $sections;
		}

		$top   = is_array( $sections['pages']['top'] ?? null ) ? $sections['pages']['top'] : [];
		$pages = array_merge( $top, [ $sections['pages']['most_read'] ?? null, $sections['peak']['page'] ?? null ] );
		$urls  = array_map( static fn( $page ): array => [ 'page_url' => (string) ( is_array( $page ) ? ( $page['url'] ?? '' ) : '' ) ], $pages );
		// One lookup for all pages; an empty url is never shown either.
		$visible    = array_flip( array_filter( array_column( $visibility->filter_rows( $urls ), 'page_url' ), static fn( $url ): bool => '' !== $url ) );
		$is_visible = static fn( $page ): bool => is_array( $page ) && isset( $visible[ (string) ( $page['url'] ?? '' ) ] );

		if ( isset( $sections['pages'] ) && is_array( $sections['pages'] ) ) {
			$sections['pages']['top']       = array_values( array_filter( $top, $is_visible ) );
			$sections['pages']['most_read'] = $is_visible( $sections['pages']['most_read'] ?? null ) ? $sections['pages']['most_read'] : null;
		}
		if ( isset( $sections['peak'] ) && is_array( $sections['peak'] ) && ! $is_visible( $sections['peak']['page'] ?? null ) ) {
			$sections['peak']['page']       = null;
			$sections['peak']['page_share'] = 0;
		}
		return $sections;
	}

	/**
	 * Add the task that announces a ready story. A dismissed task stays
	 * dismissed, so its id carries the year: dismissing this year's story does
	 * not hide next year's.
	 *
	 * @param array<int, array<string, mixed>> $tasks Registered tasks.
	 * @return array<int, array<string, mixed>>
	 */
	public function add_task( array $tasks ): array {
		$year    = self::story_year();
		$tasks[] = [
			'id'                  => self::task_id(),
			'mainwp'              => false,
			'condition'           => [
				'type'     => 'serverside',
				'function' => static fn(): bool => self::is_entry_open(),
			],
			'msg'                 => sprintf(
				// translators: %d is the year, e.g. 2026.
				__( 'Your %d in review is ready. See your site’s year in one short story.', 'burst-statistics' ),
				$year
			),
			'icon'                => 'new',
			'url'                 => '#/year-in-review',
			'dismissible'         => true,
			'dismiss_permanently' => true,
			'plusone'             => true,
		];
		return $tasks;
	}

	/**
	 * Tell the dashboard whether to show the button.
	 *
	 * @param array<string, mixed> $settings Localized settings.
	 * @return array<string, mixed>
	 */
	public function localize( array $settings ): array {
		$settings['year_in_review'] = [
			'year'       => self::story_year(),
			// A MainWP dashboard shows this site inside another site, where the story's link does not work.
			'show_entry' => self::is_entry_open() && $this->user_can_view() && ! self::is_shareable_link_viewer() && ! $this->is_mainwp_request(),
		];
		return $settings;
	}

	/**
	 * Whether the button and the task show: in January, once the story of the
	 * year that just ended is counted and had enough data.
	 */
	public static function is_entry_open(): bool {
		if ( ! Year_In_Review_Rules::is_promotion_month( (int) wp_date( 'n' ), self::promotion_month() ) ) {
			return false;
		}
		return self::is_story_ready();
	}

	/**
	 * Whether the story of the current story year is counted and has enough
	 * data to show, in any month.
	 */
	public static function is_story_ready(): bool {
		$status = Year_In_Review_Builder::get_status();
		return self::story_year() === $status['year'] && $status['eligible'];
	}

	/**
	 * The id of the task for the current story year.
	 */
	public static function task_id(): string {
		return 'year_in_review_' . self::story_year();
	}

	/**
	 * The year the current story is about: the year that last ended.
	 */
	public static function story_year(): int {
		return Year_In_Review_Rules::story_year( (int) wp_date( 'Y' ), self::promotion_month() );
	}

	/**
	 * The month the story is counted and announced: January, unless a site
	 * moves it to test the story before then, with the constant
	 * BURST_YEAR_IN_REVIEW_MONTH in wp-config.php or the filter
	 * burst_year_in_review_month. A month after January shows the year that is
	 * still running.
	 */
	public static function promotion_month(): int {
		$month = defined( 'BURST_YEAR_IN_REVIEW_MONTH' ) ? constant( 'BURST_YEAR_IN_REVIEW_MONTH' ) : Year_In_Review_Rules::PROMOTION_MONTH;

		/**
		 * Filter the month in which the year in review is counted and announced.
		 *
		 * @param int $month 1 to 12. Any month after January shows the current year.
		 */
		return Year_In_Review_Rules::sanitize_month( apply_filters( 'burst_year_in_review_month', Year_In_Review_Rules::sanitize_month( $month ) ) );
	}

	/**
	 * The year of the last story someone opened, 0 when none was opened.
	 */
	public static function get_viewed_year(): int {
		return (int) Admin_Options::get( Admin_Option_Category::CORE, self::VIEWED_KEY, 0 );
	}

	/**
	 * Whether the story year still has sections to count now.
	 */
	private function needs_build(): bool {
		$year    = self::story_year();
		$builder = $this->builder();
		if ( [] === $builder->missing_sections( $year ) || $builder->is_waiting( $year ) ) {
			return false;
		}
		// A new story starts in January; later only an existing story is completed.
		return Year_In_Review_Rules::is_promotion_month( (int) wp_date( 'n' ), self::promotion_month() )
			|| Year_In_Review_Builder::get_status()['year'] === $year;
	}

	/**
	 * Remember that the story of a year was opened, for the usage data.
	 *
	 * @param int $year The year.
	 */
	private function record_view( int $year ): void {
		if ( self::get_viewed_year() !== $year ) {
			Admin_Options::update( Admin_Option_Category::CORE, self::VIEWED_KEY, $year );
		}
	}

	/**
	 * Schedule the next counting run.
	 */
	private function schedule_iteration(): void {
		if ( false === wp_next_scheduled( self::ITERATION_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::ITERATION_HOOK );
		}
	}

	/**
	 * A builder for the sections registered now.
	 */
	private function builder(): Year_In_Review_Builder {
		return new Year_In_Review_Builder( $this->get_sections() );
	}

	/**
	 * The sections this site counts. Free registers the traffic sections; Pro
	 * adds the rest through the same filter.
	 *
	 * @return array<string, array{callback: callable, order: int}>
	 */
	private function get_sections(): array {
		$sections = apply_filters( 'burst_year_in_review_sections', [] );
		return is_array( $sections ) ? array_filter( $sections, static fn( $section ): bool => is_array( $section ) && isset( $section['callback'], $section['order'] ) && is_callable( $section['callback'] ) ) : [];
	}
}
