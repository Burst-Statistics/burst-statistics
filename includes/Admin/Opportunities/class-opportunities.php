<?php
/**
 * Dashboard Opportunities coordinator.
 *
 * Merges Sales quick wins and AI-generated improvement suggestions by priority,
 * serves the Overview Opportunities block without running generation on page load,
 * and stores dismiss/snooze state in Admin_Options.
 *
 * @package Burst\Admin\Opportunities
 */

namespace Burst\Admin\Opportunities;

use Burst\Admin\Abilities_Api\Abilities_Api;
use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Admin\Statistics\Post_Visibility;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates Overview opportunities, weekly AI generation, dismiss, and snooze state.
 */
class Opportunities {
	use Admin_Helper;
	use Helper;

	/**
	 * Priority ranking: critical -> recommended -> opportunity.
	 *
	 * @var array<string, int>
	 */
	public const PRIORITY_RANK = [
		'critical'    => 0,
		'recommended' => 1,
		'opportunity' => 2,
	];

	/**
	 * Allowed opportunity sources for dismiss/snooze mutations.
	 *
	 * @var string[]
	 */
	public const VALID_SOURCES = [ 'ai', 'sales' ];

	/**
	 * Default snooze duration in days.
	 */
	public const DEFAULT_SNOOZE_DAYS = 30;

	/**
	 * Age in seconds after which stored AI suggestions no longer show. A run
	 * that fails or finds no data keeps the previous suggestions, so without a
	 * limit advice from months ago would show as last-30-day advice. Two weeks
	 * and a day lets one weekly run fail without emptying the list.
	 */
	public const AI_SUGGESTIONS_MAX_AGE = 15 * DAY_IN_SECONDS;

	/**
	 * Setting that opts in to weekly AI suggestions. Separate from connecting an
	 * AI provider, because the weekly run sends statistics to that provider.
	 */
	public const AI_OPT_IN_OPTION = 'ai_opportunities';

	/**
	 * Admin option that counts statistics resets, so a generation run that
	 * overlaps a reset can tell and discard its suggestions.
	 */
	public const RESET_COUNT_KEY = 'ai_reset_count';

	/**
	 * Core admin option with the error of the last weekly AI run, read by the
	 * task message. Core, because the task config loads that category anyway.
	 */
	public const GENERATION_ERROR_KEY = 'ai_opportunities_error';

	/**
	 * Task shown while the last weekly AI run failed.
	 */
	public const GENERATION_FAILED_TASK = 'ai_opportunities_failed';

	/**
	 * Admin option with the issue and target of each dismissed or snoozed AI
	 * suggestion, keyed by suggestion key, so the next run can tell the AI
	 * provider not to suggest them again. The key alone is a hash.
	 */
	public const TOPICS_KEY = 'topics';

	/**
	 * Most dismissed or snoozed topics sent with one prompt.
	 */
	private const MAX_EXCLUDED_TOPICS = 50;

	/**
	 * Register hooks for dashboard actions and weekly AI generation cron.
	 */
	public function init(): void {
		add_filter( 'burst_get_action', [ $this, 'handle_get_action' ], 10, 3 );
		add_filter( 'burst_do_action', [ $this, 'handle_do_action' ], 10, 3 );
		add_action( 'burst_weekly', [ $this, 'maybe_generate_ai_suggestions' ] );
		add_action( 'burst_after_reset', [ self::class, 'clear_ai_suggestions' ], 10, 0 );
		add_action( 'burst_user_dismissed_task', [ self::class, 'clear_generation_error_on_dismiss' ] );
		add_action( 'burst_after_save_field', [ self::class, 'on_opt_in_saved' ], 10, 2 );
	}

	/**
	 * Handle GET action requests for opportunities.
	 *
	 * @param array<string, mixed> $output Previous filter output.
	 * @param string               $action Requested action name.
	 * @param array<string, mixed> $data   Request parameters.
	 * @return array<string, mixed> Response payload.
	 */
	public function handle_get_action( array $output, string $action, array $data = [] ): array {
		unset( $data );
		if ( 'opportunities' !== $action ) {
			return $output;
		}

		return self::get_data();
	}

	/**
	 * Handle POST action requests to dismiss or snooze an opportunity.
	 *
	 * @param array<string, mixed> $output Previous filter output.
	 * @param string               $action Requested action name.
	 * @param array<string, mixed> $data   Request payload.
	 * @return array<string, mixed> Action result.
	 */
	public function handle_do_action( array $output, string $action, array $data = [] ): array {
		if ( ! $this->user_can_manage() ) {
			return $output;
		}

		if ( 'dismiss_opportunity' === $action ) {
			return $this->dismiss( $data['id'] ?? '', $data['source'] ?? 'ai' );
		}

		if ( 'snooze_opportunity' === $action ) {
			$days = isset( $data['days'] ) && is_numeric( $data['days'] ) ? (int) $data['days'] : self::DEFAULT_SNOOZE_DAYS;
			return $this->snooze( $data['id'] ?? '', $data['source'] ?? 'ai', $days );
		}

		return $output;
	}

	/**
	 * Generate AI suggestions on weekly cron when the site opted in and an AI provider is connected.
	 */
	public function maybe_generate_ai_suggestions(): void {
		if ( ! self::is_ai_opted_in() || ! self::is_ai_connected() ) {
			return;
		}

		self::record_generation_result( ( new AI_Opportunities_Generator() )->generate_and_store() );
	}

	/**
	 * Store the error of a failed weekly run, or clear it after a run that worked,
	 * so the failure shows as a task instead of passing silently.
	 *
	 * Side effects: writes the core admin option category and schedules task validation when the state changes.
	 *
	 * @param array<int, array<string, mixed>>|\WP_Error $result Result of AI_Opportunities_Generator::generate_and_store().
	 */
	public static function record_generation_result( array|\WP_Error $result ): void {
		if ( is_wp_error( $result ) ) {
			Admin_Options::update(
				Admin_Option_Category::CORE,
				self::GENERATION_ERROR_KEY,
				[
					'code'    => sanitize_key( (string) $result->get_error_code() ),
					'message' => sanitize_text_field( $result->get_error_message() ),
					'time'    => time(),
				]
			);
		} elseif ( Admin_Options::has( Admin_Option_Category::CORE, self::GENERATION_ERROR_KEY ) ) {
			Admin_Options::delete( Admin_Option_Category::CORE, self::GENERATION_ERROR_KEY );
		} else {
			return;
		}

		self::schedule_task_validation();
	}

	/**
	 * Whether the failed-run task should show: the last weekly run failed and the site still opts in.
	 */
	public static function has_generation_error(): bool {
		return self::is_ai_opted_in() && Admin_Options::has( Admin_Option_Category::CORE, self::GENERATION_ERROR_KEY );
	}

	/**
	 * Forget the stored error when the user dismisses its task, so the task
	 * only comes back after the next weekly run fails again.
	 *
	 * Side effect: deletes the stored error from the core admin option category.
	 *
	 * @param string $task_id Id of the dismissed task.
	 */
	public static function clear_generation_error_on_dismiss( string $task_id ): void {
		if ( self::GENERATION_FAILED_TASK !== $task_id ) {
			return;
		}

		Admin_Options::delete( Admin_Option_Category::CORE, self::GENERATION_ERROR_KEY );
	}

	/**
	 * Have the task list re-checked when the opt-in changes, so the enable and
	 * no-provider tasks follow it, and forget the stored error on opt-out, so
	 * an old error does not return when the site opts in again.
	 *
	 * Side effects: on opt-out deletes the stored error; schedules task validation.
	 *
	 * @param string $field_id The saved field.
	 * @param mixed  $value    The saved value; mixed because every settings field passes through this hook.
	 */
	public static function on_opt_in_saved( string $field_id, mixed $value ): void {
		if ( self::AI_OPT_IN_OPTION !== $field_id ) {
			return;
		}

		if ( empty( $value ) ) {
			Admin_Options::delete( Admin_Option_Category::CORE, self::GENERATION_ERROR_KEY );
		}

		self::schedule_task_validation();
	}

	/**
	 * Ask the task list to re-check its conditions, when the tasks service is loaded.
	 */
	private static function schedule_task_validation(): void {
		$tasks = \Burst\burst_loader()->admin->tasks ?? null;
		if ( null === $tasks ) {
			return;
		}

		$tasks->schedule_task_validation();
	}

	/**
	 * Whether an AI provider is connected through a client the weekly run can prompt.
	 */
	public static function is_ai_connected(): bool {
		$availability = Abilities_Api::get_ai_client_availability();
		return ! empty( $availability['enabled'] ) && AI_Opportunities_Generator::can_prompt();
	}

	/**
	 * Whether the site opted in to weekly AI suggestions.
	 */
	public static function is_ai_opted_in(): bool {
		return ( new self() )->get_option_bool( self::AI_OPT_IN_OPTION );
	}

	/**
	 * Remove the stored AI suggestions and their generation time, for example
	 * after a statistics reset: they quote page paths and traffic from the
	 * removed data, and raise the reset count. Dismissals, snoozes and the
	 * usage log stay.
	 *
	 * Side effect: writes the opportunities admin option category.
	 *
	 * @return bool Whether the suggestions were removed.
	 */
	public static function clear_ai_suggestions(): bool {
		return Admin_Options::with_lock(
			Admin_Option_Category::OPPORTUNITIES,
			static function (): bool {
				$is_suggestions_deleted = Admin_Options::delete( Admin_Option_Category::OPPORTUNITIES, 'ai_suggestions' );
				$is_timestamp_deleted   = Admin_Options::delete( Admin_Option_Category::OPPORTUNITIES, 'generated_at' );
				// A generation run that read the statistics before this reset
				// compares the count before it stores, so it can't bring back
				// advice based on the deleted data.
				$is_count_raised = Admin_Options::update( Admin_Option_Category::OPPORTUNITIES, self::RESET_COUNT_KEY, self::get_reset_count() + 1 );
				return $is_suggestions_deleted && $is_timestamp_deleted && $is_count_raised;
			}
		);
	}

	/**
	 * How often the statistics were reset, read from the database. A generation
	 * run reads it before it collects statistics and again before it stores.
	 *
	 * @return int The number of resets so far.
	 */
	public static function get_reset_count(): int {
		return (int) Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, self::RESET_COUNT_KEY, 0, true );
	}

	/**
	 * Build the sorted list of visible opportunities (AI + Sales via filter), AI connection status and the AI opt-in.
	 * `ai_stale` tells the Overview that the last run that stored suggestions is too old to show them, so it does
	 * not report that nothing was found.
	 *
	 * @return array{opportunities: array<int, array<string, mixed>>, ai_connected: bool, ai_enabled: bool, ai_stale: bool, generated_at: int} Dashboard opportunities payload.
	 */
	public static function get_data(): array {
		$generated_at = (int) Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'generated_at', 0 );
		$ai_connected = self::is_ai_connected();
		$ai_enabled   = self::is_ai_opted_in();
		$ai_items     = $ai_connected && $ai_enabled ? self::get_visible_ai_opportunities() : [];

		/**
		 * Filter the list of dashboard opportunities shown in the Overview block.
		 *
		 * Pro's Ecommerce Quick_Wins hooks here to merge active Sales opportunities
		 * when the current user has `view_sales_burst_statistics`.
		 *
		 * @param array<int, array<string, mixed>> $items Currently visible opportunities.
		 */
		$items = (array) apply_filters( 'burst_dashboard_opportunities', $ai_items );
		$items = self::sort_by_priority( $items );

		return [
			'opportunities' => $items,
			'ai_connected'  => $ai_connected,
			'ai_enabled'    => $ai_enabled,
			'ai_stale'      => 0 < $generated_at && ! self::is_recent_generation( $generated_at ),
			'generated_at'  => $generated_at,
		];
	}

	/**
	 * Whether AI suggestions generated at a time are recent enough to show.
	 *
	 * @param int $generated_at Unix timestamp of the run that stored them.
	 * @return bool False when older than AI_SUGGESTIONS_MAX_AGE.
	 */
	private static function is_recent_generation( int $generated_at ): bool {
		return $generated_at >= time() - self::AI_SUGGESTIONS_MAX_AGE;
	}

	/**
	 * Read stored AI suggestions filtered against dismissed and active snoozed
	 * entries. Suggestions older than AI_SUGGESTIONS_MAX_AGE, or without a
	 * generation time, are left out.
	 *
	 * @return array<int, array{key: string, type: string, title: string, message: string, recommendation: string, url: ?string, source: string, target_label: string, target_url: string}> Visible AI opportunities.
	 */
	public static function get_visible_ai_opportunities(): array {
		$stored = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'ai_suggestions', [] );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return [];
		}

		if ( ! self::is_recent_generation( (int) Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'generated_at', 0 ) ) ) {
			return [];
		}

		$dismissed = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'dismissed', [] );
		$dismissed = is_array( $dismissed ) ? $dismissed : [];

		$snoozed      = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'snoozed', [] );
		$snoozed      = is_array( $snoozed ) ? $snoozed : [];
		$now          = time();
		$snooze_dirty = false;

		$visibility = Post_Visibility::create();
		$visible    = [];
		foreach ( $stored as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$key = sanitize_key( (string) ( $item['key'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}

			if ( in_array( $key, $dismissed, true ) ) {
				continue;
			}

			if ( isset( $snoozed[ $key ] ) ) {
				if ( (int) $snoozed[ $key ] > $now ) {
					continue;
				}
				unset( $snoozed[ $key ] );
				$snooze_dirty = true;
			}

			$raw_type = sanitize_key( (string) ( $item['type'] ?? 'opportunity' ) );
			$type     = isset( self::PRIORITY_RANK[ $raw_type ] ) ? $raw_type : 'opportunity';

			$visible[] = [
				'key'            => $key,
				'type'           => $type,
				'title'          => (string) ( $item['title'] ?? '' ),
				'message'        => (string) ( $item['message'] ?? '' ),
				'recommendation' => (string) ( $item['recommendation'] ?? '' ),
				'url'            => ! empty( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : null,
				'source'         => 'ai',
			] + self::get_visible_target( $item, $visibility );
		}

		if ( $snooze_dirty ) {
			self::prune_expired_snoozes( $now );
		}

		return $visible;
	}

	/**
	 * The label and link of a suggestion's target, for the card. A share link
	 * viewer gets neither when the post the target names is no longer publicly
	 * viewable, since its title was stored when the post was public.
	 *
	 * @param array<string, mixed> $item       Stored suggestion.
	 * @param Post_Visibility      $visibility Visibility rules of the current request.
	 * @return array{target_label: string, target_url: string} Target label and url, '' when hidden or absent.
	 */
	private static function get_visible_target( array $item, Post_Visibility $visibility ): array {
		$hidden  = [
			'target_label' => '',
			'target_url'   => '',
		];
		$post_id = absint( $item['target_post_id'] ?? 0 );
		if ( $post_id > 0 && $visibility->is_restricted() ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post || ! $visibility->is_visible_post( $post ) ) {
				return $hidden;
			}
		}

		$url = is_string( $item['target_url'] ?? null ) ? esc_url_raw( $item['target_url'], [ 'http', 'https' ] ) : '';
		return [
			'target_label' => is_string( $item['target_label'] ?? null ) ? sanitize_text_field( $item['target_label'] ) : '',
			'target_url'   => $url,
		];
	}

	/**
	 * The stored topics with the issue and target of one more AI suggestion,
	 * limited to suggestions that are still dismissed or snoozed. Called under
	 * the opportunities lock by dismiss() and snooze().
	 *
	 * @param string             $key       Key of the suggestion being dismissed or snoozed.
	 * @param string[]           $dismissed Dismissed keys after this change.
	 * @param array<string, int> $snoozed   Snoozed keys and their end time after this change.
	 * @return array<string, array{issue: string, target: string}> Topics keyed by suggestion key.
	 */
	private static function get_topics_with( string $key, array $dismissed, array $snoozed ): array {
		$topics = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, self::TOPICS_KEY, [] );
		$topics = is_array( $topics ) ? $topics : [];

		$stored = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'ai_suggestions', [] );
		foreach ( is_array( $stored ) ? $stored : [] as $item ) {
			if ( ! is_array( $item ) || ( $item['key'] ?? '' ) !== $key ) {
				continue;
			}

			$issue  = sanitize_key( (string) ( $item['issue'] ?? '' ) );
			$target = (string) ( $item['target'] ?? '' );
			if ( in_array( $issue, AI_Opportunities_Generator::ISSUE_TYPES, true ) && '' !== $target ) {
				unset( $topics[ $key ] );
				$topics[ $key ] = [
					'issue'  => $issue,
					'target' => $target,
				];
			}
			break;
		}

		$kept = array_flip( array_merge( $dismissed, array_keys( $snoozed ) ) );
		return array_intersect_key( $topics, $kept );
	}

	/**
	 * The dismissed and actively snoozed AI suggestions the next run should not
	 * suggest again, as issue and target. Only targets in this run's analysed
	 * data, or the whole site, are returned: the prompt never names a page the
	 * data no longer holds, such as one that became private.
	 *
	 * @param string[] $allowed_targets Targets in this run's analysed data.
	 * @param int      $now             Current Unix timestamp.
	 * @return array<int, array{issue: string, target: string}> Topics to leave out, the newest MAX_EXCLUDED_TOPICS.
	 */
	public static function get_excluded_topics( array $allowed_targets, int $now ): array {
		$topics = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, self::TOPICS_KEY, [] );
		if ( ! is_array( $topics ) || empty( $topics ) ) {
			return [];
		}

		$dismissed = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'dismissed', [] );
		$snoozed   = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'snoozed', [] );
		$active    = array_merge(
			is_array( $dismissed ) ? $dismissed : [],
			array_keys( array_filter( is_array( $snoozed ) ? $snoozed : [], static fn( $until ): bool => (int) $until > $now ) )
		);
		$targets   = array_flip( array_merge( $allowed_targets, [ AI_Opportunities_Generator::TARGET_SITE ] ) );

		$excluded = [];
		foreach ( array_intersect_key( $topics, array_flip( $active ) ) as $topic ) {
			if ( ! is_array( $topic ) || ! isset( $targets[ (string) ( $topic['target'] ?? '' ) ] ) ) {
				continue;
			}

			$excluded[] = [
				'issue'  => (string) ( $topic['issue'] ?? '' ),
				'target' => (string) $topic['target'],
			];
		}

		// Topics are stored in the order they were dismissed or snoozed; keep the newest, which a run is most likely to repeat.
		return array_slice( $excluded, -self::MAX_EXCLUDED_TOPICS );
	}

	/**
	 * Remove snoozes that ended before a time. Reads the stored list under the
	 * category lock, so a snooze another request saved meanwhile stays.
	 *
	 * Side effect: writes the opportunities admin option category. A failed
	 * write is left for the next read to retry.
	 *
	 * @param int $now Unix timestamp; snoozes ending at or before it are removed.
	 */
	private static function prune_expired_snoozes( int $now ): void {
		Admin_Options::with_lock(
			Admin_Option_Category::OPPORTUNITIES,
			static function () use ( $now ): bool {
				$snoozed = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'snoozed', [] );
				if ( ! is_array( $snoozed ) ) {
					return true;
				}

				$active = array_filter( $snoozed, static fn( $until ): bool => (int) $until > $now );
				return count( $active ) === count( $snoozed ) || Admin_Options::update( Admin_Option_Category::OPPORTUNITIES, 'snoozed', $active );
			}
		);
	}

	/**
	 * The result of a dismiss or snooze write.
	 *
	 * @param bool $is_saved Whether the write succeeded.
	 * @return array{success: bool, message?: string} Action result.
	 */
	private static function get_save_result( bool $is_saved ): array {
		return $is_saved ? [ 'success' => true ] : [
			'success' => false,
			'message' => __( 'Your choice could not be saved. Please try again.', 'burst-statistics' ),
		];
	}

	/**
	 * Sort opportunity cards by priority: critical -> recommended -> opportunity.
	 *
	 * Preserves original relative ordering within the same priority tier.
	 *
	 * @param array<int, array<string, mixed>> $items Unsorted opportunities.
	 * @return array<int, array<string, mixed>> Sorted opportunities.
	 */
	public static function sort_by_priority( array $items ): array {
		$indexed = [];
		foreach ( array_values( $items ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$type      = (string) ( $item['type'] ?? 'opportunity' );
			$rank      = self::PRIORITY_RANK[ $type ] ?? self::PRIORITY_RANK['opportunity'];
			$indexed[] = [
				'rank'  => $rank,
				'index' => $index,
				'item'  => $item,
			];
		}

		usort(
			$indexed,
			static function ( array $a, array $b ): int {
				if ( $a['rank'] !== $b['rank'] ) {
					return $a['rank'] <=> $b['rank'];
				}
				return $a['index'] <=> $b['index'];
			}
		);

		return array_column( $indexed, 'item' );
	}

	/**
	 * Dismiss an opportunity permanently.
	 *
	 * @param mixed $id     Opportunity identifier.
	 * @param mixed $source Opportunity source ('ai' or 'sales').
	 * @return array{success: bool, message?: string} Action result.
	 */
	public function dismiss( mixed $id, mixed $source ): array {
		if ( ! is_string( $source ) || ! in_array( $source, self::VALID_SOURCES, true ) ) {
			return [
				'success' => false,
				'message' => __( 'Invalid opportunity source.', 'burst-statistics' ),
			];
		}

		if ( ! is_string( $id ) ) {
			return [
				'success' => false,
				'message' => __( 'Invalid opportunity ID.', 'burst-statistics' ),
			];
		}

		if ( 'sales' === $source ) {
			$clean_id = sanitize_text_field( $id );
			if ( '' === $clean_id ) {
				return [
					'success' => false,
					'message' => __( 'Missing opportunity ID.', 'burst-statistics' ),
				];
			}

			$handled = apply_filters( 'burst_opportunity_dismiss', null, $clean_id );
			return is_array( $handled ) ? $handled : [
				'success' => false,
				'message' => __( 'Sales opportunity handler is unavailable.', 'burst-statistics' ),
			];
		}

		$clean_id = sanitize_key( $id );
		if ( '' === $clean_id ) {
			return [
				'success' => false,
				'message' => __( 'Missing opportunity ID.', 'burst-statistics' ),
			];
		}

		// Read and write under one lock: two admins dismissing different cards
		// at the same time would otherwise overwrite each other's list.
		$is_saved = Admin_Options::with_lock(
			Admin_Option_Category::OPPORTUNITIES,
			static function () use ( $clean_id ): bool {
				$dismissed = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'dismissed', [] );
				$dismissed = is_array( $dismissed ) ? $dismissed : [];
				if ( ! in_array( $clean_id, $dismissed, true ) ) {
					$dismissed[] = $clean_id;
				}

				$snoozed = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'snoozed', [] );
				$snoozed = is_array( $snoozed ) ? $snoozed : [];
				unset( $snoozed[ $clean_id ] );

				return Admin_Options::merge(
					Admin_Option_Category::OPPORTUNITIES,
					[
						'dismissed'      => $dismissed,
						'snoozed'        => $snoozed,
						self::TOPICS_KEY => self::get_topics_with( $clean_id, $dismissed, $snoozed ),
					]
				);
			}
		);

		return self::get_save_result( $is_saved );
	}

	/**
	 * Snooze an opportunity for a number of days (default 30).
	 *
	 * @param mixed $id     Opportunity identifier.
	 * @param mixed $source Opportunity source ('ai' or 'sales').
	 * @param int   $days   Number of days to snooze.
	 * @return array{success: bool, message?: string} Action result.
	 */
	public function snooze( mixed $id, mixed $source, int $days = self::DEFAULT_SNOOZE_DAYS ): array {
		if ( ! is_string( $source ) || ! in_array( $source, self::VALID_SOURCES, true ) ) {
			return [
				'success' => false,
				'message' => __( 'Invalid opportunity source.', 'burst-statistics' ),
			];
		}

		if ( ! is_string( $id ) ) {
			return [
				'success' => false,
				'message' => __( 'Invalid opportunity ID.', 'burst-statistics' ),
			];
		}

		$days = min( 3650, max( 1, $days ) );

		if ( 'sales' === $source ) {
			$clean_id = sanitize_text_field( $id );
			if ( '' === $clean_id ) {
				return [
					'success' => false,
					'message' => __( 'Missing opportunity ID.', 'burst-statistics' ),
				];
			}

			$handled = apply_filters( 'burst_opportunity_snooze', null, $clean_id, $days );
			return is_array( $handled ) ? $handled : [
				'success' => false,
				'message' => __( 'Sales opportunity handler is unavailable.', 'burst-statistics' ),
			];
		}

		$clean_id = sanitize_key( $id );
		if ( '' === $clean_id ) {
			return [
				'success' => false,
				'message' => __( 'Missing opportunity ID.', 'burst-statistics' ),
			];
		}

		// Read and write under one lock, so a concurrent dismiss, snooze or
		// expired-snooze cleanup cannot overwrite this snooze.
		$until    = time() + ( $days * DAY_IN_SECONDS );
		$is_saved = Admin_Options::with_lock(
			Admin_Option_Category::OPPORTUNITIES,
			static function () use ( $clean_id, $until ): bool {
				$snoozed              = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'snoozed', [] );
				$snoozed              = is_array( $snoozed ) ? $snoozed : [];
				$snoozed[ $clean_id ] = $until;

				$dismissed = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'dismissed', [] );
				$dismissed = is_array( $dismissed ) ? $dismissed : [];
				$dismissed = array_values( array_diff( $dismissed, [ $clean_id ] ) );

				return Admin_Options::merge(
					Admin_Option_Category::OPPORTUNITIES,
					[
						'snoozed'        => $snoozed,
						'dismissed'      => $dismissed,
						self::TOPICS_KEY => self::get_topics_with( $clean_id, $dismissed, $snoozed ),
					]
				);
			}
		);

		return self::get_save_result( $is_saved );
	}

	/**
	 * Count AI suggestions generated within a reporting period for data sharing.
	 *
	 * @param int $from Period start timestamp.
	 * @param int $to   Period end timestamp.
	 * @return int Number of generated suggestions.
	 */
	public static function count_generated_in_period( int $from, int $to ): int {
		$log = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'generation_log', [] );
		if ( is_array( $log ) && ! empty( $log ) ) {
			$total = 0;
			foreach ( $log as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$timestamp = (int) ( $entry['time'] ?? 0 );
				if ( $timestamp >= $from && $timestamp <= $to ) {
					$total += max( 0, (int) ( $entry['count'] ?? 0 ) );
				}
			}
			return $total;
		}

		$generated_at = (int) Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'generated_at', 0 );
		if ( $generated_at >= $from && $generated_at <= $to ) {
			$stored = Admin_Options::get( Admin_Option_Category::OPPORTUNITIES, 'ai_suggestions', [] );
			return is_array( $stored ) ? count( $stored ) : 0;
		}

		return 0;
	}
}
