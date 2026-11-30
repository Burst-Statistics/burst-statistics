<?php
/**
 * Repair of page dictionary rows a translation claimed from its sibling.
 *
 * @package Burst
 */
namespace Burst\Admin\DB_Upgrade;

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Give back the dictionary rows the weekly sweep handed to the wrong
 * translation on a multilingual site.
 *
 * Until canonical_page_path() resolved a permalink in the post's own language,
 * WPML's auto_adjust_ids answered get_permalink() with the translation for the
 * language of the current request. The sweep runs in one language for every
 * post, so it claimed (say) the French url for the English post id: the French
 * post then had no dictionary row at all and its hits rendered without a page
 * name, while both languages reported as one page. The fix stops that
 * happening; the rows already written stay wrong, because the sweep only
 * revisits a row whose permalink no longer matches it.
 *
 * A row is only moved when another translation in the same group owns its url,
 * which is what keeps the rows that merely hold an older slug of the same post
 * (legitimate url history) and the rows of deleted posts untouched.
 */
final class Page_Url_Language_Repair {
	use Database_Helper;

	/**
	 * Upgrade task slug.
	 */
	public const TASK = 'repair_page_url_languages';

	/**
	 * Admin_Options key (CORE category) of the dictionary ID the last iteration finished on.
	 */
	private const CURSOR_KEY = 'repair_page_url_languages_cursor';

	/**
	 * Dictionary rows read per query.
	 */
	private const ROWS_PER_QUERY = 200;

	/**
	 * Database error that stopped the last run(), empty when it did not fail.
	 */
	private string $failure = '';

	/**
	 * Walk the dictionary once, giving each mis-claimed row back to the
	 * translation whose own permalink it is.
	 *
	 * Each row is handled twice over: the row itself goes back to the
	 * translation whose url it is, and the hits recorded on that url under a
	 * sibling's post id are re-keyed onto the owner. The second part matters
	 * on its own, because a row that was corrected by hand still leaves those
	 * hits behind: they resolve to a real canonical row, so they report as the
	 * wrong language instead of showing up empty.
	 *
	 * Time-budgeted with a rotating cursor like the weekly sweep, so a large
	 * dictionary converges over consecutive iterations. Idempotent: a row that
	 * already matches its post is skipped, so a second pass writes nothing.
	 *
	 * @return bool Whether the repair is finished, so the caller can close the task. When it is not, failure() tells a failed query from work left.
	 */
	public function run(): bool {
		global $wpdb;
		$this->failure = '';
		if ( ! $this->has_admin_access() ) {
			return false;
		}
		if ( ! get_option( 'burst_db_upgrade_' . self::TASK ) ) {
			return false;
		}

		// The dictionary must be complete before its page_id is treated as the
		// truth for a url, exactly as the superseded-id repair requires.
		if ( ! $this->column_exists( 'burst_page_urls', 'is_canonical' )
			|| (bool) get_option( 'burst_db_upgrade_seed_page_urls' )
			|| (bool) get_option( 'burst_db_upgrade_statistics_page_id' )
			|| (bool) get_option( 'burst_db_upgrade_backfill_page_urls' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public integration hooks.
		if ( ! has_filter( 'wpml_element_trid' ) || ! has_filter( 'wpml_get_element_translations' ) ) {
			// Nothing to repair without a translation plugin to ask.
			Admin_Options::delete( Admin_Option_Category::CORE, self::CURSOR_KEY );
			return true;
		}

		$budget = (float) apply_filters( 'burst_page_url_language_repair_time_budget', 10.0 );
		$start  = microtime( true );

		// Advance only after a row finishes so failed or capped merges resume on that row.
		$cursor       = (int) Admin_Options::get( Admin_Option_Category::CORE, self::CURSOR_KEY, 0 );
		$start_cursor = $cursor;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, page_url, page_id FROM {$wpdb->prefix}burst_page_urls
					WHERE page_id > 0 AND ID > %d ORDER BY ID LIMIT %d",
					$cursor,
					self::ROWS_PER_QUERY
				),
				ARRAY_A
			);
			if ( '' !== $wpdb->last_error ) {
				Admin_Options::update( Admin_Option_Category::CORE, self::CURSOR_KEY, $cursor );
				return $this->fail();
			}
			if ( empty( $rows ) ) {
				Admin_Options::delete( Admin_Option_Category::CORE, self::CURSOR_KEY );
				return true;
			}

			foreach ( $rows as $row ) {
				// Checked per row, not per batch: one row can cost a url scan
				// and several merge chunks, so a whole batch could run far past
				// the budget. The first row always runs, so every run advances.
				if ( $cursor !== $start_cursor && microtime( true ) - $start >= $budget ) {
					break 2;
				}
				$page_url = (string) $row['page_url'];
				$page_id  = (int) $row['page_id'];

				if ( $this->canonical_page_path( $page_id ) === $page_url ) {
					// The row already names the post whose url this is, so only
					// the hits recorded under a sibling are left to move.
					if ( ! $this->rekey_sibling_hits( $page_url, $page_id ) ) {
						Admin_Options::update( Admin_Option_Category::CORE, self::CURSOR_KEY, $cursor );
						return false;
					}
					$cursor = (int) $row['ID'];
					continue;
				}

				$owner = $this->owner_of_url( $page_url, $page_id );
				if ( 0 === $owner ) {
					// Nothing establishes who owns this url: it is an older
					// slug, a deleted post or an ambiguous group. The row keeps
					// its post id and its hits stay where they are, because
					// moving them onto the id the row happens to carry would
					// hand this language's traffic to the other translation.
					$cursor = (int) $row['ID'];
					continue;
				}

				// Claims the row for its owner, demotes the owner's stale
				// canonical row and moves the hits stored under the id that
				// held the url (see set_canonical_page_url()).
				$this->set_canonical_page_url( $owner, $page_url, 4 );
				if ( ! $this->rekey_sibling_hits( $page_url, $owner ) ) {
					Admin_Options::update( Admin_Option_Category::CORE, self::CURSOR_KEY, $cursor );
					return false;
				}
				$cursor = (int) $row['ID'];
			}
		} while ( microtime( true ) - $start < $budget );

		Admin_Options::update( Admin_Option_Category::CORE, self::CURSOR_KEY, $cursor );
		return false;
	}

	/**
	 * Why the last run() stopped on a failed query, so the caller can spend the
	 * task's retry budget on it. Empty when run() finished, waited for the
	 * dictionary or ran out of time or chunks with work left: none of those is a
	 * failure.
	 *
	 * @return string Database error, empty when the last run() did not fail.
	 */
	public function failure(): string {
		return $this->failure;
	}

	/**
	 * Record the failed query that stops the current run().
	 *
	 * @return bool Always false, so a caller can return it straight away.
	 */
	private function fail(): bool {
		global $wpdb;
		$this->failure = '' !== $wpdb->last_error ? $wpdb->last_error : __( 'A page url language repair query failed.', 'burst-statistics' );
		return false;
	}

	/**
	 * Move the hits recorded on one url under a sibling translation's post id
	 * on to the post that owns the url.
	 *
	 * A row the sweep never mis-claimed, or one an administrator corrected by
	 * hand, still has these hits: the dictionary says the url belongs to this
	 * post while the hits carry its translation, so they are reported as the
	 * wrong language. Only the ids of this translation group are looked for, so
	 * the lookup is an equality match on the page_url index and a url reused by
	 * an unrelated post is never touched (that is
	 * DB_Upgrade::upgrade_repair_superseded_page_ids()).
	 *
	 * @param string $page_url Url path of the dictionary row.
	 * @param int    $owner_id Post id that owns the url.
	 * @return bool Whether all sibling hits were repaired; false keeps the cursor before this row for retry, and failure() tells a failed query from a spent chunk cap.
	 */
	private function rekey_sibling_hits( string $page_url, int $owner_id ): bool {
		global $wpdb;
		$post = get_post( $owner_id );
		if ( ! $post instanceof \WP_Post ) {
			return true;
		}
		$siblings = array_values( array_diff( $this->translations_of( $owner_id, $post->post_type ), [ $owner_id ] ) );
		if ( empty( $siblings ) ) {
			return true;
		}

		foreach ( $this->chunk_ids_for_in_list( $siblings ) as $chunk ) {
			$id_list = implode( ',', $chunk );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name, integer id list, prepared url.
			$stale = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT page_id FROM {$wpdb->prefix}burst_statistics
					WHERE page_url = %s AND page_type <> '404' AND page_id IN ({$id_list})",
					$page_url
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( '' !== $wpdb->last_error ) {
				return $this->fail();
			}
			foreach ( $stale as $stale_id ) {
				$merged = $this->merge_superseded_page_id_hits( $page_url, (int) $stale_id, $owner_id, 4 );
				if ( null === $merged ) {
					return $this->fail();
				}
				if ( false === $merged ) {
					// The chunk cap is spent, not a failure: hits moved, and the next run resumes on this row.
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * The post ids in a post's translation group, itself included.
	 *
	 * @param int    $page_id   Post id to look up.
	 * @param string $post_type Its post type.
	 * @return int[] Post ids, empty when the post has no translation group.
	 */
	private function translations_of( int $page_id, string $post_type ): array {
		$element_type = 'post_' . $post_type;
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public integration hooks.
		$trid = apply_filters( 'wpml_element_trid', null, $page_id, $element_type );
		if ( empty( $trid ) ) {
			return [];
		}
		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, $element_type );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		$ids = [];
		foreach ( (array) $translations as $translation ) {
			if ( isset( $translation->element_id ) && (int) $translation->element_id > 0 ) {
				$ids[] = (int) $translation->element_id;
			}
		}
		return $ids;
	}

	/**
	 * The translation that owns a dictionary row's url, or 0 when the row must
	 * be left alone.
	 *
	 * Only called for a row whose url is not the path of the post it carries.
	 * Returns 0 for a post that is gone or has no translations, for a url no
	 * translation claims (an older slug of this post) and for a url more than
	 * one translation would claim, which is ambiguous and not for an unattended
	 * task to decide.
	 *
	 * @param string $page_url Url path of the dictionary row.
	 * @param int    $page_id  Post id the row carries now.
	 * @return int Post id to give the row to, 0 to skip it.
	 */
	private function owner_of_url( string $page_url, int $page_id ): int {
		$post = get_post( $page_id );
		if ( ! $post instanceof \WP_Post ) {
			return 0;
		}

		$owners = [];
		foreach ( $this->translations_of( $page_id, $post->post_type ) as $translated_id ) {
			if ( $translated_id === $page_id ) {
				continue;
			}
			if ( $this->canonical_page_path( $translated_id ) === $page_url ) {
				$owners[] = $translated_id;
			}
		}

		return 1 === count( $owners ) ? $owners[0] : 0;
	}
}
