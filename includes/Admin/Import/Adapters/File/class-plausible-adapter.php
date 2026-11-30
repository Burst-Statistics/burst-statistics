<?php
/**
 * Plausible Analytics CSV/ZIP Adapter.
 *
 * @package Burst\Admin\Import\Adapters\File
 */

namespace Burst\Admin\Import\Adapters\File;

use Burst\Admin\Import\Helpers\Zip_Member_Extractor;

defined( 'ABSPATH' ) || die();

/**
 * Class Plausible_Adapter
 *
 * Importer adapter for Plausible Analytics ZIP/CSV exports.
 */
class Plausible_Adapter extends Csv_File_Adapter {

	/**
	 * Get adapter identifier.
	 */
	public function get_id(): string {
		return 'plausible';
	}

	/**
	 * Get adapter display name.
	 */
	public function get_name(): string {
		return 'Plausible Analytics';
	}

	/**
	 * Validate detected headers.
	 *
	 * @param array<int, string> $headers Lowercased header columns.
	 */
	protected function validate_headers( array $headers ): bool {
		return in_array( 'pageviews', $headers, true ) || in_array( 'visitors', $headers, true );
	}

	/**
	 * Get metrics included and excluded by this adapter.
	 *
	 * @return array{included: array<int, string>, excluded: array<int, string>}
	 */
	protected function get_metrics(): array {
		return [
			'included' => [ 'pageviews', 'visitors', 'duration' ],
			'excluded' => [ 'scroll_depth', 'dwell_zones', 'bounce_rate', 'sources' ],
		];
	}

	/**
	 * Resolve the CSV to import, taking it out of a Plausible zip export when needed.
	 *
	 * Only imported_pages.csv (preferred) or imported_visitors.csv is read
	 * from the archive, and it is written under a fixed name next to the
	 * upload. The archive itself is never extracted, see Zip_Member_Extractor.
	 * Side effect: writes plausible_<member> into the upload sandbox.
	 *
	 * @param string $file_path Uploaded file path.
	 * @return string Path of the CSV to read, or the uploaded path when it is not a zip or holds neither CSV.
	 */
	protected function get_csv_file_path( string $file_path ): string {
		if ( ! str_ends_with( strtolower( $file_path ), '.zip' ) ) {
			return $file_path;
		}

		foreach ( [ 'imported_pages.csv', 'imported_visitors.csv' ] as $member ) {
			$target_csv = dirname( $file_path ) . '/plausible_' . $member;
			if ( Zip_Member_Extractor::extract_member( $file_path, $member, $target_csv ) ) {
				return $target_csv;
			}
		}

		return $file_path;
	}

	/**
	 * Map a raw CSV row into Burst synthesized event fields.
	 *
	 * @param array<int, string> $row Raw CSV row.
	 * @param array<string, int> $header_map Column name to index map.
	 * @return array<string, mixed>|null Synthesized event data or null if skipped.
	 */
	protected function map_row( array $row, array $header_map ): ?array {
		$row_date  = trim( $row[ $header_map['date'] ?? 0 ] ?? '' );
		$page_val  = $row[ $header_map['page'] ?? -1 ] ?? '/';
		$pageviews = (int) ( $row[ $header_map['pageviews'] ?? -1 ] ?? 1 );
		$visitors  = (int) ( $row[ $header_map['visitors'] ?? -1 ] ?? 1 );
		$duration  = (int) ( $row[ $header_map['visit_duration'] ?? -1 ] ?? 30 );

		return [
			'date'        => $row_date,
			'page_url'    => $page_val,
			'pageviews'   => $pageviews,
			'visitors'    => $visitors,
			'duration'    => $duration,
			'bounce_rate' => 0.0,
			'source'      => '',
		];
	}
}
