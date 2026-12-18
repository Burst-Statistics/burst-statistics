<?php
namespace Burst\Admin\Reports\DomainTypes;

defined( 'ABSPATH' ) || exit;

final class Report_Format {
	/**
	 * Classic format for reports.
	 */
	public const CLASSIC = 'classic';

	/**
	 * STORY format for reports.
	 */
	public const STORY = 'story';

	/**
	 * The year in review, sent once a year when the story is ready. It has no
	 * content or schedule to choose: only recipients.
	 */
	public const YEAR_IN_REVIEW = 'year_in_review';

	/**
	 * Default format for reports.
	 */
	public const DEFAULT = self::CLASSIC;

	/**
	 * Creates a Report_Format from a string.
	 *
	 * @param string $format The format as a string.
	 * @return string The valid format or the default if invalid.
	 */
	public static function from_string( string $format ): string {
		$valid_formats = self::all();
		return in_array( $format, $valid_formats, true )
			? $format
			: self::DEFAULT;
	}

	/**
	 * Gets the default report format.
	 *
	 * @return string The default report format.
	 */
	public static function default(): string {
		return self::DEFAULT;
	}

	/**
	 * Gets all valid report formats.
	 *
	 * @return string[] Array of all valid report formats.
	 */
	public static function all(): array {
		$formats = [ self::CLASSIC, self::YEAR_IN_REVIEW ];

		return apply_filters( 'burst_report_formats', $formats );
	}

	/**
	 * The page of the shared dashboard a report's link opens: the year in
	 * review for that format, the story page for the others.
	 *
	 * @param string $format The report format.
	 * @return string The shareable tab.
	 */
	public static function share_tab( string $format ): string {
		return self::YEAR_IN_REVIEW === $format ? 'year-in-review' : 'story';
	}

	/**
	 * How long a new link of a report stays valid after a send. The year in
	 * review goes out once a year, so its link lasts the longest a share link
	 * may last for it: 30 days.
	 *
	 * @param string $format The report format.
	 * @return string An expiration key of Share_Tokens::EXPIRATION_MAP.
	 */
	public static function share_expiration( string $format ): string {
		return self::YEAR_IN_REVIEW === $format ? '30d' : '7d';
	}

	/**
	 * Private constructor to prevent instantiation.
	 */
	private function __construct() {}
}
