<?php
namespace Burst\Admin\Year_In_Review;

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;

defined( 'ABSPATH' ) || exit;

/**
 * Counts a year in review section by section, across as many cron runs as a
 * large site needs, and stores the finished story.
 *
 * Each run counts sections until its time budget is spent. Finished sections
 * are kept in a draft, so a run that stops halfway loses nothing. A section
 * that fails, or whose run is killed, is retried after RETRY_DELAY, and left
 * out of the story after MAX_ATTEMPTS, so one bad query cannot hold the whole
 * story back. Traffic is the exception: without it there is no story, so it
 * is retried until it succeeds.
 */
class Year_In_Review_Builder {
	/**
	 * Seconds a run may start new sections for. A section that starts just
	 * before the budget runs out still finishes.
	 */
	public const TIME_BUDGET = 20;

	/**
	 * Failed runs of one section before it is left out.
	 */
	public const MAX_ATTEMPTS = 3;

	/**
	 * Seconds to wait before a section that failed is tried again.
	 */
	public const RETRY_DELAY = 6 * HOUR_IN_SECONDS;

	/**
	 * Outcomes of run().
	 */
	public const COMPLETE    = 'complete';
	public const CONTINUE    = 'continue';
	public const RETRY_LATER = 'retry_later';

	/**
	 * Admin option keys, in the YEAR_IN_REVIEW category.
	 */
	public const STORY_KEY = 'story';
	public const DRAFT_KEY = 'draft';

	/**
	 * Admin option key in CORE for the small status the dashboard reads on
	 * every page, kept apart from the large story.
	 */
	public const STATUS_KEY = 'year_in_review_status';

	/**
	 * The sections to count, in order.
	 *
	 * @var array<string, array{callback: callable, order: int}>
	 */
	private array $sections;

	/**
	 * Build a builder for the given sections.
	 *
	 * @param array<string, array{callback: callable, order: int}> $sections Sections by key.
	 */
	public function __construct( array $sections ) {
		uasort( $sections, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );
		$this->sections = $sections;
	}

	/**
	 * Count sections of the year until the budget is spent, and store the
	 * story when every section is counted.
	 *
	 * Side effects: writes the draft, the story and the status admin options.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @return string COMPLETE, CONTINUE when the budget ran out, or RETRY_LATER when a query failed.
	 */
	public function run( Year_In_Review_Period $period ): string {
		$draft   = $this->load_draft( $period->year );
		$started = microtime( true );

		foreach ( $this->sections as $key => $section ) {
			if ( array_key_exists( $key, $draft['sections'] ) ) {
				continue;
			}
			if ( microtime( true ) - $started > self::TIME_BUDGET ) {
				$this->save_draft( $draft );
				return self::CONTINUE;
			}

			$attempts = (int) ( $draft['attempts'][ $key ] ?? 0 );
			if ( 'traffic' !== $key && $attempts >= self::MAX_ATTEMPTS ) {
				$draft['sections'][ $key ] = null;
				continue;
			}

			// The attempt and the wait are stored before the query runs, so a
			// run that is killed halfway counts as a failure and is not started
			// again by the next admin page view.
			$draft['attempts'][ $key ] = $attempts + 1;
			$draft['retry_after']      = time() + self::RETRY_DELAY;
			$this->save_draft( $draft );

			try {
				$draft['sections'][ $key ] = call_user_func( $section['callback'], $period, $draft['sections'] );
			} catch ( Year_In_Review_Query_Failed $e ) {
				if ( 'traffic' === $key || $draft['attempts'][ $key ] < self::MAX_ATTEMPTS ) {
					return self::RETRY_LATER;
				}
				$draft['sections'][ $key ] = null;
			}
			unset( $draft['attempts'][ $key ] );
			$draft['retry_after'] = 0;

			// Without enough data there is no story, so nothing else is counted.
			if ( 'traffic' === $key && ! Year_In_Review_Rules::is_eligible( (string) $draft['sections']['traffic']['first_day'], $period->year, (int) $draft['sections']['traffic']['visitors'] ) ) {
				$this->finish( $period, [], false );
				return self::COMPLETE;
			}
		}

		$this->finish( $period, $draft['sections'], true );
		return self::COMPLETE;
	}

	/**
	 * The keys of registered sections the stored story of a year lacks.
	 *
	 * A site that upgrades after its story was counted gets the extra sections
	 * counted on top of it.
	 *
	 * @param int $year The year.
	 * @return string[]
	 */
	public function missing_sections( int $year ): array {
		$status = self::get_status();
		if ( $year !== $status['year'] ) {
			return array_keys( $this->sections );
		}
		if ( ! $status['eligible'] ) {
			return [];
		}
		return array_values( array_diff( array_keys( $this->sections ), $status['sections'] ) );
	}

	/**
	 * Whether a failed or interrupted section of the year waits before it is
	 * tried again.
	 *
	 * @param int $year The year.
	 */
	public function is_waiting( int $year ): bool {
		return $this->load_draft( $year )['retry_after'] > time();
	}

	/**
	 * The status of the latest story.
	 *
	 * The year is 0 until a story was counted; eligible says whether that
	 * year had enough data for one, and sections lists what the story holds.
	 * Kept in CORE, so the checks on every admin page never load the story.
	 *
	 * @return array{year: int, eligible: bool, sections: string[]}
	 */
	public static function get_status(): array {
		$status = Admin_Options::get( Admin_Option_Category::CORE, self::STATUS_KEY, [] );
		$status = is_array( $status ) ? $status : [];
		return [
			'year'     => (int) ( $status['year'] ?? 0 ),
			'eligible' => (bool) ( $status['eligible'] ?? false ),
			'sections' => array_values( array_map( 'strval', (array) ( $status['sections'] ?? [] ) ) ),
		];
	}

	/**
	 * The stored story.
	 *
	 * @return array{year?: int, computed_at?: int, sections?: array<string, mixed>}
	 */
	public static function get_story(): array {
		$story = Admin_Options::get( Admin_Option_Category::YEAR_IN_REVIEW, self::STORY_KEY, [] );
		return is_array( $story ) ? $story : [];
	}

	/**
	 * The draft of a year: the stored story's sections to build on, or the
	 * draft a previous run left.
	 *
	 * @param int $year The year.
	 * @return array{year: int, sections: array<string, mixed>, attempts: array<string, int>, retry_after: int}
	 */
	private function load_draft( int $year ): array {
		$draft = Admin_Options::get( Admin_Option_Category::YEAR_IN_REVIEW, self::DRAFT_KEY, [] );
		if ( is_array( $draft ) && (int) ( $draft['year'] ?? 0 ) === $year ) {
			return [
				'year'        => $year,
				'sections'    => (array) ( $draft['sections'] ?? [] ),
				'attempts'    => (array) ( $draft['attempts'] ?? [] ),
				'retry_after' => (int) ( $draft['retry_after'] ?? 0 ),
			];
		}

		$story = self::get_story();
		return [
			'year'        => $year,
			'sections'    => (int) ( $story['year'] ?? 0 ) === $year ? (array) ( $story['sections'] ?? [] ) : [],
			'attempts'    => [],
			'retry_after' => 0,
		];
	}

	/**
	 * Store the draft for the next run.
	 *
	 * @param array{year: int, sections: array<string, mixed>, attempts: array<string, int>, retry_after: int} $draft The draft.
	 */
	private function save_draft( array $draft ): void {
		Admin_Options::update( Admin_Option_Category::YEAR_IN_REVIEW, self::DRAFT_KEY, $draft );
	}

	/**
	 * Store the finished story and its status, and drop the draft.
	 *
	 * @param Year_In_Review_Period $period   The year.
	 * @param array<string, mixed>  $sections The counted sections.
	 * @param bool                  $eligible Whether the year had enough data.
	 */
	private function finish( Year_In_Review_Period $period, array $sections, bool $eligible ): void {
		Admin_Options::update(
			Admin_Option_Category::YEAR_IN_REVIEW,
			self::STORY_KEY,
			[
				'year'        => $period->year,
				'computed_at' => time(),
				'sections'    => $sections,
			]
		);
		Admin_Options::delete( Admin_Option_Category::YEAR_IN_REVIEW, self::DRAFT_KEY );
		Admin_Options::update(
			Admin_Option_Category::CORE,
			self::STATUS_KEY,
			[
				'year'     => $period->year,
				'eligible' => $eligible,
				'sections' => array_keys( $sections ),
			]
		);
	}
}
