<?php
namespace Burst\Admin\Year_In_Review;

defined( 'ABSPATH' ) || exit;

/**
 * One calendar year in the site's timezone, as the timestamps the statistics
 * tables store.
 */
final class Year_In_Review_Period {
	/**
	 * The calendar year.
	 */
	public int $year;

	/**
	 * First second of the year, a unix timestamp.
	 */
	public int $start;

	/**
	 * Last second of the year, a unix timestamp.
	 */
	public int $end;

	/**
	 * Build the period of a calendar year.
	 *
	 * @param int $year The calendar year, in the site's timezone.
	 */
	public function __construct( int $year ) {
		$timezone    = wp_timezone();
		$this->year  = $year;
		$this->start = ( new \DateTimeImmutable( "$year-01-01 00:00:00", $timezone ) )->getTimestamp();
		$this->end   = ( new \DateTimeImmutable( "$year-12-31 23:59:59", $timezone ) )->getTimestamp();
	}

	/**
	 * The period of the year before this one.
	 */
	public function previous(): self {
		return new self( $this->year - 1 );
	}

	/**
	 * Every day of the year as a site-local Y-m-d key, at zero.
	 *
	 * @return array<string, int>
	 */
	public function days(): array {
		$timezone = wp_timezone();
		$day      = new \DateTimeImmutable( "{$this->year}-01-01", $timezone );
		$days     = [];
		while ( (int) $day->format( 'Y' ) === $this->year ) {
			$days[ $day->format( 'Y-m-d' ) ] = 0;
			$day                             = $day->modify( '+1 day' );
		}
		return $days;
	}

	/**
	 * The first and last second of one site-local day.
	 *
	 * @param string $day A Y-m-d date in the site's timezone.
	 * @return array{0: int, 1: int} Start and end timestamps.
	 */
	public static function day_bounds( string $day ): array {
		$start = new \DateTimeImmutable( "$day 00:00:00", wp_timezone() );
		return [ $start->getTimestamp(), $start->modify( '+1 day' )->getTimestamp() - 1 ];
	}

	/**
	 * The site's UTC offset in seconds at the middle of the year.
	 *
	 * SQL that buckets hits by local hour or weekday uses one offset for the
	 * whole year, so a site that observes daylight saving time is an hour out
	 * for part of it. That is fine for "the busiest hour of the week".
	 */
	public function offset(): int {
		return wp_timezone()->getOffset( new \DateTimeImmutable( '@' . (int) ( ( $this->start + $this->end ) / 2 ) ) );
	}
}
