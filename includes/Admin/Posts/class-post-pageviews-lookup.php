<?php
/**
 * Admin post and archive pageviews lookup service.
 *
 * Provides batch pageview count resolution, dictionary mapping, and
 * archive negative ID resolution for the admin post list table and logged-in
 * admin bar, keeping heavy dictionary lookups and SQL joins off the public frontend path.
 *
 * @package Burst
 */

namespace Burst\Admin\Posts;

use Burst\Admin\Database\Query_Executor;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Post_Pageviews_Lookup {

	use Database_Helper;
	use Helper;

	/**
	 * Per-request cache of post pageview counts keyed by "{blog_id}:{post_id}:{start}:{end}".
	 *
	 * @var array<string, int>
	 */
	private static array $post_pageviews_cache = [];

	/**
	 * Per-request cache of URL pageview counts keyed by "{blog_id}:{path}:{start}:{end}".
	 *
	 * @var array<string, int>
	 */
	private static array $url_pageviews_cache = [];

	/**
	 * Per-request cache of negative archive page maps.
	 *
	 * @var array<string, array<int, int>>
	 */
	private static array $archive_negative_map_cache = [];

	/**
	 * Unclaimed dictionary rows read per query by get_archive_negative_page_map().
	 */
	private const ARCHIVE_MAP_BATCH_SIZE = 5000;

	/**
	 * Flush per-request pageview count caches.
	 */
	public static function flush_cache(): void {
		self::$post_pageviews_cache       = [];
		self::$url_pageviews_cache        = [];
		self::$archive_negative_map_cache = [];
	}

	/**
	 * Filter and normalize a list of IDs to unique positive integers.
	 *
	 * @param array<mixed> $ids Raw input IDs.
	 * @return array<int, int> Unique positive integer IDs.
	 */
	public static function filter_positive_ids( array $ids ): array {
		return array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $ids ),
					static function ( int $id ): bool {
						return $id > 0;
					}
				)
			)
		);
	}

	/**
	 * Extract positive post IDs from a WP_Query instance's post__in argument.
	 *
	 * @param \WP_Query|null $query Target query.
	 * @return array<int, int>
	 */
	public static function extract_post_ids_from_query( ?\WP_Query $query ): array {
		if ( ! $query instanceof \WP_Query ) {
			return [];
		}

		$post__in = (array) $query->get( 'post__in' );
		return self::filter_positive_ids( $post__in );
	}

	/**
	 * Expand a URL path into trailing-slash / non-trailing-slash variants for dictionary matching.
	 *
	 * @param string $path Raw URL path.
	 * @return array<int, string>
	 */
	public static function get_page_url_variants( string $path ): array {
		if ( '' === $path ) {
			return [];
		}

		if ( '/' === $path ) {
			return [ '/' ];
		}

		$candidates = [
			$path,
			trailingslashit( $path ),
			untrailingslashit( $path ),
		];

		// Expand percent-encoding hex case (%C3%A9 vs %c3%a9) for case-sensitive collations.
		if ( false !== strpos( $path, '%' ) ) {
			$lower_hex = self::normalize_percent_encoding_hex( $path );
			$upper_hex = (string) preg_replace_callback(
				'/%[a-fA-F0-9]{2}/',
				static function ( array $matches ): string {
					return strtoupper( $matches[0] );
				},
				$path
			);
			foreach ( [ $lower_hex, $upper_hex ] as $encoded_variant ) {
				$candidates[] = $encoded_variant;
				$candidates[] = trailingslashit( $encoded_variant );
				$candidates[] = untrailingslashit( $encoded_variant );
			}
		}

		return array_values(
			array_unique(
				array_filter(
					$candidates,
					static function ( string $candidate ): bool {
						return '' !== $candidate;
					}
				)
			)
		);
	}

	/**
	 * Normalize percent-encoded hex octets to lowercase so %C3%A9 and %c3%a9 compare equal.
	 *
	 * @param string $path URL path.
	 */
	public static function normalize_percent_encoding_hex( string $path ): string {
		if ( false === strpos( $path, '%' ) ) {
			return $path;
		}

		return (string) preg_replace_callback(
			'/%[a-fA-F0-9]{2}/',
			static function ( array $matches ): string {
				return strtolower( $matches[0] );
			},
			$path
		);
	}

	/**
	 * Normalize start and end UNIX timestamps for pageview count lookups.
	 *
	 * Preserves an explicit $start = 0 when $end > 0 is provided (e.g., all-time queries),
	 * while defaulting $end = 0 / $start = 0 to match Posts::get_start_timestamp('30_days')
	 * and Posts::get_end_timestamp('30_days') (last 30 days ending at start of today).
	 *
	 * @param int $start Start timestamp.
	 * @param int $end   End timestamp.
	 * @return array{0: int, 1: int}
	 */
	public static function normalize_pageview_range( int $start = 0, int $end = 0 ): array {
		$end_default = self::convert_date_to_unix( gmdate( 'Y-m-d', strtotime( 'today' ) ) . ' 00:00:00' );
		if ( 0 === $start && 0 === $end ) {
			$end   = $end_default;
			$start = $end_default - ( 30 * DAY_IN_SECONDS );
		} elseif ( 0 === $end ) {
			$end = $end_default;
		}

		return [ $start, $end ];
	}

	/**
	 * Resolve an archive or special URL path to a viewable WordPress post ID.
	 *
	 * Used when a CPT archive slug, home page, or special archive path collides with
	 * or matches a standard WP Page, ensuring sorting and display share identical resolution.
	 *
	 * @param string        $archive_url Raw archive or relative URL path.
	 * @param array<string> $post_types  Post types to match against (default ['page']).
	 * @return int Resolved post ID, or 0 when not matched.
	 */
	public static function resolve_archive_url_to_post_id( string $archive_url, array $post_types = [ 'page' ] ): int {
		if ( '' !== (string) wp_parse_url( $archive_url, PHP_URL_QUERY ) ) {
			return 0;
		}

		$raw_path     = trim( (string) wp_parse_url( $archive_url, PHP_URL_PATH ), '/' );
		$home_path    = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$archive_norm = self::normalize_percent_encoding_hex( $raw_path );
		$url_path     = $raw_path;

		if ( '' !== $home_path ) {
			if ( $url_path === $home_path ) {
				$url_path = '';
			} elseif ( 0 === strpos( $url_path, $home_path . '/' ) ) {
				$url_path = substr( $url_path, strlen( $home_path ) + 1 );
			}
		}

		if ( 0 === stripos( $url_path, 'index.php/' ) ) {
			$url_path = substr( $url_path, strlen( 'index.php/' ) );
		} elseif ( 'index.php' === strtolower( $url_path ) ) {
			$url_path = '';
		}

		if ( '' === $url_path ) {
			if ( 'page' !== get_option( 'show_on_front' ) ) {
				return 0;
			}
			$front_id = (int) get_option( 'page_on_front', 0 );
			if ( $front_id > 0 && is_post_status_viewable( (string) get_post_status( $front_id ) ) ) {
				$front_type = get_post_type( $front_id );
				if ( is_string( $front_type ) && ( in_array( 'any', $post_types, true ) || in_array( $front_type, $post_types, true ) ) ) {
					return $front_id;
				}
			}
			return 0;
		}

		$types = array_values( $post_types );
		if ( in_array( 'any', $types, true ) ) {
			$types = array_values( get_post_types( [ 'public' => true ] ) );
		}

		$resolved_post    = null;
		$norm_lookup_path = self::normalize_percent_encoding_hex( $url_path );

		// 1. Try get_page_by_path across the requested post types (with lowercase fallback).
		foreach ( $types as $type ) {
			$candidate = get_page_by_path( $norm_lookup_path, 'OBJECT', $type );
			if ( ! $candidate instanceof \WP_Post ) {
				$candidate = get_page_by_path( strtolower( $norm_lookup_path ), 'OBJECT', $type );
			}
			if ( $candidate instanceof \WP_Post && $candidate->ID > 0 && is_post_status_viewable( $candidate->post_status ) ) {
				$resolved_post = $candidate;
				break;
			}
		}

		if ( ! ( $resolved_post instanceof \WP_Post ) ) {
			return 0;
		}

		// Verify the resolved page's canonical permalink path actually matches this archive URL case-insensitively
		// (prevents e.g. page_on_front keeping a dormant /agenda slug from matching /agenda/,
		// while allowing case-variant stored URLs like /Blog/ vs /blog/ to match).
		$instance       = new self();
		$canonical_path = $instance->canonical_page_path( (int) $resolved_post->ID );
		if ( '' === $canonical_path ) {
			return 0;
		}

		$page_path = self::normalize_percent_encoding_hex( trim( $canonical_path, '/' ) );
		if ( strtolower( $page_path ) !== strtolower( $archive_norm ) ) {
			return 0;
		}

		return (int) $resolved_post->ID;
	}

	/**
	 * Map negative burst_page_urls.ID dictionary IDs back to WP post IDs for unclaimed
	 * archive/special pages (page_id = 0) when sorting post list tables by pageviews.
	 *
	 * Starts from unclaimed rows (page_id = 0) in burst_page_urls and matches candidate
	 * slugs against post_name of the listed post types in bounded chunked queries,
	 * avoiding expensive individual url_to_postid() or walking every post.
	 * Dictionary-owned rows (burst_page_urls.page_id > 0) are resolved directly via the
	 * database join in join_pageviews_table().
	 *
	 * The unclaimed rows are read in batches of ARCHIVE_MAP_BATCH_SIZE by primary key:
	 * most of them are 404 and archive urls that match no post, and a site with
	 * hundreds of thousands of those would otherwise exceed the memory limit.
	 *
	 * @param array<int, string> $post_types Active post types for the list query.
	 * @param \WP_Query|null     $query      Target query instance.
	 * @return array<int, int> Map of negative dictionary ID => target WP post ID.
	 */
	public static function get_archive_negative_page_map( array $post_types, ?\WP_Query $query = null ): array {
		global $wpdb;

		$allowed_post_ids = self::extract_post_ids_from_query( $query );
		$cache_key        = get_current_blog_id() . ':' . implode( ',', $post_types ) . ':' . implode( ',', $allowed_post_ids );
		if ( isset( self::$archive_negative_map_cache[ $cache_key ] ) ) {
			return self::$archive_negative_map_cache[ $cache_key ];
		}

		$instance = new self();
		if ( ! $instance->table_exists( 'burst_page_urls' ) ) {
			return [];
		}

		$allowed_map = ! empty( $allowed_post_ids ) ? array_fill_keys( $allowed_post_ids, true ) : [];
		$types       = array_values( $post_types );
		if ( in_array( 'any', $types, true ) ) {
			$types = array_values( get_post_types( [ 'public' => true ] ) );
		}
		$context = [
			'front_id'     => self::get_listed_front_page_id( $post_types, $allowed_map ),
			'home_path'    => trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ),
			'slug_pattern' => self::permalink_slug_pattern(),
			'types'        => $types,
			'allowed_map'  => $allowed_map,
		];

		$dict_table       = $wpdb->prefix . 'burst_page_urls';
		$timeout_ms       = $instance->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$negative_to_post = [];
		$last_id          = 0;
		do {
			$sql = $instance->add_query_timeout_hint(
				$wpdb->prepare( "SELECT ID, page_url FROM {$dict_table} WHERE page_id = 0 AND ID > %d ORDER BY ID LIMIT %d", $last_id, self::ARCHIVE_MAP_BATCH_SIZE ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
				$timeout_ms
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			$dict_rows = $wpdb->get_results( $sql, ARRAY_A );
			if ( empty( $dict_rows ) || ! is_array( $dict_rows ) ) {
				break;
			}

			$last_id          = (int) end( $dict_rows )['ID'];
			$is_full_batch    = count( $dict_rows ) === self::ARCHIVE_MAP_BATCH_SIZE;
			$negative_to_post = $instance->map_unclaimed_dict_batch( $dict_rows, $context, $negative_to_post );
		} while ( $is_full_batch );

		self::$archive_negative_map_cache[ $cache_key ] = $negative_to_post;
		return $negative_to_post;
	}

	/**
	 * The static front page, when the post list shows its post type and may include it.
	 *
	 * @param array<int, string> $post_types  Active post types for the list query.
	 * @param array<int, bool>   $allowed_map Post IDs the list query is limited to, empty for no limit.
	 * @return int Front page post ID, or 0 when the front page is not part of this list.
	 */
	private static function get_listed_front_page_id( array $post_types, array $allowed_map ): int {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return 0;
		}

		$front_id = (int) get_option( 'page_on_front', 0 );
		if ( $front_id <= 0 || ! is_post_status_viewable( (string) get_post_status( $front_id ) ) ) {
			return 0;
		}

		$front_type = get_post_type( $front_id );
		if ( ! is_string( $front_type ) || ( ! in_array( 'any', $post_types, true ) && ! in_array( $front_type, $post_types, true ) ) ) {
			return 0;
		}

		return empty( $allowed_map ) || isset( $allowed_map[ $front_id ] ) ? $front_id : 0;
	}

	/**
	 * Add the posts one batch of unclaimed dictionary rows belongs to.
	 *
	 * Front page urls map to the listed front page. Other rows are matched by the
	 * post name or post id in their last url segment, and claimed only when their
	 * path is the post's canonical permalink path (claim_dict_items_for_post()).
	 *
	 * @param array<int, array<string, string>> $dict_rows        Rows with ID and page_url.
	 * @param array<string, mixed>              $context          Front page id, home path, slug pattern, post types and allowed map. Mixed: a fixed set of differently typed values.
	 * @param array<int, int>                   $negative_to_post Map built so far.
	 * @return array<int, int> Map of negative dictionary ID => target WP post ID.
	 */
	private function map_unclaimed_dict_batch( array $dict_rows, array $context, array $negative_to_post ): array {
		$slug_to_dict_items = [];
		$id_to_dict_items   = [];

		foreach ( $dict_rows as $row ) {
			$raw_url = (string) ( $row['page_url'] ?? '' );
			if ( '' === $raw_url || '' !== (string) wp_parse_url( $raw_url, PHP_URL_QUERY ) ) {
				continue;
			}

			$path = trim( (string) wp_parse_url( $raw_url, PHP_URL_PATH ), '/' );

			// Check if URL represents the front page.
			$is_home = false;
			if ( '' === $path ) {
				$is_home = true;
			} elseif ( '' !== $context['home_path'] ) {
				if ( $path === $context['home_path'] ) {
					$is_home = true;
				} elseif ( 0 === strpos( $path, $context['home_path'] . '/' ) ) {
					$path = substr( $path, strlen( $context['home_path'] ) + 1 );
				}
			}

			if ( 0 === stripos( $path, 'index.php/' ) ) {
				$path = substr( $path, strlen( 'index.php/' ) );
			} elseif ( 'index.php' === strtolower( $path ) ) {
				$is_home = true;
			}

			$dict_id = - (int) $row['ID'];

			if ( $is_home || '' === $path ) {
				if ( $context['front_id'] > 0 ) {
					$negative_to_post[ $dict_id ] = $context['front_id'];
				}
				continue;
			}

			$slug = basename( $path );
			if ( '' === $slug ) {
				continue;
			}

			$item = [
				'dict_id'  => $dict_id,
				'norm_url' => self::normalize_percent_encoding_hex( $raw_url ),
				'path'     => $path,
			];

			$slug_to_dict_items[ $slug ][]               = $item;
			$slug_to_dict_items[ strtolower( $slug ) ][] = $item;

			// A post permalink does not have to end in the post name: with
			// /archives/%post_id% the last segment is the post id, with
			// /%postname%.html it carries a suffix. The slug alone then finds
			// no post, while the display path does match on the permalink.
			if ( '' === $context['slug_pattern'] || 1 !== preg_match( $context['slug_pattern'], $slug, $slug_parts ) ) {
				continue;
			}

			$post_name = $slug_parts['name'] ?? '';
			if ( '' !== $post_name && $post_name !== $slug ) {
				$slug_to_dict_items[ $post_name ][]               = $item;
				$slug_to_dict_items[ strtolower( $post_name ) ][] = $item;
			}

			$post_id = (int) ( $slug_parts['id'] ?? 0 );
			if ( $post_id > 0 ) {
				$id_to_dict_items[ $post_id ][] = $item;
			}
		}

		if ( empty( $slug_to_dict_items ) || empty( $context['types'] ) ) {
			return $negative_to_post;
		}

		$negative_to_post = $this->claim_dict_items_by_post_name( $slug_to_dict_items, $context['types'], $context['allowed_map'], $negative_to_post );
		return $this->claim_dict_items_by_post_id( $id_to_dict_items, $context['types'], $context['allowed_map'], $negative_to_post );
	}

	/**
	 * Claim dictionary items for the published posts whose post_name is one of their slugs.
	 *
	 * @param array<string, array<int, array<string, int|string>>> $slug_to_dict_items Dictionary items keyed by candidate slug.
	 * @param array<int, string>                                   $types              Post types to match.
	 * @param array<int, bool>                                     $allowed_map        Post IDs the list query is limited to, empty for no limit.
	 * @param array<int, int>                                      $negative_to_post   Map built so far.
	 * @return array<int, int> Map of negative dictionary ID => target WP post ID.
	 */
	private function claim_dict_items_by_post_name( array $slug_to_dict_items, array $types, array $allowed_map, array $negative_to_post ): array {
		global $wpdb;

		$unique_slugs = array_values( array_unique( array_map( 'strval', array_keys( $slug_to_dict_items ) ) ) );

		// Query published posts matching any candidate slug in bounded chunks.
		foreach ( array_chunk( $unique_slugs, 200 ) as $slug_chunk ) {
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

			if ( empty( $post_rows ) || ! is_array( $post_rows ) ) {
				continue;
			}

			foreach ( $post_rows as $post_row ) {
				$matched_slug = (string) $post_row['post_name'];
				$candidates   = array_merge(
					$slug_to_dict_items[ $matched_slug ] ?? [],
					$slug_to_dict_items[ strtolower( $matched_slug ) ] ?? []
				);

				$negative_to_post = $this->claim_dict_items_for_post( (int) $post_row['ID'], $candidates, $negative_to_post, $allowed_map );
			}
		}

		return $negative_to_post;
	}

	/**
	 * Claim dictionary items for the published posts whose id is the last segment of their url.
	 *
	 * @param array<int, array<int, array<string, int|string>>> $id_to_dict_items Dictionary items keyed by candidate post id.
	 * @param array<int, string>                                $types            Post types to match.
	 * @param array<int, bool>                                  $allowed_map      Post IDs the list query is limited to, empty for no limit.
	 * @param array<int, int>                                   $negative_to_post Map built so far.
	 * @return array<int, int> Map of negative dictionary ID => target WP post ID.
	 */
	private function claim_dict_items_by_post_id( array $id_to_dict_items, array $types, array $allowed_map, array $negative_to_post ): array {
		global $wpdb;

		// Query published posts whose id is the last url segment, in bounded chunks.
		foreach ( $this->chunk_ids_for_in_list( array_keys( $id_to_dict_items ) ) as $id_chunk ) {
			$id_placeholders   = implode( ',', array_fill( 0, count( $id_chunk ), '%d' ) );
			$type_placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$params            = array_merge( $id_chunk, $types );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$matched_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE ID IN ({$id_placeholders}) AND post_type IN ({$type_placeholders}) AND post_status = 'publish'",
					$params
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

			foreach ( $matched_ids as $matched_id ) {
				$matched_id       = (int) $matched_id;
				$negative_to_post = $this->claim_dict_items_for_post( $matched_id, $id_to_dict_items[ $matched_id ] ?? [], $negative_to_post, $allowed_map );
			}
		}

		return $negative_to_post;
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
	 * Map the candidate dictionary rows whose url is the canonical permalink
	 * path of a post to that post. The canonical path is the authority: a
	 * candidate that only shares the slug or id with the post is left out.
	 *
	 * @param int                                   $post_id          Matched WP post ID.
	 * @param array<int, array<string, int|string>> $candidates       Dictionary items: dict_id, norm_url, path.
	 * @param array<int, int>                       $negative_to_post Map built so far.
	 * @param array<int, bool>                      $allowed_map      Post IDs the list query is limited to, empty for no limit.
	 * @return array<int, int> Map of negative dictionary ID => target WP post ID.
	 */
	private function claim_dict_items_for_post( int $post_id, array $candidates, array $negative_to_post, array $allowed_map ): array {
		if ( $post_id <= 0 || empty( $candidates ) ) {
			return $negative_to_post;
		}

		if ( ! empty( $allowed_map ) && ! isset( $allowed_map[ $post_id ] ) ) {
			return $negative_to_post;
		}

		$canonical_path = $this->canonical_page_path( $post_id );
		if ( '' === $canonical_path ) {
			return $negative_to_post;
		}

		$norm_canonical = strtolower( self::normalize_percent_encoding_hex( trim( $canonical_path, '/' ) ) );
		foreach ( $candidates as $candidate ) {
			$dict_id = (int) $candidate['dict_id'];
			if ( isset( $negative_to_post[ $dict_id ] ) ) {
				continue;
			}

			// Verify canonical path matches case-insensitively.
			$cand_path = strtolower( self::normalize_percent_encoding_hex( trim( (string) $candidate['path'], '/' ) ) );
			$cand_url  = strtolower( trim( (string) $candidate['norm_url'], '/' ) );
			if ( $cand_path === $norm_canonical || $cand_url === $norm_canonical ) {
				$negative_to_post[ $dict_id ] = $post_id;
			}
		}

		return $negative_to_post;
	}

	/**
	 * Resolve negative burst_page_urls.ID grain values belonging to each WP post ID.
	 *
	 * Covers posts whose permalink URL is tracked as an index or archive (page_id = 0
	 * in burst_page_urls, e.g. page_for_posts or CPT archive pages) as well as
	 * dictionary rows explicitly linked to the post ID. Ownership is guarded so a post
	 * never claims a dictionary row belonging to a different positive post ID.
	 *
	 * @param array<int, int> $post_ids WordPress post IDs.
	 * @return array<int, array<int, int>> Map of post_id => list of negative dictionary IDs.
	 */
	public static function get_negative_page_ids_for_posts( array $post_ids ): array {
		global $wpdb;

		$normalized_ids = self::filter_positive_ids( $post_ids );
		if ( empty( $normalized_ids ) ) {
			return [];
		}

		$negative_map = array_fill_keys( $normalized_ids, [] );
		$instance     = new self();
		if ( ! $instance->table_exists( 'burst_page_urls' ) ) {
			return $negative_map;
		}

		$dict_table         = $wpdb->prefix . 'burst_page_urls';
		$url_to_posts       = [];
		$lower_url_to_posts = [];
		$all_urls           = [];
		foreach ( $normalized_ids as $post_id ) {
			$path = $instance->canonical_page_path( $post_id );
			if ( '' === $path ) {
				continue;
			}

			foreach ( self::get_page_url_variants( $path ) as $variant ) {
				$url_to_posts[ $variant ][ $post_id ]                     = true;
				$lower_url_to_posts[ strtolower( $variant ) ][ $post_id ] = true;
				$all_urls[ $variant ]                                     = true;
			}
		}

		// 1. Rows explicitly assigned to these post IDs.
		foreach ( $instance->chunk_ids_for_in_list( $normalized_ids ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$rows = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$wpdb->prepare( "SELECT ID, page_id FROM {$dict_table} WHERE page_id IN ({$placeholders})", $chunk ),
				ARRAY_A
			);

			if ( ! is_array( $rows ) ) {
				continue;
			}

			foreach ( $rows as $row ) {
				$row_post_id = (int) $row['page_id'];
				if ( isset( $negative_map[ $row_post_id ] ) ) {
					$negative_map[ $row_post_id ][] = - (int) $row['ID'];
				}
			}
		}

		// 2. Rows matching the permalink paths (including unclaimed page_id = 0 archive URLs).
		if ( ! empty( $all_urls ) ) {
			foreach ( $instance->lookup_page_dictionary_rows_by_urls( array_keys( $all_urls ) ) as $row ) {
				$row_url     = (string) $row['page_url'];
				$row_post_id = (int) $row['page_id'];
				$neg_id      = - (int) $row['ID'];

				$matched_posts = $url_to_posts[ $row_url ] ?? $lower_url_to_posts[ strtolower( $row_url ) ] ?? [];
				foreach ( array_keys( $matched_posts ) as $target_post_id ) {
					// Never steal dictionary rows already claimed by another post ID.
					if ( 0 === $row_post_id || $target_post_id === $row_post_id ) {
						$negative_map[ $target_post_id ][] = $neg_id;
					}
				}
			}
		}

		foreach ( $negative_map as $post_id => $neg_ids ) {
			$negative_map[ $post_id ] = array_values( array_unique( $neg_ids ) );
		}

		return $negative_map;
	}

	/**
	 * Get the pageviews in a time range for a single post using full dictionary resolution.
	 *
	 * Used by admin columns and the logged-in admin toolbar.
	 *
	 * @param int $post_id WordPress post ID.
	 * @param int $start   Start timestamp.
	 * @param int $end     End timestamp.
	 */
	public static function get_post_pageviews( int $post_id, int $start = 0, int $end = 0 ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}

		$counts = self::get_posts_pageviews_batch( [ $post_id ], $start, $end );
		return $counts[ $post_id ] ?? 0;
	}

	/**
	 * Batch-fetch pageview counts for multiple WP post IDs in one dictionary
	 * pass and one grouped statistics query.
	 *
	 * @param array<int, int> $post_ids WordPress post IDs.
	 * @param int             $start    Range start UNIX timestamp (0 defaults to 30 days before $end when $end is 0).
	 * @param int             $end      Range end UNIX timestamp (0 defaults to end of today).
	 * @return array<int, int> Map of post_id => total pageviews.
	 */
	public static function get_posts_pageviews_batch( array $post_ids, int $start = 0, int $end = 0 ): array {
		[ $start, $end ] = self::normalize_pageview_range( $start, $end );
		$normalized_ids  = self::filter_positive_ids( $post_ids );

		if ( empty( $normalized_ids ) ) {
			return [];
		}

		$blog_id     = get_current_blog_id();
		$results     = [];
		$missing_ids = [];
		foreach ( $normalized_ids as $post_id ) {
			$cache_key = "{$blog_id}:{$post_id}:{$start}:{$end}";
			if ( isset( self::$post_pageviews_cache[ $cache_key ] ) ) {
				$results[ $post_id ] = self::$post_pageviews_cache[ $cache_key ];
			} else {
				$missing_ids[]       = $post_id;
				$results[ $post_id ] = 0;
			}
		}

		if ( empty( $missing_ids ) ) {
			return $results;
		}

		$negative_map = self::get_negative_page_ids_for_posts( $missing_ids );
		$grain_ids    = $missing_ids;
		foreach ( $negative_map as $neg_ids ) {
			foreach ( $neg_ids as $neg_id ) {
				$grain_ids[] = $neg_id;
			}
		}

		$instance        = new self();
		$counts_by_grain = $instance->query_statistics_page_counts_by_grain_ids( $grain_ids, $start, $end );

		$legacy_url_counts = [];
		$post_url_variants = [];
		if ( ! $instance->page_dictionary_ready() ) {
			$all_variants = [];
			foreach ( $missing_ids as $post_id ) {
				$path = $instance->canonical_page_path( $post_id );
				if ( '' === $path ) {
					continue;
				}
				$variants                      = self::get_page_url_variants( $path );
				$post_url_variants[ $post_id ] = $variants;
				foreach ( $variants as $variant ) {
					$all_variants[ $variant ] = true;
				}
			}

			if ( ! empty( $all_variants ) ) {
				$legacy_url_counts = $instance->query_legacy_unmapped_url_counts( array_keys( $all_variants ), $start, $end );
			}
		}

		foreach ( $missing_ids as $post_id ) {
			$total = $counts_by_grain[ $post_id ] ?? 0;
			foreach ( $negative_map[ $post_id ] ?? [] as $neg_id ) {
				$total += $counts_by_grain[ $neg_id ] ?? 0;
			}

			if ( ! empty( $post_url_variants[ $post_id ] ) ) {
				$total += $instance->sum_matched_url_counts( $legacy_url_counts, $post_url_variants[ $post_id ] );
			}

			$results[ $post_id ]                      = $total;
			$cache_key                                = "{$blog_id}:{$post_id}:{$start}:{$end}";
			self::$post_pageviews_cache[ $cache_key ] = $total;
		}

		return $results;
	}

	/**
	 * Get pageviews in a time range for an archive or path URL stored under a
	 * negative burst_page_urls dictionary ID (or canonical post ID).
	 *
	 * @param string $page_url URL or path.
	 * @param int    $start    Start timestamp.
	 * @param int    $end      End timestamp.
	 */
	public static function get_url_pageviews( string $page_url, int $start = 0, int $end = 0 ): int {
		[ $start, $end ] = self::normalize_pageview_range( $start, $end );

		$parsed_path = wp_parse_url( $page_url, PHP_URL_PATH );
		$path        = is_string( $parsed_path ) && '' !== $parsed_path ? $parsed_path : $page_url;
		$variants    = self::get_page_url_variants( $path );
		if ( empty( $variants ) ) {
			return 0;
		}

		$cache_key = get_current_blog_id() . ':' . trailingslashit( $path ) . ":{$start}:{$end}";
		if ( isset( self::$url_pageviews_cache[ $cache_key ] ) ) {
			return self::$url_pageviews_cache[ $cache_key ];
		}

		$instance  = new self();
		$grain_ids = [];
		foreach ( $instance->lookup_page_dictionary_rows_by_urls( $variants ) as $row ) {
			$grain_ids[] = - (int) $row['ID'];
			if ( (int) $row['page_id'] > 0 && 1 === (int) $row['is_canonical'] ) {
				$grain_ids[] = (int) $row['page_id'];
			}
		}

		$total = 0;
		if ( ! empty( $grain_ids ) ) {
			$counts_by_grain = $instance->query_statistics_page_counts_by_grain_ids( $grain_ids, $start, $end );
			foreach ( $counts_by_grain as $count ) {
				$total += $count;
			}
		}

		if ( ! $instance->page_dictionary_ready() ) {
			$legacy_url_counts = $instance->query_legacy_unmapped_url_counts( $variants, $start, $end );
			$total            += $instance->sum_matched_url_counts( $legacy_url_counts, $variants );
		}

		self::$url_pageviews_cache[ $cache_key ] = $total;

		return $total;
	}

	/**
	 * Fetch burst_page_urls dictionary rows matching a list of URL paths.
	 *
	 * @param array<int, string> $urls Relative URL paths.
	 * @return array<int, array<string, int|string>>
	 */
	public function lookup_page_dictionary_rows_by_urls( array $urls ): array {
		global $wpdb;

		$dict_table = $wpdb->prefix . 'burst_page_urls';
		if ( empty( $urls ) || ! $this->table_exists( 'burst_page_urls' ) ) {
			return [];
		}

		$unique_urls   = array_values(
			array_unique(
				array_filter(
					$urls,
					static function ( string $url ): bool {
						return '' !== $url;
					}
				)
			)
		);
		$has_canonical = $this->page_dictionary_ready() || $this->column_exists( 'burst_page_urls', 'is_canonical' );
		$select_cols   = $has_canonical ? 'ID, page_id, page_url, is_canonical' : 'ID, page_id, page_url';
		$collected     = [];
		foreach ( array_chunk( $unique_urls, 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$rows = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$wpdb->prepare( "SELECT {$select_cols} FROM {$dict_table} WHERE page_url IN ({$placeholders})", $chunk ),
				ARRAY_A
			);

			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					if ( ! $has_canonical ) {
						$row['is_canonical'] = 1;
					}
					$collected[] = $row;
				}
			}
		}

		return $collected;
	}

	/**
	 * Query grouped pageview counts by burst_statistics.page_id grain values through Query_Executor.
	 *
	 * @param array<int, int> $grain_ids Positive WP post IDs or negative burst_page_urls.ID values.
	 * @param int             $start     Start timestamp.
	 * @param int             $end       End timestamp.
	 * @return array<int, int> Map of grain_id => count.
	 */
	public function query_statistics_page_counts_by_grain_ids( array $grain_ids, int $start, int $end ): array {
		global $wpdb;

		if ( ! $this->table_exists( 'burst_statistics' ) ) {
			return [];
		}

		$unique_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $grain_ids ),
					static function ( int $id ): bool {
						return 0 !== $id;
					}
				)
			)
		);

		if ( empty( $unique_ids ) ) {
			return [];
		}

		$timeout_ms = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$counts     = [];

		foreach ( $this->chunk_ids_for_in_list( $unique_ids ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$params       = array_merge( $chunk, [ $start, $end ] );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				"SELECT page_id, COUNT(*) AS total_views FROM {$wpdb->prefix}burst_statistics WHERE page_id IN ({$placeholders}) AND time >= %d AND time <= %d GROUP BY page_id",
				$params
			);
			$sql = $this->add_query_timeout_hint( (string) $sql, $timeout_ms );

			$rows = Query_Executor::create()
				->fingerprint( 'fe_post_views' )
				->cache_ttl( HOUR_IN_SECONDS )
				->timeout_ms( $timeout_ms )
				->run( $sql, 'get' );

			if ( ! is_array( $rows ) ) {
				continue;
			}

			foreach ( $rows as $row ) {
				if ( is_object( $row ) ) {
					$counts[ (int) $row->page_id ] = (int) $row->total_views;
				}
			}
		}

		return $counts;
	}

	/**
	 * Fallback count for legacy unbackfilled rows where page_id = 0 and page_url matches.
	 *
	 * @param array<int, string> $urls  Candidate URL paths.
	 * @param int                $start Start timestamp.
	 * @param int                $end   End timestamp.
	 * @return array<string, int> Map of page_url => count.
	 */
	public function query_legacy_unmapped_url_counts( array $urls, int $start, int $end ): array {
		global $wpdb;

		if ( empty( $urls ) || ! $this->table_exists( 'burst_statistics' ) || ! $this->column_exists( 'burst_statistics', 'page_url' ) ) {
			return [];
		}

		$timeout_ms = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$counts     = [];

		foreach ( array_chunk( array_values( array_unique( $urls ) ), 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$params       = array_merge( $chunk, [ $start, $end ] );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				"SELECT page_url, COUNT(*) AS total_views FROM {$wpdb->prefix}burst_statistics WHERE page_id = 0 AND page_type != '404' AND page_url IN ({$placeholders}) AND time >= %d AND time <= %d GROUP BY page_url",
				$params
			);
			$sql = $this->add_query_timeout_hint( (string) $sql, $timeout_ms );

			$rows = Query_Executor::create()
				->fingerprint( 'fe_legacy_views' )
				->cache_ttl( HOUR_IN_SECONDS )
				->timeout_ms( $timeout_ms )
				->run( $sql, 'get' );

			if ( ! is_array( $rows ) ) {
				continue;
			}

			foreach ( $rows as $row ) {
				if ( is_object( $row ) ) {
					$counts[ (string) $row->page_url ] = (int) $row->total_views;
				}
			}
		}

		return $counts;
	}

	/**
	 * Sum URL counts across stored DB URL keys matching any of the given variants at most once per stored key.
	 *
	 * @param array<string, int> $counts_by_url URL-keyed count map from GROUP BY page_url.
	 * @param array<int, string> $variants      Candidate URL path variants.
	 */
	public function sum_matched_url_counts( array $counts_by_url, array $variants ): int {
		if ( empty( $counts_by_url ) || empty( $variants ) ) {
			return 0;
		}

		$lower_variants = [];
		foreach ( $variants as $variant ) {
			$lower_variants[ strtolower( $variant ) ] = true;
		}

		$total = 0;
		foreach ( $counts_by_url as $stored_url => $count ) {
			if ( isset( $lower_variants[ strtolower( (string) $stored_url ) ] ) ) {
				$total += $count;
			}
		}

		return $total;
	}
}
