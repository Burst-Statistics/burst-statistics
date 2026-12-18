<?php
namespace Burst\Frontend;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

/**
 * One rule for the trailing slash of a page path, so /pricing and /pricing/ count as one page.
 */
class Page_Path {

	/**
	 * Whether the last segment of a path has a file extension, such as robots.txt or sitemap.xml.
	 *
	 * Uses strrchr() instead of pathinfo(), so a version number like /v2.1/ in an earlier segment is not an extension.
	 *
	 * @param string $path Path, without query string.
	 * @return bool True when the last segment ends in a dot followed by at least one character.
	 */
	public static function has_file_extension( string $path ): bool {
		$last_segment = basename( $path );
		if ( false === strpos( $last_segment, '.' ) ) {
			return false;
		}

		return '' !== ltrim( (string) strrchr( $last_segment, '.' ), '.' );
	}

	/**
	 * Add a trailing slash to a page path, unless it points to a file.
	 *
	 * @param string $path Path that starts with a slash, without query string.
	 * @return string The path ending in a slash, or unchanged for a file or a value that is not a path.
	 */
	public static function with_trailing_slash( string $path ): string {
		if ( '' === $path || '/' !== $path[0] || self::has_file_extension( $path ) ) {
			return $path;
		}

		return trailingslashit( $path );
	}
}
