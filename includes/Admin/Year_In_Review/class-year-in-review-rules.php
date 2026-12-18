<?php
namespace Burst\Admin\Year_In_Review;

defined( 'ABSPATH' ) || exit;

/**
 * The decisions behind the year in review, without database access, so each
 * one can be unit tested on its own.
 */
final class Year_In_Review_Rules {
	/**
	 * The entry points show in this month of the following year, unless a site
	 * moves it for testing (see Year_In_Review::promotion_month()).
	 */
	public const PROMOTION_MONTH = 1;

	/**
	 * A year needs this many counted days, from the first visit to 31 December,
	 * before it gets a story. A site installed in November would otherwise get a
	 * "year" of a few weeks.
	 */
	public const MIN_DAYS_COUNTED = 90;

	/**
	 * A year needs this many visitors before it gets a story.
	 */
	public const MIN_VISITORS = 100;

	/**
	 * A card about one anonymous visitor needs at least this many visits, so it
	 * never singles out someone who happened to come back once or twice.
	 */
	public const MIN_TOP_VISITOR_SESSIONS = 5;

	/**
	 * A card about one day of sales needs at least this many orders, so it never
	 * describes a single customer's purchase.
	 */
	public const MIN_ORDERS_PER_CARD = 3;

	/**
	 * A product card needs at least this many units sold, for the same reason.
	 */
	public const MIN_UNITS_PER_PRODUCT = 3;

	/**
	 * A source must send this share of all visits before it can be the best
	 * converting source; a handful of visits with one order is noise.
	 */
	public const MIN_SOURCE_SHARE = 0.005;

	/**
	 * The year a story is about. In January that is the year that just ended.
	 * A promotion month moved later in the year, to test the story, shows the
	 * year that is still running, because that is the one with data.
	 *
	 * @param int $current_year    The current year in the site's timezone.
	 * @param int $promotion_month The month the entry points show, 1 to 12.
	 */
	public static function story_year( int $current_year, int $promotion_month = self::PROMOTION_MONTH ): int {
		return 1 === $promotion_month ? $current_year - 1 : $current_year;
	}

	/**
	 * Whether the button and the notice may show in this month.
	 *
	 * @param int $current_month   The current month in the site's timezone, 1 to 12.
	 * @param int $promotion_month The month the entry points show, 1 to 12.
	 */
	public static function is_promotion_month( int $current_month, int $promotion_month = self::PROMOTION_MONTH ): bool {
		return $promotion_month === $current_month;
	}

	/**
	 * A promotion month from a constant or a filter, or January when it is not
	 * a month.
	 *
	 * @param mixed $month The configured month. Mixed: it comes from wp-config.php or a filter.
	 */
	public static function sanitize_month( mixed $month ): int {
		if ( ! is_int( $month ) && ! ( is_string( $month ) && ctype_digit( $month ) ) ) {
			return self::PROMOTION_MONTH;
		}
		$month = (int) $month;
		return $month >= 1 && $month <= 12 ? $month : self::PROMOTION_MONTH;
	}

	/**
	 * Whether a year has enough data for a story.
	 *
	 * @param string $first_day First site-local Y-m-d with a visit in the year, '' when there was none.
	 * @param int    $year      The year.
	 * @param int    $visitors  Visitors in the year.
	 */
	public static function is_eligible( string $first_day, int $year, int $visitors ): bool {
		if ( '' === $first_day || $visitors < self::MIN_VISITORS ) {
			return false;
		}
		$first = \DateTimeImmutable::createFromFormat( '!Y-m-d', $first_day, new \DateTimeZone( 'UTC' ) );
		if ( false === $first ) {
			return false;
		}
		$last = new \DateTimeImmutable( "$year-12-31", new \DateTimeZone( 'UTC' ) );
		return ( (int) $first->diff( $last )->days + 1 ) >= self::MIN_DAYS_COUNTED;
	}

	/**
	 * The median of the days that had any value. Days without visits are left
	 * out, so a site that started counting mid-year is not compared against
	 * empty days.
	 *
	 * @param array<int|float> $values Values per day.
	 */
	public static function median_of_active_days( array $values ): float {
		$active = array_values(
			array_filter(
				array_map( 'floatval', $values ),
				static fn( float $value ): bool => $value > 0
			)
		);
		if ( [] === $active ) {
			return 0.0;
		}
		sort( $active );
		return $active[ intdiv( count( $active ), 2 ) ];
	}

	/**
	 * How many times a value is the median, to one decimal.
	 *
	 * @param float $value  The value.
	 * @param float $median The median to compare with.
	 */
	public static function multiple( float $value, float $median ): float {
		return round( $value / max( 1.0, $median ), 1 );
	}

	/**
	 * One metric this year against last year.
	 *
	 * @param float $now  This year's value.
	 * @param float $prev Last year's value.
	 * @return array{now: float, prev: float, change: float|null} The change is a fraction (0.25 is up 25%), null without a previous value.
	 */
	public static function compare( float $now, float $prev ): array {
		return [
			'now'    => $now,
			'prev'   => $prev,
			'change' => $prev > 0 ? round( ( $now - $prev ) / $prev, 4 ) : null,
		];
	}

	/**
	 * The key of the largest value, or null when every value is zero.
	 *
	 * @param array<int|string, int|float> $values Values by key.
	 */
	public static function key_of_max( array $values ): int|string|null {
		if ( [] === $values || max( $values ) <= 0 ) {
			return null;
		}
		return array_search( max( $values ), $values, true );
	}

	/**
	 * The source whose share of visits grew most from the first quarter of the
	 * year to the last, if it grew by at least half. Direct traffic is left out:
	 * it is not a source anyone can act on.
	 *
	 * @param array<int, array{source: string, category: string, early: int, late: int}> $rows Visits per source in the first and last quarter.
	 * @return array{source: string, category: string, multiple: float}|null
	 */
	public static function rising_source( array $rows ): ?array {
		$early_total = array_sum( array_column( $rows, 'early' ) );
		$late_total  = array_sum( array_column( $rows, 'late' ) );
		if ( $early_total <= 0 || $late_total <= 0 ) {
			return null;
		}

		$best      = null;
		$best_gain = 0.0;
		foreach ( $rows as $row ) {
			if ( 'direct' === $row['category'] || '' === $row['source'] || $row['early'] <= 0 ) {
				continue;
			}
			$early = $row['early'] / $early_total;
			$late  = $row['late'] / $late_total;
			if ( $late / $early < 1.5 || $late - $early <= $best_gain ) {
				continue;
			}
			$best_gain = $late - $early;
			$best      = [
				'source'   => $row['source'],
				'category' => $row['category'],
				'multiple' => round( $late / $early, 1 ),
			];
		}
		return $best;
	}

	/**
	 * The source whose visits most often ended in an order, among sources with
	 * enough visits.
	 *
	 * @param array<int, array{source: string, category: string, sessions: int, orders: int}> $rows    Visits and orders per source.
	 * @param int                                                                             $total_sessions All visits in the year.
	 * @param int                                                                             $total_orders   All tracked orders in the year.
	 * @return array{source: string, category: string, rate: float, multiple: float}|null
	 */
	public static function best_converting_source( array $rows, int $total_sessions, int $total_orders ): ?array {
		if ( $total_sessions <= 0 || $total_orders <= 0 ) {
			return null;
		}
		$average = $total_orders / $total_sessions;
		$floor   = max( 1, (int) ceil( $total_sessions * self::MIN_SOURCE_SHARE ) );
		$best    = null;
		foreach ( $rows as $row ) {
			if ( $row['sessions'] < $floor || $row['orders'] < self::MIN_ORDERS_PER_CARD ) {
				continue;
			}
			$rate = $row['orders'] / $row['sessions'];
			if ( null === $best || $rate > $best['rate'] ) {
				$best = [
					'source'   => $row['source'],
					'category' => $row['category'],
					'rate'     => round( $rate, 4 ),
					'multiple' => round( $rate / $average, 1 ),
				];
			}
		}
		return $best;
	}

	/**
	 * A light-hearted label for the site, from its numbers. Returns keys; the
	 * dashboard translates them, so one stored story serves every language.
	 *
	 * @param array<string, float> $category_shares Share of visits per source category.
	 * @param int                  $peak_hour       Busiest local hour of the week, 0 to 23.
	 * @param float                $mobile_share    Share of visits from phones.
	 * @param int                  $countries       Number of countries visits came from.
	 * @param float                $pages_per_visit Pageviews per visit.
	 * @param bool                 $sells           Whether the site took orders.
	 * @return array{type: string, traits: string[]}
	 */
	public static function persona( array $category_shares, int $peak_hour, float $mobile_share, int $countries, float $pages_per_visit, bool $sells ): array {
		$share = static fn( string $key ): float => (float) ( $category_shares[ $key ] ?? 0 );
		if ( $share( 'search' ) >= 0.45 ) {
			$type = 'answer';
		} elseif ( $share( 'direct' ) >= 0.35 ) {
			$type = 'regular';
		} elseif ( $share( 'social' ) >= 0.30 ) {
			$type = 'talk';
		} elseif ( $share( 'email' ) >= 0.15 ) {
			$type = 'inbox';
		} else {
			$type = 'all_rounder';
		}

		if ( $peak_hour >= 19 || $peak_hour < 4 ) {
			$traits = [ 'evening' ];
		} elseif ( $peak_hour < 11 ) {
			$traits = [ 'early' ];
		} else {
			$traits = [ 'daytime' ];
		}
		$traits[] = $mobile_share >= 0.5 ? 'mobile' : 'desktop';
		if ( $countries >= 50 ) {
			$traits[] = 'worldwide';
		}
		if ( $pages_per_visit >= 1.8 ) {
			$traits[] = 'second_page';
		}
		if ( $sells ) {
			$traits[] = 'business';
		}

		return [
			'type'   => $type,
			'traits' => array_slice( $traits, 0, 4 ),
		];
	}
}
