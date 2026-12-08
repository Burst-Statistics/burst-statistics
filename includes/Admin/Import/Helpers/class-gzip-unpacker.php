<?php
namespace Burst\Admin\Import\Helpers;

defined( 'ABSPATH' ) || die();

/**
 * Class Gzip_Unpacker
 *
 * Decompresses a .gz file into a plain file in steps that fit a time budget, so a large
 * file never blocks a single request long enough to hit a PHP, FPM or proxy timeout.
 */
class Gzip_Unpacker {

	/**
	 * Compressed bytes inflated per read: deflate expands at most about 1032 times, so one read
	 * never holds more than about 16 MB of unpacked text in memory.
	 */
	private const READ_BYTES = 16384;

	/**
	 * Decompress a .gz source into $dest for up to $budget seconds, resuming after $written
	 * uncompressed bytes.
	 *
	 * Resuming re-inflates from the start of the stream, so the total decompression cost grows
	 * with the number of steps; the budget starts once the step is past what earlier steps wrote.
	 * With a budget of seconds that stays negligible for typical files and acceptable well into
	 * multi-GB territory.
	 *
	 * The end is only reached at a verified gzip trailer: a stream that stops before it is
	 * truncated, and gzread() would report that as the end. Concatenated members are unpacked
	 * one after another, as gzread() does. A source without the gzip magic bytes, such as a
	 * plain file with a .gz name, is copied as it is, as gzread() reads it.
	 *
	 * Side effect: writes to $dest, appending when $written is above zero.
	 *
	 * @param string $src       Source .gz path.
	 * @param string $dest      Destination uncompressed path.
	 * @param int    $written   Uncompressed bytes already written to $dest by earlier steps.
	 * @param float  $budget    Seconds to spend this step.
	 * @param int    $max_bytes Most bytes $dest may hold, so a small file that unpacks to a huge one cannot fill the disk; 0 for no limit.
	 * @return array{done: bool, written: int, too_large: bool}|null Whether the end was reached, the bytes written so far and whether the step stopped at $max_bytes, or null when a file cannot be opened or the stream is corrupt or truncated.
	 */
	public static function step( string $src, string $dest, int $written, float $budget, int $max_bytes = 0 ): ?array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$in = fopen( $src, 'rb' );
		if ( false === $in ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out = fopen( $dest, $written > 0 ? 'ab' : 'wb' );
		if ( false === $out ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $in );
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$is_gzip = "\x1f\x8b" === fread( $in, 2 );
		$result  = $is_gzip ? self::inflate( $in, $out, $written, $budget, $max_bytes ) : self::copy( $in, $out, $written, $budget, $max_bytes );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $in );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );

		return $result;
	}

	/**
	 * Inflate a gzip stream into $out (see step()).
	 *
	 * @param resource $in        Source handle.
	 * @param resource $out       Destination handle.
	 * @param int      $written   Uncompressed bytes earlier steps wrote.
	 * @param float    $budget    Seconds to spend.
	 * @param int      $max_bytes Most bytes $out may hold; 0 for no limit.
	 * @return array{done: bool, written: int, too_large: bool}|null Result, or null for a corrupt or truncated stream.
	 */
	private static function inflate( $in, $out, int $written, float $budget, int $max_bytes ): ?array {
		fseek( $in, 0 );
		$inflate = inflate_init( ZLIB_ENCODING_GZIP );
		$member  = 0;
		$skip    = $written;
		$start   = microtime( true );
		while ( false !== $inflate ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$chunk = fread( $in, self::READ_BYTES );
			if ( false === $chunk || '' === $chunk ) {
				// The file ends before the gzip trailer: truncated.
				return null;
			}
			// A corrupt stream returns false with a warning; the null result reports it.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$data = @inflate_add( $inflate, $chunk, ZLIB_SYNC_FLUSH );
			if ( false === $data ) {
				return null;
			}

			if ( $skip > 0 ) {
				$taken = min( $skip, strlen( $data ) );
				$data  = substr( $data, $taken );
				$skip -= $taken;
				$start = microtime( true );
			}
			if ( ! self::write( $out, $data, $written, $max_bytes ) ) {
				return self::result( false, $written, true );
			}

			if ( ZLIB_STREAM_END === inflate_get_status( $inflate ) ) {
				$member += inflate_get_read_len( $inflate );
				fseek( $in, $member );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( "\x1f\x8b" !== fread( $in, 2 ) ) {
					// Nothing, or no other member, follows the trailer: gzread() ignores such trailing bytes too.
					return self::result( true, $written, false );
				}
				fseek( $in, $member );
				$inflate = inflate_init( ZLIB_ENCODING_GZIP );
			}

			// Only after a write, so a step always adds to what earlier steps wrote.
			if ( '' !== $data && ( microtime( true ) - $start ) >= $budget ) {
				return self::result( false, $written, false );
			}
		}
		return null;
	}

	/**
	 * Copy a source that is not gzip-compressed into $out, from the offset earlier steps reached (see step()).
	 *
	 * @param resource $in        Source handle.
	 * @param resource $out       Destination handle.
	 * @param int      $written   Bytes earlier steps wrote.
	 * @param float    $budget    Seconds to spend.
	 * @param int      $max_bytes Most bytes $out may hold; 0 for no limit.
	 * @return array{done: bool, written: int, too_large: bool} Result.
	 */
	private static function copy( $in, $out, int $written, float $budget, int $max_bytes ): array {
		fseek( $in, $written );
		$start = microtime( true );
		while ( true ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$data = fread( $in, self::READ_BYTES * 32 );
			if ( false === $data || '' === $data ) {
				return self::result( true, $written, false );
			}
			if ( ! self::write( $out, $data, $written, $max_bytes ) ) {
				return self::result( false, $written, true );
			}
			if ( ( microtime( true ) - $start ) >= $budget ) {
				return self::result( false, $written, false );
			}
		}
	}

	/**
	 * Append data to the destination unless it would grow past $max_bytes.
	 *
	 * @param resource $out       Destination handle.
	 * @param string   $data      Bytes to append.
	 * @param int      $written   Bytes in the destination; raised by what is written.
	 * @param int      $max_bytes Most bytes the destination may hold; 0 for no limit.
	 * @return bool False when the data would pass $max_bytes; nothing is written then.
	 */
	private static function write( $out, string $data, int &$written, int $max_bytes ): bool {
		if ( '' === $data ) {
			return true;
		}
		if ( 0 < $max_bytes && $written + strlen( $data ) > $max_bytes ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( $out, $data );
		$written += strlen( $data );
		return true;
	}

	/**
	 * The result of a step.
	 *
	 * @param bool $is_done      Whether the end was reached.
	 * @param int  $written      Bytes written so far.
	 * @param bool $is_too_large Whether the step stopped at the size limit.
	 * @return array{done: bool, written: int, too_large: bool} Result.
	 */
	private static function result( bool $is_done, int $written, bool $is_too_large ): array {
		return [
			'done'      => $is_done,
			'written'   => $written,
			'too_large' => $is_too_large,
		];
	}
}
