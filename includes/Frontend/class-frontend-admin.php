<?php
namespace Burst\Frontend;

use Burst\Admin\Posts\Post_Pageviews_Lookup;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class loads on the front-end (!is_admin()) for logged in users with Burst capability.
 */
class Frontend_Admin {
	use Admin_Helper;
	use Helper;

	/**
	 * Constructor
	 */
	public function init(): void {
		add_action( 'admin_bar_menu', [ $this, 'add_to_admin_bar_menu' ], 35 );
		add_action( 'admin_bar_menu', [ $this, 'add_top_bar_menu' ], 400 );
	}


	/**
	 * Add admin bar menu
	 */
	public function add_to_admin_bar_menu( \WP_Admin_Bar $wp_admin_bar ): void {
		if ( ! $this->user_can_view() || is_admin() ) {
			return;
		}

		// don't show on subsites if networkwide activated, and this is not the main site.
		if ( self::is_networkwide_active() && ! is_main_site() ) {
			return;
		}

		$wp_admin_bar->add_node(
			[
				'parent' => 'site-name',
				'id'     => 'burst-statistics',
				'title'  => __( 'Statistics', 'burst-statistics' ),
				'href'   => BURST_DASHBOARD_URL,
			]
		);
	}

	/**
	 * Add top bar menu for page views
	 */
	public function add_top_bar_menu( \WP_Admin_Bar $wp_admin_bar ): void {
		if ( is_admin() || ! $this->user_can_view() ) {
			return;
		}

		$burst_top_bar_post_types = apply_filters(
			'burst_top_bar_post_types',
			get_post_types( [ 'public' => true ] )
		);
		$allowed_post_types       = is_array( $burst_top_bar_post_types ) ? $burst_top_bar_post_types : [];
		if ( empty( $allowed_post_types ) ) {
			return;
		}

		$context = $this->resolve_top_bar_context( $allowed_post_types );
		if ( null === $context ) {
			return;
		}

		$count = $this->format_number_short( $context['count'] );
		$label = trim( wp_strip_all_tags( $context['label'] ) );

		$wp_admin_bar->add_menu(
			[
				'id'    => 'burst-front-end',
				// Translators: %s is the number of visitors, human-readable, e.g. 2.2k, or 1M.
				'title' => esc_html( sprintf( __( '%s Pageviews (30d)', 'burst-statistics' ), $count ) ),
				'meta'  => [
					// Translators: %s is the current page or archive label.
					'title' => sprintf( __( 'Pageviews for %s over the last 30 days.', 'burst-statistics' ), $label ),
				],
			]
		);

		$wp_admin_bar->add_menu(
			[
				'parent' => 'burst-front-end',
				'id'     => 'burst-statistics-context',
				// Translators: %s is the current page or archive label.
				'title'  => esc_html( sprintf( __( '%s — Last 30 days', 'burst-statistics' ), $label ) ),
			]
		);

		$wp_admin_bar->add_menu(
			[
				'parent' => 'burst-front-end',
				'id'     => 'burst-statistics-link',
				'title'  => __( 'Go to dashboard', 'burst-statistics' ),
				'href'   => BURST_DASHBOARD_URL,
			]
		);
	}

	/**
	 * Resolve the pageview count and human-readable label for the current frontend view.
	 *
	 * Uses the queried object (never global $post on archive views) so Posts pages,
	 * CPT archives, taxonomy archives, and singular posts show their own counts.
	 *
	 * @param array<int|string, string> $allowed_post_types Public post types enabled by burst_top_bar_post_types.
	 * @return array{count: int, label: string}|null Null when the current view should not render the top-bar menu.
	 */
	private function resolve_top_bar_context( array $allowed_post_types ): ?array {
		if ( is_search() || is_404() ) {
			return null;
		}

		// Check pure CPT archives before is_front_page() because e.g. WooCommerce Shop-as-front-page
		// sets both is_front_page() and is_post_type_archive('product') with is_page() === false.
		if ( is_post_type_archive() && ! is_tax() && ! is_category() && ! is_tag() && ! is_date() && ! is_author() ) {
			return $this->resolve_post_type_archive_top_bar_context( $allowed_post_types );
		}

		if ( is_singular() || ( is_front_page() && is_page() ) ) {
			return $this->resolve_singular_top_bar_context( $allowed_post_types );
		}

		if ( is_home() || is_front_page() ) {
			return $this->resolve_blog_index_top_bar_context( $allowed_post_types );
		}

		return $this->resolve_taxonomy_or_author_archive_context( $allowed_post_types );
	}

	/**
	 * Resolve top-bar context for singular posts, pages, and CPT entries.
	 *
	 * @param array<int|string, string> $allowed_post_types Allowed public post types.
	 * @return array{count: int, label: string}|null
	 */
	private function resolve_singular_top_bar_context( array $allowed_post_types ): ?array {
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			global $post;
			if ( $post instanceof \WP_Post ) {
				$post_id = (int) $post->ID;
			}
		}

		if ( $post_id <= 0 ) {
			return null;
		}

		$post_type = get_post_type( $post_id );
		if ( ! is_string( $post_type ) || ! in_array( $post_type, $allowed_post_types, true ) ) {
			return null;
		}

		$title = trim( (string) get_the_title( $post_id ) );
		if ( '' === $title ) {
			$title = (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
		}

		return [
			'count' => Post_Pageviews_Lookup::get_post_pageviews( $post_id ),
			'label' => '' !== $title ? $title : __( 'This page', 'burst-statistics' ),
		];
	}

	/**
	 * Resolve top-bar context for the Posts page (is_home) or root posts homepage.
	 *
	 * @param array<int|string, string> $allowed_post_types Allowed public post types.
	 * @return array{count: int, label: string}|null
	 */
	private function resolve_blog_index_top_bar_context( array $allowed_post_types ): ?array {
		if ( ! in_array( 'post', $allowed_post_types, true ) && ! in_array( 'page', $allowed_post_types, true ) ) {
			return null;
		}

		if ( is_home() ) {
			// WordPress retains page_for_posts in wp_options even after switching show_on_front
			// back to 'posts'; and when page_on_front is 0 in 'page' mode, '/' hits is_home()
			// with queried_object_id === 0 rather than $posts_page_id.
			$posts_page_id        = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts', 0 ) : 0;
			$is_active_posts_page = $posts_page_id > 0 && (int) get_queried_object_id() === $posts_page_id;
			$paged                = (int) get_query_var( 'paged' );
			if ( $is_active_posts_page && $paged < 2 ) {
				$title = trim( (string) get_the_title( $posts_page_id ) );
				return [
					'count' => Post_Pageviews_Lookup::get_post_pageviews( $posts_page_id ),
					'label' => '' !== $title ? $title : __( 'Posts page', 'burst-statistics' ),
				];
			}

			$fallback_url = $is_active_posts_page ? (string) get_permalink( $posts_page_id ) : home_url( '/' );
			if ( ( $is_active_posts_page && $this->is_query_string_archive_url( $fallback_url ) )
				|| ( $paged >= 2 && $this->is_query_string_archive_url() ) ) {
				return null;
			}

			$path         = $this->resolve_current_archive_path( $fallback_url, true );
			$default_name = ( is_front_page() || ! $is_active_posts_page )
				? __( 'Home', 'burst-statistics' )
				: __( 'Blog archive', 'burst-statistics' );
			$title        = $is_active_posts_page ? trim( (string) get_the_title( $posts_page_id ) ) : $default_name;

			return [
				'count' => '' !== $path ? Post_Pageviews_Lookup::get_url_pageviews( $path ) : 0,
				'label' => '' !== $title ? $title : $default_name,
			];
		}

		$path = $this->resolve_current_archive_path( home_url( '/' ), true );
		return [
			'count' => '' !== $path ? Post_Pageviews_Lookup::get_url_pageviews( $path ) : 0,
			'label' => __( 'Home', 'burst-statistics' ),
		];
	}

	/**
	 * Resolve top-bar context for custom post type archives (including colliding WP Pages).
	 *
	 * @param array<int|string, string> $allowed_post_types Allowed public post types.
	 * @return array{count: int, label: string}|null
	 */
	private function resolve_post_type_archive_top_bar_context( array $allowed_post_types ): ?array {
		$raw_post_type = get_query_var( 'post_type' );
		if ( is_array( $raw_post_type ) ) {
			$post_type = sanitize_key( (string) reset( $raw_post_type ) );
		} else {
			$post_type = sanitize_key( (string) $raw_post_type );
		}

		if ( '' === $post_type ) {
			$queried = get_queried_object();
			if ( $queried instanceof \WP_Post_Type ) {
				$post_type = sanitize_key( $queried->name );
			}
		}

		if ( '' !== $post_type && ! in_array( $post_type, $allowed_post_types, true ) ) {
			return null;
		}

		$archive_url = '' !== $post_type ? (string) get_post_type_archive_link( $post_type ) : '';
		if ( $this->is_query_string_archive_url( $archive_url ) ) {
			return null;
		}

		$paged = (int) get_query_var( 'paged' );
		if ( $paged < 2 && '' !== $archive_url ) {
			$matched_page_id = Post_Pageviews_Lookup::resolve_archive_url_to_post_id( $archive_url );
			if ( $matched_page_id > 0 ) {
				$title = trim( (string) get_the_title( $matched_page_id ) );
				return [
					'count' => Post_Pageviews_Lookup::get_post_pageviews( $matched_page_id ),
					'label' => '' !== $title ? $title : __( 'Archive', 'burst-statistics' ),
				];
			}
		}

		$path          = $this->resolve_current_archive_path( $archive_url );
		$archive_title = trim( (string) post_type_archive_title( '', false ) );
		if ( '' === $archive_title && '' !== $post_type ) {
			$post_type_object = get_post_type_object( $post_type );
			$archive_title    = $post_type_object instanceof \WP_Post_Type ? (string) $post_type_object->labels->name : '';
		}

		return [
			'count' => '' !== $path ? Post_Pageviews_Lookup::get_url_pageviews( $path ) : 0,
			'label' => '' !== $archive_title ? $archive_title : __( 'Archive', 'burst-statistics' ),
		];
	}

	/**
	 * Resolve top-bar context for taxonomy, author, or date archives.
	 *
	 * @param array<int|string, string> $allowed_post_types Allowed public post types.
	 * @return array{count: int, label: string}|null
	 */
	private function resolve_taxonomy_or_author_archive_context( array $allowed_post_types ): ?array {
		if ( is_category() || is_tag() || is_tax() ) {
			return $this->resolve_term_archive_top_bar_context( $allowed_post_types );
		}

		if ( is_author() ) {
			if ( ! in_array( 'post', $allowed_post_types, true ) ) {
				return null;
			}

			$author_id  = (int) get_queried_object_id();
			$author_url = $author_id > 0 ? get_author_posts_url( $author_id ) : '';
			if ( $this->is_query_string_archive_url( $author_url ) ) {
				return null;
			}

			$path = $this->resolve_current_archive_path( $author_url );
			$name = $author_id > 0 ? trim( (string) get_the_author_meta( 'display_name', $author_id ) ) : '';

			return [
				'count' => '' !== $path ? Post_Pageviews_Lookup::get_url_pageviews( $path ) : 0,
				'label' => '' !== $name ? $name : __( 'Author archive', 'burst-statistics' ),
			];
		}

		if ( is_date() ) {
			if ( ! in_array( 'post', $allowed_post_types, true ) || $this->is_query_string_archive_url() ) {
				return null;
			}

			$path  = $this->resolve_current_archive_path();
			$title = trim( (string) get_the_archive_title() );

			return [
				'count' => '' !== $path ? Post_Pageviews_Lookup::get_url_pageviews( $path ) : 0,
				'label' => '' !== $title ? $title : __( 'Archive', 'burst-statistics' ),
			];
		}

		return null;
	}

	/**
	 * Resolve top-bar context for category, tag, and custom taxonomy archives.
	 *
	 * @param array<int|string, string> $allowed_post_types Allowed public post types.
	 * @return array{count: int, label: string}|null
	 */
	private function resolve_term_archive_top_bar_context( array $allowed_post_types ): ?array {
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			$tax_object = get_taxonomy( $term->taxonomy );
			if ( $tax_object instanceof \WP_Taxonomy && empty( array_intersect( $tax_object->object_type, $allowed_post_types ) ) ) {
				return null;
			}
		} elseif ( ! in_array( 'post', $allowed_post_types, true ) ) {
			return null;
		}

		$term_url_raw = $term instanceof \WP_Term ? get_term_link( $term ) : '';
		$term_url     = is_string( $term_url_raw ) ? $term_url_raw : '';
		if ( $this->is_query_string_archive_url( $term_url ) ) {
			return null;
		}

		$path  = $this->resolve_current_archive_path( $term_url );
		$title = trim( (string) single_term_title( '', false ) );

		return [
			'count' => '' !== $path ? Post_Pageviews_Lookup::get_url_pageviews( $path ) : 0,
			'label' => '' !== $title ? $title : __( 'Archive', 'burst-statistics' ),
		];
	}

	/**
	 * Whether an archive resolves via query parameters (e.g. plain permalinks ?cat=3)
	 * rather than a dedicated URL path, in which case its path collapses to '/'.
	 */
	private function is_query_string_archive_url( string $canonical_url = '' ): bool {
		if ( '' !== $canonical_url ) {
			return '' !== (string) wp_parse_url( $canonical_url, PHP_URL_QUERY );
		}

		return '' === (string) get_option( 'permalink_structure', '' );
	}

	/**
	 * Determine the normalized request URL path for the current archive view.
	 */
	private function resolve_current_archive_path( string $fallback_url = '', bool $allow_home_path = false ): string {
		$resolved  = '';
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_norm = is_string( $home_path ) && '' !== $home_path ? trailingslashit( $home_path ) : '/';

		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			// Preserve percent-encoded UTF-8 sequences; sanitize_text_field() strips %xx octets.
			$request_uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
			if ( is_string( $request_path ) && '' !== $request_path ) {
				$resolved = trailingslashit( $request_path );
			}
		}

		if ( '' === $resolved && '' !== $fallback_url ) {
			$fallback_path = wp_parse_url( $fallback_url, PHP_URL_PATH );
			if ( is_string( $fallback_path ) && '' !== $fallback_path ) {
				$resolved = trailingslashit( $fallback_path );
			}
		}

		// A non-homepage archive (e.g. unredirected /?post_type=event&year=2026) whose
		// path collapses to home_url('/') must not adopt root homepage views.
		if ( '' !== $resolved && ! $allow_home_path && ! is_front_page() && $resolved === $home_norm ) {
			return '';
		}

		return $resolved;
	}
}
