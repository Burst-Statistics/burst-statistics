<?php
/**
 * Claim unclaimed page dictionary rows for published posts.
 *
 * @package Burst\Admin\Statistics
 */

namespace Burst\Admin\Statistics;

use Burst\Admin\Admin_Options;
use Burst\Admin\DB_Upgrade\Page_Dictionary_Seed;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Admin\Posts\Post_Pageviews_Lookup;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die();

/**
 * Gives unclaimed page dictionary rows (page_id = 0) to the published post
 * whose permalink they are.
 *
 * The tracker leaves a url unclaimed when its hits carry no post id: the
 * posts page (page_for_posts), a page on a post type archive url. save_post
 * claims the permalink of a post that is saved, but not the trailing-slash
 * path the tracker stores for a permalink without one, and a page that is
 * set as the posts page without being saved keeps an unclaimed row. Hits on
 * such a row sit under its negative dictionary id, which the posts list sort
 * only resolves through a claimed row. Claiming them here keeps the sort SQL
 * the same size whatever the number of such posts.
 */
class Unclaimed_Page_Urls {
	use Admin_Helper;
	use Database_Helper;
	use Helper;
	use Page_Dictionary_Seed;

	/**
	 * Cron hook of one claim run.
	 */
	public const CRON_HOOK = 'burst_claim_unclaimed_page_urls';

	/**
	 * Cron hook that finishes the hit merges a claim could not complete.
	 */
	public const MERGE_CRON_HOOK = 'burst_merge_claimed_page_url_hits';

	/**
	 * Unclaimed rows read per query: most of them are 404 and archive urls
	 * that match no post, and a site can have hundreds of thousands of those.
	 */
	private const BATCH_SIZE = 5000;

	/**
	 * Slugs per post_name IN () list. A page_url holds at most 191 characters,
	 * so 50 slugs stay well under the ~16,000-character query limit some hosts
	 * enforce (see chunk_ids_for_in_list()).
	 */
	private const SLUG_CHUNK_SIZE = 50;

	/**
	 * Admin_Options key (core category) of the last dictionary ID a pass
	 * handled before its time ran out.
	 */
	private const CURSOR_KEY = 'page_urls_claim_cursor';

	/**
	 * Admin_Options key (core category) of the time the last full pass ended.
	 */
	private const LAST_PASS_KEY = 'page_urls_claim_last_pass';

	/**
	 * Admin_Options key (core category) of the claimed variant rows whose hits
	 * still sit under their negative dictionary id: row ID => post id.
	 */
	private const PENDING_MERGES_KEY = 'page_urls_claim_pending_merges';

	/**
	 * Minimum time between two passes started by burst_unclaimed_page_url_found.
	 * A row the pass leaves unclaimed is found again on every posts list view.
	 */
	private const FOUND_PASS_INTERVAL = HOUR_IN_SECONDS;

	/**
	 * Register the claim pass: weekly, once after every plugin update, so
	 * the rows an existing site has are claimed right away instead of up to a
	 * week later, and when the posts list counts an unclaimed row.
	 */
	public function init(): void {
		add_action( 'burst_weekly', [ $this, 'schedule_claim_pass' ] );
		add_action( 'burst_upgrade_after', [ $this, 'schedule_claim_pass' ] );
		add_action( self::CRON_HOOK, [ $this, 'claim_unclaimed_page_urls' ] );
		add_action( self::MERGE_CRON_HOOK, [ $this, 'merge_pending_hits' ] );
		// Fired by Post_Pageviews_Lookup when it counts an unclaimed row for a post.
		add_action( 'burst_unclaimed_page_url_found', [ $this, 'schedule_claim_pass_when_due' ] );
		add_action( 'burst_after_reset', [ $this, 'reset_cursor' ] );
	}

	/**
	 * Start a claim pass when the posts list counts an unclaimed row, unless
	 * a full pass ended less than FOUND_PASS_INTERVAL ago. Without this, a
	 * row the tracker created after the last pass is counted in the
	 * Pageviews column but not in the pageviews sort until the next week.
	 *
	 * Side effect: may schedule a single cron event.
	 */
	public function schedule_claim_pass_when_due(): void {
		$last_pass = (int) Admin_Options::get( Admin_Option_Category::CORE, self::LAST_PASS_KEY, 0 );
		if ( time() - $last_pass < self::FOUND_PASS_INTERVAL ) {
			return;
		}
		$this->schedule_claim_pass();
	}

	/**
	 * Drop the cursor when Burst data is reset: the truncate restarts
	 * dictionary IDs at 1, so a stale cursor would skip every new row below it.
	 *
	 * Side effect: deletes the cursor from Admin_Options.
	 */
	public function reset_cursor(): void {
		Admin_Options::delete( Admin_Option_Category::CORE, self::CURSOR_KEY );
		Admin_Options::delete( Admin_Option_Category::CORE, self::LAST_PASS_KEY );
		Admin_Options::delete( Admin_Option_Category::CORE, self::PENDING_MERGES_KEY );
	}

	/**
	 * Start a claim pass a minute from now. It runs in a cron request of its
	 * own, so its time budget does not add to the other weekly jobs.
	 *
	 * Side effect: schedules a single cron event.
	 */
	public function schedule_claim_pass(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );
		}
	}

	/**
	 * Claim the unclaimed rows whose url is a published post's permalink.
	 *
	 * Reads the rows in batches by dictionary ID and stops once the time
	 * budget is spent; the next run, a minute later, continues from the
	 * cursor. Waits until the dictionary upgrades are done: the Pro page id
	 * repair resets a row that carries the post id of its archive hits, which
	 * is what a claimed post type archive page looks like.
	 *
	 * Side effects: sets page_id (and is_canonical for the exact permalink)
	 * on dictionary rows, moves their hits from the negative dictionary id to
	 * the post id, stores or deletes the cursor in Admin_Options and schedules
	 * the next run when the pass is not done.
	 */
	public function claim_unclaimed_page_urls(): void {
		if ( ! $this->has_admin_access() || ! $this->column_exists( 'burst_page_urls', 'is_canonical' ) ) {
			return;
		}
		if ( ! $this->page_dictionary_ready() ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::CRON_HOOK );
			return;
		}

		global $wpdb;
		$cursor  = (int) Admin_Options::get( Admin_Option_Category::CORE, self::CURSOR_KEY, 0 );
		$budget  = (float) apply_filters( 'burst_page_urls_sweep_time_budget', 10.0 );
		$started = microtime( true );
		$context = $this->match_context();

		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, page_url FROM {$wpdb->prefix}burst_page_urls WHERE page_id = 0 AND ID > %d ORDER BY ID LIMIT %d",
					$cursor,
					self::BATCH_SIZE
				),
				ARRAY_A
			);
			if ( '' !== $wpdb->last_error ) {
				// A failed read is not the end of the pass: keep the cursor.
				$this->continue_later( $cursor, HOUR_IN_SECONDS );
				return;
			}

			$rows    = is_array( $rows ) ? $rows : [];
			$urls    = array_column( $rows, 'page_url', 'ID' );
			$matches = $this->match_rows( $rows, $context );
			if ( null === $matches ) {
				// A failed wp_posts read is not a batch without matches: keep the cursor.
				$this->continue_later( $cursor, HOUR_IN_SECONDS );
				return;
			}
			foreach ( $matches as $row_id => $match ) {
				$this->claim_row( $row_id, (string) $urls[ $row_id ], $match['post_id'], $match['is_exact'] );
				// Checked after each claim: a claim can move up to 200,000 hits.
				if ( microtime( true ) - $started >= $budget ) {
					$this->continue_later( $row_id, MINUTE_IN_SECONDS );
					return;
				}
			}

			if ( count( $rows ) < self::BATCH_SIZE ) {
				// Full pass done: the next one starts from the top.
				Admin_Options::delete( Admin_Option_Category::CORE, self::CURSOR_KEY );
				Admin_Options::update( Admin_Option_Category::CORE, self::LAST_PASS_KEY, time() );
				return;
			}
			$cursor = (int) end( $rows )['ID'];
			if ( microtime( true ) - $started >= $budget ) {
				$this->continue_later( $cursor, MINUTE_IN_SECONDS );
				return;
			}
		}
	}

	/**
	 * Store how far the pass got and schedule the run that continues it.
	 *
	 * @param int $cursor Last dictionary ID handled.
	 * @param int $delay  Seconds until the next run.
	 */
	private function continue_later( int $cursor, int $delay ): void {
		Admin_Options::update( Admin_Option_Category::CORE, self::CURSOR_KEY, $cursor );
		wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
	}

	/**
	 * Give one row to its post. The post's permalink itself becomes its
	 * canonical row through set_canonical_page_url(), which also moves the
	 * hits. A variant of the permalink (another letter case, trailing slash
	 * or percent-encoding case) only gets the post id, the way the tracker
	 * records a variant url of a post, and its hits move the same way.
	 *
	 * @param int    $row_id   burst_page_urls.ID of the unclaimed row.
	 * @param string $page_url The row's url path.
	 * @param int    $post_id  The post whose permalink the url is.
	 * @param bool   $is_exact Whether the url is the permalink path itself.
	 */
	private function claim_row( int $row_id, string $page_url, int $post_id, bool $is_exact ): void {
		if ( $is_exact ) {
			$this->set_canonical_page_url( $post_id, $page_url );
			return;
		}

		global $wpdb;
		// page_id = 0 keeps a row that the tracker or save_post claimed since it was read.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}burst_page_urls SET page_id = %d WHERE ID = %d AND page_id = 0",
				$post_id,
				$row_id
			)
		);
		if ( 1 !== (int) $wpdb->rows_affected ) {
			return;
		}

		// The tracker caches the page_id per url; the claim changes it.
		$this->flush_page_id_cache( $page_url );
		if ( true !== $this->merge_negative_page_id_hits( $row_id, $post_id ) ) {
			// The row is claimed now, so no pass reads it again, and the
			// weekly sweep only merges canonical rows: queue the remainder.
			$this->queue_pending_merge( $row_id, $post_id );
		}
	}

	/**
	 * Queue a claimed row whose hits were not all moved to its post id, and
	 * schedule the run that moves the rest.
	 *
	 * Side effects: stores the row in Admin_Options and schedules a single
	 * cron event.
	 *
	 * @param int $row_id  burst_page_urls.ID of the claimed row.
	 * @param int $post_id The post id the row was given.
	 */
	private function queue_pending_merge( int $row_id, int $post_id ): void {
		$pending            = $this->pending_merges();
		$pending[ $row_id ] = $post_id;
		Admin_Options::update( Admin_Option_Category::CORE, self::PENDING_MERGES_KEY, $pending );
		if ( ! wp_next_scheduled( self::MERGE_CRON_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::MERGE_CRON_HOOK );
		}
	}

	/**
	 * The queued merges, row ID => post id.
	 *
	 * @return array<int, int>
	 */
	private function pending_merges(): array {
		$pending = Admin_Options::get( Admin_Option_Category::CORE, self::PENDING_MERGES_KEY, [] );
		if ( ! is_array( $pending ) ) {
			return [];
		}
		$valid = [];
		foreach ( $pending as $row_id => $post_id ) {
			if ( (int) $row_id > 0 && is_numeric( $post_id ) && (int) $post_id > 0 ) {
				$valid[ (int) $row_id ] = (int) $post_id;
			}
		}
		return $valid;
	}

	/**
	 * Move the remaining hits of the queued rows to their post id, one capped
	 * merge per row, until the time budget is spent. A row whose merge spent
	 * its cap is continued a minute later; a failed merge an hour later.
	 *
	 * Side effects: updates burst_statistics.page_id, updates or deletes the
	 * queue in Admin_Options and may schedule the next run.
	 */
	public function merge_pending_hits(): void {
		if ( ! $this->has_admin_access() ) {
			return;
		}

		$pending = $this->pending_merges();
		$budget  = (float) apply_filters( 'burst_page_urls_sweep_time_budget', 10.0 );
		$started = microtime( true );
		$delay   = 0;
		foreach ( $pending as $row_id => $post_id ) {
			$merged = $this->merge_negative_page_id_hits( $row_id, $post_id );
			if ( true === $merged ) {
				unset( $pending[ $row_id ] );
			} elseif ( null === $merged ) {
				$delay = HOUR_IN_SECONDS;
				break;
			}
			if ( microtime( true ) - $started >= $budget ) {
				break;
			}
		}

		if ( empty( $pending ) ) {
			Admin_Options::delete( Admin_Option_Category::CORE, self::PENDING_MERGES_KEY );
			return;
		}
		Admin_Options::update( Admin_Option_Category::CORE, self::PENDING_MERGES_KEY, $pending );
		wp_schedule_single_event( time() + ( $delay > 0 ? $delay : MINUTE_IN_SECONDS ), self::MERGE_CRON_HOOK );
	}

	/**
	 * The values matching needs once per pass.
	 *
	 * @return array{front_id: int, front_path: string, front_paths: array<int, string>, slug_pattern: string, types: array<int, string>}
	 */
	private function match_context(): array {
		$front_id = Post_Pageviews_Lookup::resolve_archive_url_to_post_id( '/', [ 'any' ] );
		return [
			'front_id'     => $front_id,
			'front_path'   => $front_id > 0 ? $this->canonical_page_path( $front_id ) : '',
			'front_paths'  => $front_id > 0 ? $this->protected_front_page_paths( $front_id ) : [],
			'slug_pattern' => self::permalink_slug_pattern(),
			// The types canonical_page_path() accepts, as the Pageviews column
			// does: a type can be viewable without being public.
			'types'        => array_values( array_filter( get_post_types(), 'is_post_type_viewable' ) ),
		];
	}

	/**
	 * Find the post each row of one batch is the permalink of.
	 *
	 * The static front page gets only its protected paths, the urls the page
	 * dictionary lets it own. Other rows are matched by the post name or post
	 * id in their last url segment, and only kept when their path is the
	 * post's canonical permalink path (match_candidates_to_post()); a row
	 * that matches two posts goes to the one WordPress serves (pick_post()).
	 *
	 * @param array<int, array<string, string>>                                                                                          $rows    Rows with ID and page_url.
	 * @param array{front_id: int, front_path: string, front_paths: array<int, string>, slug_pattern: string, types: array<int, string>} $context See match_context().
	 * @return array<int, array{post_id: int, is_exact: bool}>|null Matches by dictionary row ID, in ID order, or null when a wp_posts query failed.
	 */
	private function match_rows( array $rows, array $context ): ?array {
		$row_to_post        = [];
		$slug_to_candidates = [];
		$id_to_candidates   = [];

		foreach ( $rows as $row ) {
			$raw_url = (string) ( $row['page_url'] ?? '' );
			if ( '' === $raw_url || '' !== (string) wp_parse_url( $raw_url, PHP_URL_QUERY ) ) {
				continue;
			}

			$row_id = (int) $row['ID'];
			if ( in_array( $raw_url, $context['front_paths'], true ) ) {
				$row_to_post[ $row_id ][ $context['front_id'] ] = $raw_url === $context['front_path'];
				continue;
			}

			$slug = basename( trim( (string) wp_parse_url( $raw_url, PHP_URL_PATH ), '/' ) );
			if ( '' === $slug ) {
				continue;
			}

			$candidate = [
				'row_id'   => $row_id,
				'raw_url'  => $raw_url,
				'norm_url' => Post_Pageviews_Lookup::normalize_percent_encoding_hex( $raw_url ),
			];
			foreach ( array_unique( [ $slug, strtolower( $slug ) ] ) as $key ) {
				$slug_to_candidates[ $key ][] = $candidate;
			}

			// A post permalink does not have to end in the post name: with
			// /archives/%post_id% the last segment is the post id, with
			// /%postname%.html it carries a suffix. The slug alone then finds
			// no post, while the path does match the permalink.
			if ( '' === $context['slug_pattern'] || 1 !== preg_match( $context['slug_pattern'], $slug, $slug_parts ) ) {
				continue;
			}

			$post_name = $slug_parts['name'] ?? '';
			if ( '' !== $post_name && $post_name !== $slug ) {
				foreach ( array_unique( [ $post_name, strtolower( $post_name ) ] ) as $key ) {
					$slug_to_candidates[ $key ][] = $candidate;
				}
			}

			$post_id = (int) ( $slug_parts['id'] ?? 0 );
			if ( $post_id > 0 ) {
				$id_to_candidates[ $post_id ][] = $candidate;
			}
		}

		if ( ! empty( $slug_to_candidates ) && ! empty( $context['types'] ) ) {
			$row_to_post = $this->match_by_post_name( $slug_to_candidates, $context['types'], $row_to_post );
			if ( null === $row_to_post ) {
				return null;
			}
			$row_to_post = $this->match_by_post_id( $id_to_candidates, $context['types'], $row_to_post );
			if ( null === $row_to_post ) {
				return null;
			}
		}

		$urls    = array_column( $rows, 'page_url', 'ID' );
		$matches = [];
		foreach ( $row_to_post as $row_id => $posts ) {
			$post_id = $this->pick_post( (string) $urls[ $row_id ], $posts );
			if ( $post_id > 0 ) {
				$matches[ $row_id ] = [
					'post_id'  => $post_id,
					'is_exact' => $posts[ $post_id ],
				];
			}
		}
		ksort( $matches );
		return $matches;
	}

	/**
	 * Pick the post a row belongs to. A url that is the permalink of two
	 * posts (a page and a post with the same slug under /%postname%/) goes
	 * to the post WordPress serves on it, which is what its hits counted.
	 * When WordPress serves neither, the row stays unclaimed.
	 *
	 * @param string           $page_url The row's url path.
	 * @param array<int, bool> $posts    Post id => whether the url is its exact permalink path.
	 * @return int The post id, or 0 when no post can be picked.
	 */
	private function pick_post( string $page_url, array $posts ): int {
		if ( 1 === count( $posts ) ) {
			return (int) array_key_first( $posts );
		}

		// page_url already holds the home path of a subdirectory install,
		// so it goes on the scheme and host only.
		$home      = (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$port      = (int) wp_parse_url( home_url(), PHP_URL_PORT );
		$served_id = url_to_postid( $home . ( $port > 0 ? ':' . $port : '' ) . $page_url );
		return isset( $posts[ $served_id ] ) ? $served_id : 0;
	}

	/**
	 * Match candidates to the published posts whose post_name is one of their slugs.
	 *
	 * @param array<string, array<int, array{row_id: int, raw_url: string, norm_url: string}>> $slug_to_candidates Candidates keyed by slug.
	 * @param array<int, string>                                                               $types              Post types to match.
	 * @param array<int, array<int, bool>>                                                     $row_to_post        Matches so far: row ID => post id => is exact.
	 * @return array<int, array<int, bool>>|null Matches by dictionary row ID, or null when a query failed.
	 */
	private function match_by_post_name( array $slug_to_candidates, array $types, array $row_to_post ): ?array {
		global $wpdb;

		$unique_slugs = array_values( array_unique( array_map( 'strval', array_keys( $slug_to_candidates ) ) ) );

		// Query published posts matching any candidate slug in bounded chunks.
		foreach ( array_chunk( $unique_slugs, self::SLUG_CHUNK_SIZE ) as $slug_chunk ) {
			$slug_placeholders = implode( ',', array_fill( 0, count( $slug_chunk ), '%s' ) );
			$type_placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$params            = array_merge( $slug_chunk, $types );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$post_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_name FROM {$wpdb->posts} WHERE post_name IN ({$slug_placeholders}) AND post_type IN ({$type_placeholders}) AND post_status = 'publish'",
					$params
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			if ( '' !== $wpdb->last_error ) {
				return null;
			}

			if ( empty( $post_rows ) || ! is_array( $post_rows ) ) {
				continue;
			}

			// One query for the posts whose permalinks are built below.
			_prime_post_caches( array_map( 'intval', array_column( $post_rows, 'ID' ) ), false, false );
			foreach ( $post_rows as $post_row ) {
				$candidates = [];
				foreach ( array_unique( [ (string) $post_row['post_name'], strtolower( (string) $post_row['post_name'] ) ] ) as $key ) {
					$candidates = array_merge( $candidates, $slug_to_candidates[ $key ] ?? [] );
				}

				$row_to_post = $this->match_candidates_to_post( (int) $post_row['ID'], $candidates, $row_to_post );
			}
		}

		return $row_to_post;
	}

	/**
	 * Match candidates to the published posts whose id is the last segment of their url.
	 *
	 * @param array<int, array<int, array{row_id: int, raw_url: string, norm_url: string}>> $id_to_candidates Candidates keyed by post id.
	 * @param array<int, string>                                                            $types            Post types to match.
	 * @param array<int, array<int, bool>>                                                  $row_to_post      Matches so far: row ID => post id => is exact.
	 * @return array<int, array<int, bool>>|null Matches by dictionary row ID, or null when a query failed.
	 */
	private function match_by_post_id( array $id_to_candidates, array $types, array $row_to_post ): ?array {
		global $wpdb;

		// Query published posts whose id is the last url segment, in bounded chunks.
		foreach ( $this->chunk_ids_for_in_list( array_keys( $id_to_candidates ) ) as $id_chunk ) {
			$id_placeholders   = implode( ',', array_fill( 0, count( $id_chunk ), '%d' ) );
			$type_placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$params            = array_merge( $id_chunk, $types );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$matched_ids = array_map(
				'intval',
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE ID IN ({$id_placeholders}) AND post_type IN ({$type_placeholders}) AND post_status = 'publish'",
						$params
					)
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			if ( '' !== $wpdb->last_error ) {
				return null;
			}

			_prime_post_caches( $matched_ids, false, false );
			foreach ( $matched_ids as $matched_id ) {
				$row_to_post = $this->match_candidates_to_post( $matched_id, $id_to_candidates[ $matched_id ] ?? [], $row_to_post );
			}
		}

		return $row_to_post;
	}

	/**
	 * Regex that reads the post name or post id from the last segment of a
	 * post permalink, for permalink structures whose last segment is not the
	 * bare post name (e.g. /archives/%post_id% or /%postname%.html).
	 *
	 * @return string Regex with the named groups "name" and/or "id", or an
	 *                empty string when the last segment is the post name itself.
	 */
	private static function permalink_slug_pattern(): string {
		$last_segment = basename( trim( (string) get_option( 'permalink_structure', '' ), '/' ) );
		if ( '' === $last_segment || '%postname%' === $last_segment ) {
			return '';
		}

		$parts = preg_split( '/(%[a-z_]+%)/', $last_segment, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		// A named group may only occur once in a pattern.
		$groups = [
			'%postname%' => '(?P<name>.+?)',
			'%post_id%'  => '(?P<id>\d+)',
		];
		$regex  = '';
		$found  = false;
		foreach ( $parts as $part ) {
			if ( isset( $groups[ $part ] ) ) {
				$regex          .= $groups[ $part ];
				$groups[ $part ] = '.+?';
				$found           = true;
				continue;
			}
			$regex .= 1 === preg_match( '/^%[a-z_]+%$/', $part ) ? '.+?' : preg_quote( $part, '/' );
		}

		return $found ? '/^' . $regex . '$/i' : '';
	}

	/**
	 * Match the candidate rows whose url is the canonical permalink path of
	 * a post, compared case-insensitively. The canonical path is the
	 * authority: a candidate that only shares the slug or id with the post is
	 * left out. A row can match more than one post; pick_post() decides.
	 *
	 * @param int                                                               $post_id     Matched WP post ID.
	 * @param array<int, array{row_id: int, raw_url: string, norm_url: string}> $candidates  Candidate rows.
	 * @param array<int, array<int, bool>>                                      $row_to_post Matches so far: row ID => post id => is exact.
	 * @return array<int, array<int, bool>> Matches by dictionary row ID.
	 */
	private function match_candidates_to_post( int $post_id, array $candidates, array $row_to_post ): array {
		if ( $post_id <= 0 || empty( $candidates ) ) {
			return $row_to_post;
		}

		$canonical_path = $this->canonical_page_path( $post_id );
		if ( '' === $canonical_path ) {
			return $row_to_post;
		}

		$norm_canonical = strtolower( Post_Pageviews_Lookup::normalize_percent_encoding_hex( trim( $canonical_path, '/' ) ) );
		foreach ( $candidates as $candidate ) {
			if ( strtolower( trim( $candidate['norm_url'], '/' ) ) !== $norm_canonical ) {
				continue;
			}

			$row_to_post[ $candidate['row_id'] ][ $post_id ] = $candidate['raw_url'] === $canonical_path;
		}

		return $row_to_post;
	}
}
