<?php
/**
 * Selection between legacy and dictionary page reads.
 *
 * @package Burst
 */
namespace Burst\Admin\Statistics;

use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Group and filter pages on the post their URL maps to now, once the
 * migration has filled the dictionary references and built their index.
 */
final class Page_Url_Read_Selection {
	use Database_Helper;

	/**
	 * Option naming the read in use, 'legacy' or 'dictionary'. Set by the
	 * migration; the release that drops the legacy columns checks it first.
	 */
	public const MODE_OPTION = 'burst_page_url_id_read_mode';

	/**
	 * Columns of the index that dictionary page filters range-scan.
	 */
	public const INDEX_COLUMNS = [ 'page_url_id', 'time', 'uid_id' ];

	/**
	 * Whether page reads use the dictionary.
	 *
	 * @return bool Whether the migration switched this site to dictionary reads.
	 */
	public function is_enabled(): bool {
		// Frontend statistics shortcodes read this too; it is not backend-only task state.
		return 'dictionary' === get_option( self::MODE_OPTION, 'legacy' );
	}

	/**
	 * SQL for the post a hit's URL maps to now, or -ID of its dictionary row
	 * when it maps to no post. A hit without a dictionary row (a failed
	 * lookup the daily repair has not reached yet) keeps its stored page_id.
	 *
	 * @param string $alias      Trusted statistics alias.
	 * @param string $dictionary Trusted alias of the LEFT JOINed dictionary.
	 * @return string Page grouping expression.
	 */
	public function identity_sql( string $alias, string $dictionary ): string {
		$alias      = sanitize_key( $alias );
		$dictionary = sanitize_key( $dictionary );
		return "IF({$dictionary}.ID IS NULL,{$alias}.page_id,IF({$dictionary}.page_id>0,{$dictionary}.page_id,-{$dictionary}.ID))";
	}

	/**
	 * Match the hits whose identity_sql() is one of the given page ids. The
	 * dictionary rows are resolved here and passed as literals: MySQL then
	 * range-scans the page_url_id index, where the expression or a subquery
	 * makes it scan the whole range.
	 *
	 * @param string $alias      Trusted statistics alias.
	 * @param int[]  $identities Post ids, or -ID for dictionary rows without a post.
	 * @return string SQL condition without user input.
	 */
	public function identity_in_sql( string $alias, array $identities ): string {
		$alias      = sanitize_key( $alias );
		$identities = array_values( array_unique( array_map( 'intval', $identities ) ) );
		if ( empty( $identities ) ) {
			return '1=0';
		}
		$matches = [];
		foreach ( $this->chunk_ids_for_in_list( $this->dictionary_ids( $identities ) ) as $chunk ) {
			$matches[] = "{$alias}.page_url_id IN (" . implode( ',', $chunk ) . ')';
		}
		$matches[] = "({$alias}.page_url_id=0 AND {$alias}.page_id IN (" . implode( ',', $identities ) . '))';
		return '(' . implode( ' OR ', $matches ) . ')';
	}

	/**
	 * Match one page for the per-page reports: every URL of the post the
	 * selected URL (or the given post) maps to now. 404 hits carry a
	 * dictionary reference too, but the legacy page_id match never counted
	 * them (they store page_id 0) and these reports add no page_type filter.
	 *
	 * @param string $alias   Statistics alias.
	 * @param string $url     Selected URL.
	 * @param string $legacy  Already prepared legacy predicate.
	 * @param int    $page_id Selected post ID, matched even when the URL has no dictionary row yet.
	 * @return string Prepared predicate.
	 */
	public function condition_sql( string $alias, string $url, string $legacy, int $page_id = 0 ): string {
		if ( ! $this->is_enabled() ) {
			return $legacy;
		}
		// The first id is the url's current identity, see page_grain_ids_for_url().
		$identity = $page_id > 0 ? $page_id : ( $this->page_grain_ids_for_url( $url )[0] ?? 0 );
		if ( 0 === $identity ) {
			return $legacy;
		}
		return '(' . $this->identity_in_sql( $alias, [ $identity ] ) . ' AND ' . sanitize_key( $alias ) . ".page_type <> '404')";
	}

	/**
	 * Dictionary rows whose identity is one of the given page ids.
	 *
	 * @param int[] $identities Post ids, or -ID for dictionary rows without a post.
	 * @return int[] Dictionary row ids.
	 */
	private function dictionary_ids( array $identities ): array {
		global $wpdb;
		$post_ids = array_filter( $identities, static fn( int $id ): bool => $id > 0 );
		$row_ids  = array_map( 'abs', array_filter( $identities, static fn( int $id ): bool => $id < 0 ) );
		$where    = [];
		$values   = [];
		if ( ! empty( $post_ids ) ) {
			$where[] = 'page_id IN (' . implode( ',', array_fill( 0, count( $post_ids ), '%d' ) ) . ')';
			$values  = array_merge( $values, $post_ids );
		}
		if ( ! empty( $row_ids ) ) {
			$where[] = '(ID IN (' . implode( ',', array_fill( 0, count( $row_ids ), '%d' ) ) . ') AND page_id<=0)';
			$values  = array_merge( $values, $row_ids );
		}
		if ( empty( $values ) ) {
			return [];
		}
		$values = array_merge( [ $wpdb->prefix . 'burst_page_urls' ], $values );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The WHERE contains only fixed clauses and generated %d placeholders; all identifiers and values are prepared.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE ' . implode( ' OR ', $where ), $values ) ) );
	}
}
