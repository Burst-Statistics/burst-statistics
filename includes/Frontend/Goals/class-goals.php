<?php
namespace Burst\Frontend\Goals;

use Burst\Traits\Admin_Helper;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;
use Burst\Traits\Sanitize;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

class Goals {
	use Helper;
	use Admin_Helper;
	use Database_Helper;
	use Sanitize;

	private array $orderby_columns = [];

	/**
	 * Constructor
	 */
	public function init(): void {
		add_action( 'save_post', [ $this, 'update_goal_urls_on_post_save' ], 10, 3 );
		add_action( 'transition_post_status', [ $this, 'refresh_tracker_goals_on_visibility_change' ], 10, 3 );
		add_action( 'before_delete_post', [ $this, 'deactivate_goals_of_deleted_non_public_post' ], 10, 1 );
	}

	/**
	 * Get the list of block types considered clickable for goal tracking.
	 * Allows site developers/extensions to customize via the `burst_clickable_blocks` filter.
	 *
	 * @return array<int, string>
	 */
	public static function get_clickable_blocks(): array {
		$clickable_blocks = [
			'core/button',
			'core/image',
			'core/navigation-link',
		];

		/**
		 * Filter the list of Gutenberg block names that support click goal tracking.
		 *
		 * @param array<int, string> $clickable_blocks Array of block type names.
		 */
		return (array) apply_filters( 'burst_clickable_blocks', $clickable_blocks );
	}

	/**
	 * Sanitize the orderby parameter.
	 */
	public function sanitize_orderby( string $orderby ): string {
		global $wpdb;

		// Get all columns from {$wpdb->prefix}burst_goals table.
		if ( empty( $this->orderby_columns ) ) {
			$cols                  = $wpdb->get_results( "SHOW COLUMNS FROM {$wpdb->prefix}burst_goals", ARRAY_A );
			$this->orderby_columns = array_column( $cols, 'Field' );
		}

		// If $orderby is not in $col_names, set it to 'ID'.
		if ( ! in_array( $orderby, $this->orderby_columns, true ) ) {
			$orderby = 'ID';
		}

		return $orderby;
	}

	/**
	 *  Get predefined goals from the integrations list.
	 *
	 *  @param bool $skip_active_check Whether to skip checking if the plugin is active.
	 *  @return array<int, array{
	 *      id: string,
	 *      type: string,
	 *      description: string,
	 *      status: string,
	 *      server_side: bool,
	 *      url: string,
	 *      hook: string
	 *  }>
	 */
	public function get_predefined_goals( bool $skip_active_check = false ): array {
		if ( isset( \Burst\burst_loader()->integrations ) ) {
			\Burst\burst_loader()->integrations->load_translations();
		}
		$predefined_goals = [];
		foreach ( \Burst\burst_loader()->integrations->integrations as $plugin => $details ) {
			if ( ! isset( $details['goals'] ) ) {
				continue;
			}

			if ( ! $skip_active_check && ! \Burst\burst_loader()->integrations->plugin_is_active( $plugin ) ) {
				continue;
			}

			foreach ( $details['goals'] as $goal ) {
				$goal_id = $goal['id'] ?? '';
				if ( ! empty( $goal_id ) ) {
					$predefined_goals[ $goal_id ] = $goal;
				} else {
					$predefined_goals[] = $goal;
				}
			}
		}
		return array_values( $predefined_goals );
	}

	/**
	 * Get list of goals
	 *
	 * @param array $args Optional arguments for filtering and pagination.
	 * @return Goal[] Array of Goal objects.
	 */
	public function get_goals( array $args = [] ): array {
		global $wpdb;
		try {
			$default_args = [
				'status'     => 'all',
				'limit'      => 9999,
				'offset'     => 0,
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'date_start' => -1,
				'date_end'   => time(),
			];

			// merge args.
			$args = wp_parse_args( $args, $default_args );

			// sanitize args.
			$args['order']      = $args['order'] === 'DESC' ? 'DESC' : 'ASC';
			$args['orderby']    = $this->sanitize_orderby( $args['orderby'] );
			$args['status']     = $this->sanitize_status( $args['status'] );
			$args['limit']      = (int) $args['limit'];
			$args['offset']     = (int) $args['offset'];
			$args['date_start'] = (int) $args['date_start'];
			$args['date_end']   = (int) $args['date_end'];

			$where = [];

			if ( -1 !== $args['date_start'] ) {
				$where[] = $wpdb->prepare(
					'date_created >= %d',
					$args['date_start']
				);
			}

			if ( $args['date_end'] > 0 ) {
				$where[] = $wpdb->prepare(
					'date_created <= %d',
					$args['date_end']
				);
			}

			if ( 'all' !== $args['status'] ) {
				$where[] = $wpdb->prepare(
					'status = %s',
					$args['status']
				);
			}

			$where_sql = '';
			if ( ! empty( $where ) ) {
				$where_sql = 'WHERE ' . implode( ' AND ', $where );
			}

			$results = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where_sql is constructed safely above.
					"SELECT * FROM {$wpdb->prefix}burst_goals $where_sql ORDER BY %s %s LIMIT %d, %d",
					esc_sql( $args['orderby'] ),
					esc_sql( $args['order'] ),
					$args['offset'],
					$args['limit']
				),
				ARRAY_A
			);

		} catch ( \Exception $e ) {
			self::error_log( $e->getMessage() );
			return [];
		}

		$goals = array_reduce(
			$results,
			static function ( $accumulator, $current_value ) {
				$id = $current_value['ID'];
				unset( $current_value['ID'] );
				$accumulator[ $id ] = $current_value;
				return $accumulator;
			},
			[]
		);

		// loop through goals and add the fields and get then object for each goal.
		$objects = [];
		foreach ( $goals as $goal_id => $goal_item ) {
			$goal      = new Goal( $goal_id );
			$objects[] = $goal;
		}

		return $objects;
	}

	/**
	 * Update goal URLs in the database when a published post is saved and its slug/URL changes,
	 * and retire block goals that are no longer in the post content.
	 *
	 * Runs on every save of every post type, WooCommerce orders included, so it reads the goals
	 * of the post first and stops when there are none. burst_after_updated_goals, which clears
	 * the goals cache and in wp-admin rebuilds the tracker script, only fires when a goal changed.
	 *
	 * @param int           $post_id The ID of the post.
	 * @param \WP_Post|null $post    The post object. Core passes get_post()'s result, which can be
	 *                               null, for example when another plugin updates a WooCommerce order.
	 * @param bool          $update  Whether this is an update of an existing post.
	 */
	public function update_goal_urls_on_post_save( int $post_id, ?\WP_Post $post, bool $update ): void {
		unset( $update );

		if ( null === $post ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( $post->post_status !== 'publish' && $post->post_status !== 'draft' && $post->post_status !== 'pending' && $post->post_status !== 'private' && $post->post_status !== 'future' ) {
			return;
		}

		$goals = $this->get_goals_of_page( $post_id );
		if ( empty( $goals ) ) {
			return;
		}

		$has_url_changed  = $this->update_goal_urls_of_post( $post, $goals );
		$has_retired_goal = $this->retire_removed_block_goals_of_post( $post, $goals );

		if ( $has_url_changed || $has_retired_goal ) {
			do_action( 'burst_after_updated_goals' );
		}
	}

	/**
	 * Read the goals bound to a page. Empty when the goals table does not exist yet.
	 *
	 * @param int $post_id The post ID.
	 * @return array<int, array{ID: string, url: string, block_goal: string, selector: string}> The goal rows.
	 */
	private function get_goals_of_page( int $post_id ): array {
		global $wpdb;
		$table_name   = $wpdb->prefix . 'burst_goals';
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name;
		if ( ! $table_exists ) {
			return [];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$goals = $wpdb->get_results( $wpdb->prepare( "SELECT ID, url, block_goal, selector FROM {$table_name} WHERE page_id = %d", $post_id ), ARRAY_A );

		return is_array( $goals ) ? $goals : [];
	}

	/**
	 * Store the current path of a published post on its goals, when it differs from the stored url.
	 *
	 * @param \WP_Post                                                                         $post  The saved post.
	 * @param array<int, array{ID: string, url: string, block_goal: string, selector: string}> $goals The goals of the post.
	 * @return bool Whether a goal url changed.
	 */
	private function update_goal_urls_of_post( \WP_Post $post, array $goals ): bool {
		$new_url = $this->get_published_post_path( $post );
		if ( '' === $new_url ) {
			return false;
		}

		$has_stale_url = false;
		foreach ( $goals as $goal ) {
			if ( $goal['url'] !== $new_url ) {
				$has_stale_url = true;
				break;
			}
		}
		if ( ! $has_stale_url ) {
			return false;
		}

		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'burst_goals',
			[ 'url' => $new_url ],
			[ 'page_id' => $post->ID ],
			[ '%s' ],
			[ '%d' ]
		);

		return true;
	}

	/**
	 * Retire the block goals whose block is no longer in the post content (Gutenberg posts only).
	 *
	 * @param \WP_Post                                                                         $post  The saved post.
	 * @param array<int, array{ID: string, url: string, block_goal: string, selector: string}> $goals The goals of the post.
	 * @return bool Whether a goal was deleted or deactivated.
	 */
	private function retire_removed_block_goals_of_post( \WP_Post $post, array $goals ): bool {
		// Elementor goals are synced from Elementor's own save, see the Elementor integration.
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return false;
		}

		$has_retired_goal = false;
		foreach ( $goals as $goal ) {
			if ( 1 !== (int) $goal['block_goal'] ) {
				continue;
			}
			if ( ! preg_match( '/data-burst-goal="([^"]+)"/', $goal['selector'], $matches ) ) {
				continue;
			}

			// If the goal's unique ID is no longer present in the post content, clean it up.
			if ( strpos( $post->post_content, $matches[1] ) === false && self::retire_goal_if_orphaned( (int) $goal['ID'] ) ) {
				$has_retired_goal = true;
			}
		}

		return $has_retired_goal;
	}

	/**
	 * Rebuild the combined tracking script when a post with goals becomes
	 * viewable for visitors or stops being so.
	 *
	 * The script holds the goals of viewable posts only, see
	 * Tracking::get_frontend_goals(). The rebuild runs from cron: the user who
	 * changes the post, an editor for example, may not manage Burst.
	 *
	 * @param string        $new_status The status the post gets.
	 * @param string        $old_status The status the post had.
	 * @param \WP_Post|null $post       The post. Core passes get_post()'s result, which can be null.
	 */
	public function refresh_tracker_goals_on_visibility_change( string $new_status, string $old_status, ?\WP_Post $post ): void {
		if ( null === $post ) {
			return;
		}

		// A trashed post counts by the status it had before, so the trash itself changes nothing.
		if ( 'trash' === $new_status ) {
			return;
		}

		// What a restored post counted as in the trash is gone by now: core removes
		// the stored status before this hook runs. So a restore always rebuilds.
		if ( 'trash' !== $old_status && is_post_status_viewable( $new_status ) === is_post_status_viewable( $old_status ) ) {
			return;
		}

		if ( empty( $this->get_tracker_goals_of_post( $post->ID ) ) ) {
			return;
		}

		$this->schedule_js_file_refresh();
	}

	/**
	 * Keep the goals of a post visitors could not view out of the tracker data
	 * when that post is deleted for good.
	 *
	 * Once the post is gone nothing tells that the path stored on its goals
	 * was not public, and the goals would be sent to visitors again. A goal
	 * whose path another viewable post serves by now moves to that post. Any
	 * other goal is deactivated: it could not match anything anymore, and its
	 * statistics and settings stay. That includes a post trashed without the
	 * status core stores, where nothing tells what it was before.
	 *
	 * @param int $post_id The ID of the post that is about to be deleted.
	 */
	public function deactivate_goals_of_deleted_non_public_post( int $post_id ): void {
		if ( ! $this->is_non_public_post( $post_id ) ) {
			return;
		}

		$goals = $this->get_tracker_goals_of_post( $post_id );
		if ( empty( $goals ) ) {
			return;
		}

		global $wpdb;
		foreach ( $goals as $goal ) {
			$new_post_id = $this->get_viewable_post_id_by_path( (string) $goal['url'], $post_id );
			$changes     = $new_post_id > 0 ? [ 'page_id' => $new_post_id ] : [ 'status' => 'inactive' ];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $wpdb->prefix . 'burst_goals', $changes, [ 'ID' => (int) $goal['ID'] ] );
			wp_cache_delete( 'burst_goal_' . (int) $goal['ID'], 'burst' );
		}

		// Clears the goal caches, and rebuilds the script right away for a user who manages Burst.
		do_action( 'burst_after_updated_goals' );
		$this->schedule_js_file_refresh();
	}

	/**
	 * Find the publicly viewable post that serves a path.
	 *
	 * @param string $path    Path as stored on a goal.
	 * @param int    $exclude Post ID that does not count, the post being deleted.
	 * @return int The post ID, 0 when no other viewable post serves the path.
	 */
	private function get_viewable_post_id_by_path( string $path, int $exclude ): int {
		// '/' is what a goal on a draft holds, not a page: it would resolve to a static front page.
		if ( in_array( $path, [ '', '*', '/' ], true ) ) {
			return 0;
		}

		// A stored path starts with the subdirectory of the site, which home_url() adds again.
		$home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home_path && str_starts_with( $path, $home_path . '/' ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}

		$post_id = url_to_postid( home_url( $path ) );
		if ( $post_id <= 0 || $post_id === $exclude || $this->is_non_public_post( $post_id ) ) {
			return 0;
		}

		return $post_id;
	}

	/**
	 * Get the goals bound to a post that the tracker script handles.
	 *
	 * Server side goals are left out: they are never sent to visitors.
	 *
	 * @param int $post_id The post ID.
	 * @return array<int, array{ID: string, url: string}> Goal rows.
	 */
	private function get_tracker_goals_of_post( int $post_id ): array {
		if ( ! $this->table_exists( 'burst_goals' ) ) {
			return [];
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$goals = $wpdb->get_results( $wpdb->prepare( "SELECT ID, url FROM {$wpdb->prefix}burst_goals WHERE page_id = %d AND type IN ('clicks', 'views')", $post_id ), ARRAY_A );
		return is_array( $goals ) ? $goals : [];
	}

	/**
	 * Get the path a goal on this post matches on.
	 *
	 * Only a published post has one. The path of any other post is not stored
	 * on its goals: it is the path of a post visitors cannot view, and a draft
	 * has a plain permalink, so its path is '/' and the goal would match the
	 * homepage.
	 *
	 * @param \WP_Post $post The saved post.
	 * @return string The permalink path, or an empty string when there is none to store.
	 */
	private function get_published_post_path( \WP_Post $post ): string {
		if ( 'publish' !== $post->post_status ) {
			return '';
		}

		return (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
	}

	/**
	 * Retire an orphaned block/element goal: delete if it has no statistics, or deactivate to preserve history.
	 *
	 * @param int $goal_id The goal ID to retire.
	 * @return bool True if deleted or deactivated, false otherwise.
	 */
	public static function retire_goal_if_orphaned( int $goal_id ): bool {
		global $wpdb;

		if ( $goal_id <= 0 ) {
			return false;
		}

		$table_name = $wpdb->prefix . 'burst_goals';

		// Check if this goal has statistics.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_data = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_goal_statistics WHERE goal_id = %d", $goal_id ) ) > 0;

		if ( ! $has_data ) {
			$goal_obj = new Goal( $goal_id );
			return $goal_obj->delete();
		}

		// Otherwise deactivate it to preserve stats.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$current_status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table_name} WHERE ID = %d", $goal_id ) );
		if ( 'inactive' !== $current_status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->update( $table_name, [ 'status' => 'inactive' ], [ 'ID' => $goal_id ], [ '%s' ], [ '%d' ] );
			wp_cache_delete( 'burst_goal_' . $goal_id, 'burst' );
			return true;
		}

		return false;
	}
}
