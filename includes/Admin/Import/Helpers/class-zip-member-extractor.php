<?php
namespace Burst\Admin\Import\Helpers;

use ZipArchive;

defined( 'ABSPATH' ) || die();

/**
 * Reads single, expected members from an uploaded import archive.
 *
 * Import archives are user supplied, so they are never extracted as a whole:
 * ZipArchive::extractTo() writes every entry, including .php, .htaccess or
 * .user.ini files, into the web-accessible upload sandbox, where a web server
 * that runs PHP in uploads executes them. Only the member an adapter expects
 * is read, and it is written to a destination path the caller chooses, so the
 * archive never decides a file name on disk.
 */
class Zip_Member_Extractor {

	/**
	 * Find the first archive member whose name matches a pattern.
	 *
	 * Directory entries are skipped. Members are checked in archive order.
	 *
	 * @param string $zip_path Path to the zip archive.
	 * @param string $pattern  PCRE pattern the full member name must match.
	 * @return string The member name, or an empty string when none matches or the archive cannot be opened.
	 */
	public static function find_member( string $zip_path, string $pattern ): string {
		$zip = self::open( $zip_path );
		if ( null === $zip ) {
			return '';
		}

		$found = '';
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			if ( '' === $name || str_ends_with( $name, '/' ) ) {
				continue;
			}
			if ( 1 === preg_match( $pattern, $name ) ) {
				$found = $name;
				break;
			}
		}
		$zip->close();

		return $found;
	}

	/**
	 * Read the first bytes of an archive member without writing it to disk.
	 *
	 * @param string $zip_path Path to the zip archive.
	 * @param string $member   Exact member name.
	 * @param int    $bytes    Maximum number of bytes to read.
	 * @return string The bytes read, or an empty string when the member cannot be read.
	 */
	public static function read_member( string $zip_path, string $member, int $bytes ): string {
		$zip = self::open( $zip_path );
		if ( null === $zip ) {
			return '';
		}

		$content = '';
		$stream  = $zip->getStream( $member );
		if ( false !== $stream ) {
			// A corrupt member makes the zip stream emit a CRC warning, which would
			// end up in the REST response. The preview then gets the bytes read
			// before the damage, or an empty string when nothing could be read.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.PHP.NoSilencedErrors.Discouraged
			$raw = @fread( $stream, max( 1, $bytes ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $stream );
			$content = false !== $raw ? $raw : '';
		}
		$zip->close();

		return $content;
	}

	/**
	 * Stream one archive member to a destination file chosen by the caller.
	 *
	 * Overwrites the destination. On failure a partially written destination
	 * is removed, so callers never pick up a truncated file.
	 *
	 * @param string $zip_path    Path to the zip archive.
	 * @param string $member      Exact member name.
	 * @param string $destination Destination file path.
	 * @return bool True when the member was written to the destination.
	 */
	public static function extract_member( string $zip_path, string $member, string $destination ): bool {
		$zip = self::open( $zip_path );
		if ( null === $zip ) {
			return false;
		}

		$stream = $zip->getStream( $member );
		if ( false === $stream ) {
			$zip->close();
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out = fopen( $destination, 'wb' );
		if ( false === $out ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $stream );
			$zip->close();
			return false;
		}

		// A corrupt member makes the zip stream emit a CRC warning, which would
		// end up in the REST response; the false return already reports it.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$copied = @stream_copy_to_stream( $stream, $out );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $stream );
		$zip->close();

		if ( false === $copied ) {
			wp_delete_file( $destination );
			return false;
		}

		return true;
	}

	/**
	 * Open a zip archive for reading.
	 *
	 * @param string $zip_path Path to the zip archive.
	 * @return ZipArchive|null The opened archive, or null when ZipArchive is unavailable or the file is not a readable zip.
	 */
	private static function open( string $zip_path ): ?ZipArchive {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return null;
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::RDONLY ) ) {
			return null;
		}

		return $zip;
	}
}
