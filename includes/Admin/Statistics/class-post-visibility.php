<?php
/**
 * Post visibility.
 *
 * @package Burst\Admin\Statistics
 */
namespace Burst\Admin\Statistics;

use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || die();

/**
 * Class Post_Visibility - the single source for which pages a list may show.
 *
 * Statistics store the path of every page that was requested. A logged-in
 * editor who views a private post is tracked, and a logged-out request for
 * that post is stored as a 404 with the real path. Neither path is meant for
 * someone without a login on the site, so every list of pages a share link
 * viewer can reach leaves out posts that are not publicly viewable (private,
 * draft, pending, scheduled, trashed).
 *
 * The set of such posts that have traffic is resolved once per request from
 * the small page dictionary and written into the query as literal values:
 * the statistics query stays the same index scan, and when the site has no
 * such posts the query does not change at all. Rows without a post (page id
 * 0 or a negative dictionary id) and rows of deleted posts always stay in.
 *
 * The current status counts, not the status at the time of the hit: a page
 * that was public once and is a draft now is left out as well.
 */
class Post_Visibility {
	use Database_Helper;

	/**
	 * Longest literal list written into a query, in characters. Hosts cap the
	 * query length (WP Engine never runs a query over ~16,000 characters), and
	 * one query can carry the id list and the url list twice each: in the
	 * query itself and in the EXISTS subquery of its filters. A longer list
	 * becomes a subquery on the page dictionary.
	 */
	private const MAX_LIST_LENGTH = 3000;

	/**
	 * Slugs looked up per query when matching url-only rows: the IN list
	 * stays far below the query length cap.
	 */
	private const SLUG_CHUNK_SIZE = 100;

	/**
	 * Post types without a url of their own on the site. A post of such a
	 * type neither hides a path nor owns one: an attachment or a reusable
	 * block can carry the slug of a private post. A fixed list, as a Burst
	 * REST request does not load the plugins that register post types, so
	 * is_post_type_viewable() cannot decide.
	 */
	private const POST_TYPES_WITHOUT_URL = [
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
		'wp_font_family',
		'wp_font_face',
		// Shop records: the title of a coupon is its code, an order or
		// payment title names the customer. A variation's title holds the
		// name of its parent product, which may be private.
		'product_variation',
		'shop_coupon',
		'shop_order',
		'shop_order_refund',
		'shop_order_placehold',
		'shop_subscription',
		'edd_payment',
		'edd_discount',
		'edd_log',
	];

	/**
	 * Per-request memo of the non-public pages with traffic, per blog.
	 *
	 * @var array<int, array{ids: int[], urls: string[]}>
	 */
	private static array $hidden_pages = [];

	/**
	 * Per-request memo of is_public_page_path(), per blog and path.
	 *
	 * @var array<int, array<string, bool>>
	 */
	private static array $public_paths = [];

	/**
	 * Whether this instance leaves out non-public posts whoever the request is for.
	 */
	private bool $is_public_only = false;

	/**
	 * Create an instance.
	 */
	public static function create(): self {
		return new self();
	}

	/**
	 * Create an instance that leaves out non-public posts for any request,
	 * and whose filter_rows() keeps only bare paths of the home page and of
	 * publicly viewable posts. For data that leaves the site, such as a
	 * prompt to an external AI provider, where the current user's access
	 * says nothing about the recipient.
	 */
	public static function create_public_only(): self {
		$visibility                 = new self();
		$visibility->is_public_only = true;
		return $visibility;
	}

	/**
	 * Forget the pages resolved earlier in this request. For tests, and for
	 * code that changes a post status and lists pages in the same request.
	 */
	public static function flush(): void {
		self::$hidden_pages = [];
		self::$public_paths = [];
	}

	/**
	 * Whether lists leave out posts that are not publicly viewable for the
	 * current request: a share link viewer, or an instance made with
	 * create_public_only().
	 */
	public function is_restricted(): bool {
		return $this->is_public_only || self::is_shareable_link_viewer();
	}

	/**
	 * Whether a post is one the current request may see in a list.
	 *
	 * @param \WP_Post $post The post a list is about to show.
	 */
	public function is_visible_post( \WP_Post $post ): bool {
		return ! $this->is_restricted() || in_array( $post->post_status, $this->get_publicly_viewable_post_statuses(), true );
	}

	/**
	 * Whether the current user may see the details of a post: its title,
	 * author, dates, length and revisions. Page detail endpoints take any post
	 * id from the request, and the view capability can be given to a role
	 * that may not read private posts or drafts.
	 *
	 * The post type must have a url of its own and be public, so a privacy
	 * request (its title is an email address) or a reusable block never
	 * shows. A type that a plugin registers is not registered on a Burst REST
	 * request when the REST optimizer skips the plugin, so whether it is public
	 * and which capabilities it uses are unknown. Shop records such as
	 * coupons and orders are listed in POST_TYPES_WITHOUT_URL. A published
	 * post is shown to users who may edit the posts of others, the
	 * capability core maps read_post to for a type it does not know; any
	 * other status only to users who manage the site, because the type may
	 * guard it with a capability an editor lacks (read_private_products).
	 * Checking capabilities directly avoids core's _doing_it_wrong notice.
	 *
	 * @param \WP_Post $post The post whose details a response is about to show.
	 * @return bool True when the details may be shown.
	 */
	public function is_readable_post( \WP_Post $post ): bool {
		if ( in_array( $post->post_type, self::POST_TYPES_WITHOUT_URL, true ) ) {
			return false;
		}

		$post_type = get_post_type_object( $post->post_type );
		if ( null === $post_type ) {
			// The type's own capabilities are unknown, and the request decides
			// which plugins load: a private WooCommerce product needs
			// read_private_products, which an editor lacks. Only a published
			// post falls back to core's mapping; anything else is left to users
			// who manage the site.
			return is_post_status_viewable( $post->post_status )
				? current_user_can( 'edit_others_posts' )
				: current_user_can( 'manage_options' );
		}

		if ( ! is_post_type_viewable( $post_type ) ) {
			return false;
		}

		return is_post_status_viewable( $post->post_status ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether the current user may see the details of the post with this id,
	 * by the rules of is_readable_post().
	 *
	 * @param int $post_id WP post id.
	 * @return bool False when no post has this id.
	 */
	public function is_readable_post_id( int $post_id ): bool {
		$post = get_post( $post_id );
		return $post instanceof \WP_Post && $this->is_readable_post( $post );
	}

	/**
	 * SQL condition that leaves the non-public posts out of a query, for the
	 * columns the query has. Both column names are fixed by the caller, never
	 * request data.
	 *
	 * Pass the url column only for a query that reads the url string anyway
	 * (404 hits carry no post id): a query that groups on the page id must
	 * stay a scan on that index.
	 *
	 * The result holds no '%' and can be passed to wpdb::prepare() or
	 * Query::where_raw() as it is.
	 *
	 * @param string $page_id_column  Qualified column holding the WP post id, '' when the query has none.
	 * @param string $page_url_column Qualified column holding the url path, '' to match on the post id only.
	 * @return string SQL without a leading AND, '' when nothing has to be left out.
	 */
	public function get_sql( string $page_id_column, string $page_url_column = '' ): string {
		$conditions = [];
		if ( '' !== $page_id_column ) {
			$conditions[] = $this->get_page_id_sql( $page_id_column );
		}
		if ( '' !== $page_url_column ) {
			$conditions[] = $this->get_page_url_sql( $page_url_column );
		}

		return implode( ' AND ', array_filter( $conditions, static fn( string $condition ): bool => '' !== $condition ) );
	}

	/**
	 * Drop the rows whose url belongs to a non-public post, for a list that
	 * only has urls. Two checks: the urls the page dictionary holds for such
	 * posts, and the slug of the post for a path that was only ever requested
	 * logged out and so never reached the dictionary.
	 *
	 * The slug check is a best effort. A path that a publicly viewable post
	 * owns always stays, so a private post that shares its slug with a
	 * published one is not caught; that includes a published post of a
	 * plugin's post type without a url (a form, a booking), which the fixed
	 * list of such types cannot know. It also misses permalinks with an
	 * extension, sub-paths of the post (a feed, a page number), old slugs and
	 * trashed posts (core renames their slug). And it drops a url no post
	 * owns that ends in the slug of a non-public post, such as a category
	 * archive or an attachment page with that name.
	 *
	 * Paths are compared decoded and without case and accents (see fold()):
	 * a slug is stored percent-encoded, a crawler path decoded, and a hit
	 * with whatever case the visitor typed.
	 *
	 * @param array<int, array<string, mixed>|object> $rows Rows that carry a url path.
	 * @param string                                  $key  The field holding the url path.
	 * @return array<int, array<string, mixed>|object> The rows that stay, reindexed.
	 */
	public function filter_rows( array $rows, string $key = 'page_url' ): array {
		if ( empty( $rows ) || ! $this->is_restricted() ) {
			return $rows;
		}

		// With network-wide tracking no row can be tied to a post of this site.
		// A share link keeps the rows (a documented limit); data that leaves the
		// site gets none, since no row can be confirmed to be public.
		if ( ! $this->page_ids_identify_posts() ) {
			return $this->is_public_only ? [] : $rows;
		}

		$hidden_urls = array_flip( array_map( [ $this, 'fold' ], $this->get_hidden_pages()['urls'] ) );
		$paths       = [];
		foreach ( $rows as $index => $row ) {
			$path = (string) ( is_object( $row ) ? ( $row->$key ?? '' ) : ( $row[ $key ] ?? '' ) );
			if ( isset( $hidden_urls[ $this->fold( $path ) ] ) ) {
				unset( $rows[ $index ] );
				continue;
			}
			$paths[ $index ] = $path;
		}

		foreach ( $this->get_indexes_matching_non_public_slug( $paths ) as $index ) {
			unset( $rows[ $index ] );
		}

		// Data that leaves the site keeps only what is known to be public: the
		// checks above drop known non-public pages, but an imported or
		// unmatched url would pass them with its query string.
		if ( $this->is_public_only ) {
			foreach ( $rows as $index => $row ) {
				if ( ! $this->is_public_page_path( $paths[ $index ] ) ) {
					unset( $rows[ $index ] );
				}
			}
		}

		return array_values( $rows );
	}

	/**
	 * Whether a url is a bare path of this site's home page or of a publicly
	 * viewable post. A path with a query string, fragment, host or anything
	 * outside printable ASCII is refused, as is a path no post owns (an
	 * archive, a search, a removed page), since nothing confirms it is public.
	 * Memoized per path for the request.
	 *
	 * @param string $path Url path.
	 * @return bool Whether the path may leave the site.
	 */
	private function is_public_page_path( string $path ): bool {
		$blog_id = get_current_blog_id();
		if ( isset( self::$public_paths[ $blog_id ][ $path ] ) ) {
			return self::$public_paths[ $blog_id ][ $path ];
		}

		$is_bare_path = 1 === preg_match( '#^/(?!/)[\x21-\x7E]*$#', $path ) && false === strpbrk( $path, '?#' );
		$post_id      = $is_bare_path ? url_to_postid( $this->get_home_origin() . $path ) : 0;
		$home_path    = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$is_home      = $is_bare_path && trim( $path, '/' ) === $home_path;

		if ( $post_id > 0 ) {
			$post      = get_post( $post_id );
			$is_public = $post instanceof \WP_Post
				&& ! in_array( $post->post_type, self::POST_TYPES_WITHOUT_URL, true )
				&& in_array( $post->post_status, $this->get_publicly_viewable_post_statuses(), true );
		} else {
			// The home page of a site that lists its latest posts has no post.
			$is_public = $is_home;
		}

		self::$public_paths[ $blog_id ][ $path ] = $is_public;
		return $is_public;
	}

	/**
	 * The scheme, host and port of the home url, to turn a tracked path into
	 * a url that url_to_postid() accepts.
	 *
	 * @return string Origin such as https://example.com:8080, without a trailing slash.
	 */
	private function get_home_origin(): string {
		$home = wp_parse_url( home_url() );
		$port = isset( $home['port'] ) ? ':' . $home['port'] : '';

		return ( $home['scheme'] ?? 'http' ) . '://' . ( $home['host'] ?? '' ) . $port;
	}

	/**
	 * Whether a single url may be shown, by the same checks as filter_rows().
	 *
	 * @param string $page_url Url path.
	 */
	public function is_visible_url( string $page_url ): bool {
		// A path from the request is matched to the stored hits by the url
		// column's collation, which treats many characters as equal that no
		// comparison here can list (a fullwidth letter, a zero-width space).
		// A stored hit path is ASCII, so a path with anything else can only
		// be an attempt at such a variant.
		if ( $this->is_restricted() && 1 === preg_match( '/[^\x21-\x7E]/', $page_url ) ) {
			return false;
		}

		return [] !== $this->filter_rows( [ [ 'page_url' => $page_url ] ] );
	}

	/**
	 * The condition on the post id column.
	 *
	 * @param string $column Qualified column holding the WP post id.
	 * @return string SQL, '' when nothing has to be left out.
	 */
	private function get_page_id_sql( string $column ): string {
		if ( ! $this->is_restricted() || ! $this->page_ids_identify_posts() ) {
			return '';
		}

		global $wpdb;
		$statuses = $this->get_quoted_viewable_statuses();

		// Until the dictionary is complete it does not know every page with
		// traffic, so the posts table decides.
		if ( ! $this->page_dictionary_ready() ) {
			return "{$column} NOT IN ( SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ( {$statuses} ) )";
		}

		$ids = $this->get_hidden_pages()['ids'];
		if ( empty( $ids ) ) {
			return '';
		}

		$list = implode( ',', $ids );
		if ( strlen( $list ) <= self::MAX_LIST_LENGTH ) {
			return "{$column} NOT IN ( {$list} )";
		}

		return "{$column} NOT IN ( SELECT page_urls.page_id FROM {$wpdb->prefix}burst_page_urls page_urls INNER JOIN {$wpdb->posts} posts ON posts.ID = page_urls.page_id WHERE posts.post_status NOT IN ( {$statuses} ) )";
	}

	/**
	 * The condition on the url column.
	 *
	 * @param string $column Qualified column holding the url path.
	 * @return string SQL, '' when nothing has to be left out.
	 */
	private function get_page_url_sql( string $column ): string {
		if ( ! $this->is_restricted() || ! $this->page_ids_identify_posts() ) {
			return '';
		}

		$urls = $this->get_hidden_pages()['urls'];
		if ( empty( $urls ) ) {
			return '';
		}

		// esc_sql() also replaces '%' with wpdb's placeholder token, so the
		// list survives a later prepare().
		$list = "'" . implode( "','", array_map( static fn( string $url ): string => esc_sql( $url ), $urls ) ) . "'";
		if ( strlen( $list ) <= self::MAX_LIST_LENGTH ) {
			return "{$column} NOT IN ( {$list} )";
		}

		global $wpdb;
		$statuses = $this->get_quoted_viewable_statuses();

		return "{$column} NOT IN ( SELECT page_urls.page_url FROM {$wpdb->prefix}burst_page_urls page_urls INNER JOIN {$wpdb->posts} posts ON posts.ID = page_urls.page_id WHERE posts.post_status NOT IN ( {$statuses} ) )";
	}

	/**
	 * The posts with traffic that are not publicly viewable: their ids and
	 * every url the page dictionary holds for them (an old slug stays tied to
	 * the post id). One query on the dictionary with a primary key lookup per
	 * row, memoized for the request. Not cached across requests: the status
	 * list differs per request type (a Burst REST request does not load the
	 * plugins that register extra statuses), so a shared entry would depend
	 * on who filled it.
	 *
	 * @return array{ids: int[], urls: string[]}
	 */
	private function get_hidden_pages(): array {
		$blog_id = get_current_blog_id();
		if ( isset( self::$hidden_pages[ $blog_id ] ) ) {
			return self::$hidden_pages[ $blog_id ];
		}

		$hidden = [
			'ids'  => [],
			'urls' => [],
		];
		if ( ! $this->table_exists( 'burst_page_urls' ) ) {
			self::$hidden_pages[ $blog_id ] = $hidden;
			return $hidden;
		}

		global $wpdb;
		$statuses = $this->get_quoted_viewable_statuses();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table names, status names from core.
		$rows = $wpdb->get_results(
			"SELECT page_urls.page_id, page_urls.page_url FROM {$wpdb->prefix}burst_page_urls page_urls
			INNER JOIN {$wpdb->posts} posts ON posts.ID = page_urls.page_id
			WHERE page_urls.page_id > 0 AND posts.post_status NOT IN ( {$statuses} )",
			ARRAY_A
		);
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			$hidden['ids'][ (int) $row['page_id'] ] = (int) $row['page_id'];
			$hidden['urls'][]                       = (string) $row['page_url'];
		}
		$hidden['ids'] = array_values( $hidden['ids'] );

		self::$hidden_pages[ $blog_id ] = $hidden;
		return $hidden;
	}

	/**
	 * Whether a page id in the statistics table is a post of this site. With
	 * network-wide tracking the hits of every subsite land in the main site's
	 * table with the subsite's post ids, so an id does not say which post it
	 * is and no post can be left out on its status.
	 */
	private function page_ids_identify_posts(): bool {
		return ! ( is_multisite() && (bool) get_site_option( 'burst_track_network_wide' ) && self::is_networkwide_active() );
	}

	/**
	 * The publicly viewable post statuses as a quoted SQL list.
	 */
	private function get_quoted_viewable_statuses(): string {
		return "'" . implode( "','", array_map( static fn( string $status ): string => esc_sql( $status ), $this->get_publicly_viewable_post_statuses() ) ) . "'";
	}

	/**
	 * The rows whose path ends in the slug of a non-public post, and that no
	 * publicly viewable post owns: a published page that took over the slug
	 * of a draft keeps its row.
	 *
	 * Compared in PHP: the url and post_name columns can have different
	 * collations.
	 *
	 * @param array<int, string> $paths Url paths keyed by row index.
	 * @return int[] The indexes of the rows to drop.
	 */
	private function get_indexes_matching_non_public_slug( array $paths ): array {
		$indexes_by_slug = [];
		foreach ( $paths as $index => $path ) {
			$segments = explode( '/', trim( $path, '/' ) );
			$slug     = $this->fold( (string) end( $segments ) );
			if ( '' !== $slug ) {
				$indexes_by_slug[ $slug ][] = $index;
			}
		}

		global $wpdb;
		$viewable    = $this->get_publicly_viewable_post_statuses();
		$without_url = "'" . implode( "','", self::POST_TYPES_WITHOUT_URL ) . "'";
		$hidden      = [];
		$public      = [];
		// Looked up in the form core stores a slug in: lowercase, without
		// accents, anything outside ASCII percent-encoded. A numeric slug is an
		// int array key, so the keys are turned into strings first.
		$post_names = array_unique(
			array_filter(
				array_map( 'sanitize_title', array_map( 'strval', array_keys( $indexes_by_slug ) ) ),
				static fn( string $post_name ): bool => '' !== $post_name
			)
		);
		foreach ( array_chunk( $post_names, self::SLUG_CHUNK_SIZE ) as $slugs ) {
			$placeholders = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- fixed post type list, placeholders generated from the slug list.
			$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_type, post_parent, post_status FROM {$wpdb->posts} WHERE post_name IN ( {$placeholders} ) AND post_type NOT IN ( {$without_url} )", ...$slugs ), ARRAY_A );
			// phpcs:enable
			foreach ( (array) $posts as $post ) {
				$is_public = in_array( $post['post_status'], $viewable, true );
				foreach ( $indexes_by_slug[ $this->fold( (string) $post['post_name'] ) ] ?? [] as $index ) {
					if ( ! $this->path_belongs_to_post( $paths[ $index ], $post ) ) {
						continue;
					}
					if ( $is_public ) {
						$public[ $index ] = true;
					} else {
						$hidden[ $index ] = true;
					}
				}
			}
		}

		return array_keys( array_diff_key( $hidden, $public ) );
	}

	/**
	 * Whether a path whose last segment is a post's slug is that post's url.
	 * A page sits at its full parent/child path, so a published page with the
	 * same slug under another parent stays visible. Any other post type can
	 * sit below any permalink prefix, so there the slug decides.
	 *
	 * @param string               $path Url path.
	 * @param array<string, mixed> $post Row with ID, post_type and post_parent.
	 */
	private function path_belongs_to_post( string $path, array $post ): bool {
		if ( 'page' !== $post['post_type'] ) {
			return true;
		}

		$page_uri  = (string) get_page_uri( (int) $post['ID'] );
		$home_path = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		return $this->fold( trim( $path, '/' ) ) === $this->fold( trim( $home_path . '/' . $page_uri, '/' ) );
	}

	/**
	 * A path or slug in one comparable form: decoded, without accents and in
	 * lowercase. The same post is '%d1%81…' as a slug and in a tracked hit,
	 * 'с…' in a crawler path, and any case in a 404 hit.
	 *
	 * @param string $value Url path or slug.
	 */
	private function fold( string $value ): string {
		$value = remove_accents( rawurldecode( $value ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}
}
