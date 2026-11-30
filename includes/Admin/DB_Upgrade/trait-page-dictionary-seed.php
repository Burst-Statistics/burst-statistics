<?php
/**
 * The page dictionary seed, shared by the dictionary upgrade tasks.
 *
 * @package Burst
 */
namespace Burst\Admin\DB_Upgrade;

defined( 'ABSPATH' ) || exit;

/**
 * One SQL rule for the post id a dictionary row gets from the hits on its
 * url, so the 3.7.0 seed, the 3.7.1 backfill and the page_url_id migration
 * cannot disagree on it. The using class must also use Database_Helper
 * (archive_page_types(), canonical_page_path()).
 */
trait Page_Dictionary_Seed {

	/**
	 * One window of the page dictionary seed: one row per distinct page_url
	 * in the statistics ID range, carrying the WP post id the url belonged
	 * to. The post id per url comes from the hits that carry a real one. Two
	 * kinds of stored ids are not: archive hits (their queried object id is
	 * a term or user, see archive_page_types()) and the static front page id
	 * on any other url (a legacy resolver fallback for unresolved urls). Both
	 * count as 0 here, so such a url keeps page_id 0 and its hits get the
	 * negative dictionary id in the page_id backfill. Shared by the 3.7.0
	 * seed, the 3.7.1 backfill and the page_url_id backfill. 404 hits carry
	 * no post id and are left out; only the page_url_id backfill registers
	 * their urls, with an insert of its own.
	 *
	 * With $fill_only, used once the dictionary is live: only hits without a
	 * dictionary reference count, and a row that already has a post id keeps
	 * it, the tracker's rule. The seeds may raise it: they run before
	 * anything else claims a row, while a live row's post id can be set on
	 * purpose (set_canonical_page_url() moving a url to its new post), and
	 * old hits still carrying the previous post id must not undo that.
	 *
	 * @param int  $last_id   Exclusive lower bound of the statistics ID window.
	 * @param int  $end_id    Inclusive upper bound of the statistics ID window.
	 * @param bool $fill_only Only register urls and fill rows without a post id.
	 * @return int|bool Rows affected, or false on a query error.
	 */
	protected function seed_page_urls_batch( int $last_id, int $end_id, bool $fill_only = false ): int|bool {
		global $wpdb;
		$front_id               = (int) get_option( 'page_on_front' );
		$protected              = $this->protected_front_page_paths( $front_id );
		$types                  = $this->archive_page_types();
		$type_placeholders      = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$protected_placeholders = implode( ', ', array_fill( 0, count( $protected ), '%s' ) );
		$unreferenced           = $fill_only ? 'AND page_url_id = 0' : '';
		$on_duplicate           = $fill_only ? 'IF(page_id > 0, page_id, VALUES(page_id))' : 'GREATEST(page_id, VALUES(page_id))';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholder lists built from fixed-length arrays, fixed SQL fragments, every value prepared.
		return $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}burst_page_urls (page_url, page_id)
				SELECT page_url, MAX(GREATEST(IF(
					page_type IN ({$type_placeholders})
					OR ( %d > 0 AND page_id = %d AND page_url NOT IN ({$protected_placeholders}) ),
					0, page_id
				), 0)) FROM {$wpdb->prefix}burst_statistics
				WHERE ID > %d AND ID <= %d AND page_url != '' AND page_type != '404' {$unreferenced}
				GROUP BY page_url
				ON DUPLICATE KEY UPDATE page_id = {$on_duplicate}",
				array_merge( $types, [ $front_id, $front_id ], $protected, [ $last_id, $end_id ] )
			)
		);
        // phpcs:enable
	}

	/**
	 * The url paths that identify the static front page in the dictionary:
	 * "/" and, when it differs (subdirectory installs), the front page's
	 * permalink path. These rows keep their post id whatever hits they
	 * carry: the homepage is also rendered as an archive or search result,
	 * and stray archive-typed hits on "/" must not strip it of its id.
	 *
	 * @param int $front_id The page_on_front post id, 0 when posts show on front.
	 * @return string[]
	 */
	protected function protected_front_page_paths( int $front_id ): array {
		$protected = [ '/' ];
		if ( $front_id > 0 ) {
			$front_path = $this->canonical_page_path( $front_id );
			if ( '' !== $front_path ) {
				$protected[] = $front_path;
			}
		}
		return array_values( array_unique( $protected ) );
	}
}
