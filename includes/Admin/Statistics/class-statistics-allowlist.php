<?php
/**
 * Allowlist resolver for Statistics_Query.
 *
 * @package Burst\Admin\Statistics
 */
namespace Burst\Admin\Statistics;

use Burst\Traits\Admin_Helper;

defined( 'ABSPATH' ) || die();

/**
 * Resolves whitelisted metrics, filter keys, group_by tokens, and order_by tokens for a
 * Statistics_Query based on strict mode.
 *
 * Strict mode = consumer is NOT a trusted Burst caller (frontend shortcodes and
 * unauthenticated contexts only; logged-in callers, including share-link viewers, are
 * non-strict). Strict mode restricts the metric catalog and disables
 * the filter keys / group_by / order_by tokens that could leak data beyond the share link's
 * intended scope.
 *
 * Lives as a sibling of Statistics_Query rather than inside it so the SQL builder stays
 * focused on assembly; whitelisting/validation is a separable concern with its own filters.
 */
class Statistics_Allowlist {
	use Admin_Helper;

	/**
	 * Capability of a metric that every user with access to statistics may see.
	 */
	public const DEFAULT_CAPABILITY = 'view_burst_statistics';

	/**
	 * Metrics the current request may select (key => capability): the declared
	 * metrics, without the restricted ones when the request may not view sales.
	 *
	 * @var array<string, string>
	 */
	private array $allowed_metrics;

	/**
	 * Every registered metric (key => capability) after strict-mode + filter
	 * hooks, whoever asks.
	 *
	 * @var array<string, string>
	 */
	private array $declared_metrics;

	/**
	 * Resolved allowed filter keys.
	 *
	 * @var array<int, string>
	 */
	private array $allowed_filter_keys;

	/**
	 * Resolved allowed group_by tokens.
	 *
	 * @var array<int, string>
	 */
	private array $allowed_group_by;

	/**
	 * Resolved allowed order_by tokens (each metric with ASC/DESC variants).
	 *
	 * @var array<int, string>
	 */
	private array $allowed_order_by;

	/**
	 * Full metric catalog (key => capability) before strict-mode filtering.
	 *
	 * The value is the Burst capability a user needs to receive the metric:
	 * DEFAULT_CAPABILITY, or view_sales_burst_statistics for ecommerce data.
	 * It is the single place where a metric is classified:
	 * Pro::get_sales_metrics() reads the restricted metrics from here. The
	 * column labels live in metric_labels().
	 *
	 * @var array<string, string>
	 */
	private array $metrics_catalog;

	/**
	 * Metric keys that remain permitted in strict mode (frontend / share-link).
	 *
	 * @var array<int, string>
	 */
	private array $strict_metric_keys = [
		'pageviews',
		'co2',
		'page_weight',
		'measured_pageviews',
		'page_weight_samples',
		'visitors',
		'sessions',
		'bounce_rate',
		'avg_time_on_page',
		'first_time_visitors',
		'page_url',
		'referrer',
		'device',
	];

	/**
	 * Build the allowlist once for a given strict-mode setting.
	 *
	 * @param bool $strict Whether the parent query runs in strict mode.
	 */
	public function __construct( private bool $strict ) {
		$this->metrics_catalog = [
			'host'                 => self::DEFAULT_CAPABILITY,
			'page_url'             => self::DEFAULT_CAPABILITY,
			'referrer'             => self::DEFAULT_CAPABILITY,
			'pageviews'            => self::DEFAULT_CAPABILITY,
			'co2'                  => self::DEFAULT_CAPABILITY,
			'page_weight'          => self::DEFAULT_CAPABILITY,
			'measured_pageviews'   => self::DEFAULT_CAPABILITY,
			'page_weight_samples'  => self::DEFAULT_CAPABILITY,
			'sessions'             => self::DEFAULT_CAPABILITY,
			'visitors'             => self::DEFAULT_CAPABILITY,
			'avg_time_on_page'     => self::DEFAULT_CAPABILITY,
			'avg_max_scroll'       => self::DEFAULT_CAPABILITY,
			'avg_session_duration' => self::DEFAULT_CAPABILITY,
			'conversion_rate'      => self::DEFAULT_CAPABILITY,
			'first_time_visitors'  => self::DEFAULT_CAPABILITY,
			'conversions'          => self::DEFAULT_CAPABILITY,
			'goal_conversions'     => self::DEFAULT_CAPABILITY,
			'bounces'              => self::DEFAULT_CAPABILITY,
			'bounce_rate'          => self::DEFAULT_CAPABILITY,
			'device'               => self::DEFAULT_CAPABILITY,
			'browser'              => self::DEFAULT_CAPABILITY,
			'platform'             => self::DEFAULT_CAPABILITY,
			'device_id'            => self::DEFAULT_CAPABILITY,
			'browser_id'           => self::DEFAULT_CAPABILITY,
			'platform_id'          => self::DEFAULT_CAPABILITY,
			'count'                => self::DEFAULT_CAPABILITY,
			'period'               => self::DEFAULT_CAPABILITY,
			'active_time'          => self::DEFAULT_CAPABILITY,
			'time_on_page'         => self::DEFAULT_CAPABILITY,
			'time'                 => self::DEFAULT_CAPABILITY,
			'uid'                  => self::DEFAULT_CAPABILITY,
			'page_id'              => self::DEFAULT_CAPABILITY,
		];

		// Order matters: order_by + group_by both derive from the allowed-metrics list.
		$this->init_allowed_metrics();
		$this->init_allowed_filter_keys();
		$this->init_allowed_group_by();
		$this->init_allowed_order_by();
	}

	/**
	 * Return the full metric catalog (unfiltered).
	 *
	 * @return array<string, string> key => capability.
	 */
	public function metrics_catalog(): array {
		return $this->metrics_catalog;
	}

	/**
	 * Return allowed metric keys after strict-mode filtering.
	 *
	 * @return array<int, string>
	 */
	public function metrics(): array {
		return array_keys( $this->allowed_metrics );
	}

	/**
	 * Return the capability each registered metric declares, including the
	 * metrics the current request may not select.
	 *
	 * @return array<string, string> key => capability, as registered.
	 */
	public function metric_capabilities(): array {
		return $this->declared_metrics;
	}

	/**
	 * Return the registered metrics that are not open to every user who may
	 * view statistics.
	 *
	 * Every metric that does not declare DEFAULT_CAPABILITY counts, whatever
	 * its value is. A callback on burst_allowed_metrics that sets a label or
	 * any other value therefore restricts the metric instead of opening it.
	 *
	 * @return array<int, string> Metric keys.
	 */
	public function restricted_metrics(): array {
		// A strict comparison per value: a callback may have set anything, and
		// array_diff() would cast an array or object value to a string.
		return array_keys(
			array_filter(
				$this->declared_metrics,
				static fn( $capability ): bool => self::DEFAULT_CAPABILITY !== $capability
			)
		);
	}

	/**
	 * Return allowed filter keys.
	 *
	 * @return array<int, string>
	 */
	public function filter_keys(): array {
		return $this->allowed_filter_keys;
	}

	/**
	 * Return allowed group_by tokens.
	 *
	 * @return array<int, string>
	 */
	public function group_by(): array {
		return $this->allowed_group_by;
	}

	/**
	 * Return allowed order_by tokens.
	 *
	 * @return array<int, string>
	 */
	public function order_by(): array {
		return $this->allowed_order_by;
	}

	/**
	 * Return localized labels for allowed metrics.
	 *
	 * Labels come from a translation-aware filter and are intersected with the allowed-metric
	 * keys, so strict-mode and the `burst_allowed_metrics` filter both narrow the result.
	 *
	 * @return array<string, string> key => localized label.
	 */
	public function metric_labels(): array {
		$labels = apply_filters(
			'burst_allowed_metrics_labels',
			[
				'host'                  => __( 'Domain', 'burst-statistics' ),
				'page_url'              => __( 'Page', 'burst-statistics' ),
				'referrer'              => __( 'Referrer', 'burst-statistics' ),
				'pageviews'             => __( 'Pageviews', 'burst-statistics' ),
				'co2'                   => __( 'CO2', 'burst-statistics' ),
				'page_weight'           => __( 'Page weight', 'burst-statistics' ),
				'measured_pageviews'    => __( 'Measured pageviews', 'burst-statistics' ),
				'page_weight_samples'   => __( 'Page weight samples', 'burst-statistics' ),
				'sessions'              => __( 'Sessions', 'burst-statistics' ),
				'visitors'              => __( 'Visitors', 'burst-statistics' ),
				'avg_time_on_page'      => __( 'Avg. time on page', 'burst-statistics' ),
				'avg_session_duration'  => __( 'Avg. session duration', 'burst-statistics' ),
				'conversion_rate'       => __( 'Goal conv. rate', 'burst-statistics' ),
				'first_time_visitors'   => __( 'New visitors', 'burst-statistics' ),
				'conversions'           => __( 'Goal completions', 'burst-statistics' ),
				'goal_conversions'      => __( 'Conversions', 'burst-statistics' ),
				'bounces'               => __( 'Bounced visitors', 'burst-statistics' ),
				'bounce_rate'           => __( 'Bounce rate', 'burst-statistics' ),
				'device'                => __( 'Device', 'burst-statistics' ),
				'browser'               => __( 'Browser', 'burst-statistics' ),
				'platform'              => __( 'Platform', 'burst-statistics' ),
				'device_id'             => __( 'Device', 'burst-statistics' ),
				'browser_id'            => __( 'Browser', 'burst-statistics' ),
				'platform_id'           => __( 'Platform', 'burst-statistics' ),
				'country_code'          => __( 'Country', 'burst-statistics' ),
				'city'                  => __( 'City', 'burst-statistics' ),
				'state'                 => __( 'State', 'burst-statistics' ),
				'continent'             => __( 'Continent', 'burst-statistics' ),
				'continent_code'        => __( 'Continent', 'burst-statistics' ),
				'source'                => __( 'Source', 'burst-statistics' ),
				// Campaigns table key for the UTM source column; same display name as 'source'.
				'utm_source'            => __( 'Source', 'burst-statistics' ),
				'medium'                => __( 'Medium', 'burst-statistics' ),
				'campaign'              => __( 'Campaign', 'burst-statistics' ),
				'term'                  => __( 'Term', 'burst-statistics' ),
				'content'               => __( 'Content', 'burst-statistics' ),
				'parameter'             => __( 'Parameter', 'burst-statistics' ),
				'parameters'            => __( 'Parameters', 'burst-statistics' ),
				'product'               => __( 'Product', 'burst-statistics' ),
				'sales'                 => __( 'Sales', 'burst-statistics' ),
				'revenue'               => __( 'Revenue', 'burst-statistics' ),
				'page_value'            => __( 'Page value', 'burst-statistics' ),
				'sales_conversion_rate' => __( 'Sales conv. rate', 'burst-statistics' ),
				'entrances'             => __( 'Entrances', 'burst-statistics' ),
				'exit_rate'             => __( 'Exit rate', 'burst-statistics' ),
				'avg_order_value'       => __( 'Avg. order value', 'burst-statistics' ),
				'adds_to_cart'          => __( 'Added to cart', 'burst-statistics' ),
				'avg_max_scroll'        => __( 'Avg. max scroll', 'burst-statistics' ),
			]
		);

		$allowed_keys = array_keys( $this->allowed_metrics );
		return array_intersect_key( $labels, array_flip( $allowed_keys ) );
	}

	/**
	 * Resolve allowed metrics. In strict mode the catalog is narrowed to $strict_metric_keys
	 * (with the `burst_allowed_metric_keys` filter giving extensions a hook). Both modes pass
	 * through `burst_allowed_metrics` so callers can add or remove entries dynamically.
	 *
	 * A metric added through the filter sets the capability it needs as its value. Any
	 * value other than DEFAULT_CAPABILITY restricts the metric to users who may view
	 * sales, see restricted_metrics().
	 *
	 * The restricted metrics are left out here for a request that may not view sales.
	 * Group_by and order_by derive from this list, so no query can select, group or
	 * order by such a metric, whichever endpoint built the query.
	 */
	private function init_allowed_metrics(): void {
		$metrics = $this->metrics_catalog;
		if ( $this->strict ) {
			$keys    = apply_filters( 'burst_allowed_metric_keys', $this->strict_metric_keys, $this->strict );
			$metrics = array_intersect_key( $metrics, array_flip( $keys ) );
		}

		$this->declared_metrics = apply_filters( 'burst_allowed_metrics', $metrics, $this->strict );
		$this->allowed_metrics  = $this->declared_metrics;

		$restricted = $this->restricted_metrics();
		if ( ! empty( $restricted ) && ! $this->may_select_restricted_metrics() ) {
			$this->allowed_metrics = array_diff_key( $this->declared_metrics, array_flip( $restricted ) );
		}
	}

	/**
	 * Whether the current request may select the restricted metrics.
	 *
	 * A share link viewer may: a shared tab shows its sales columns by design,
	 * and the share link's own scope is enforced per tab. Everyone else needs
	 * the sales capability, also in a MainWP request; user_can_view_sales() only
	 * passes cron and WP-CLI, which build reports for users who may view sales.
	 *
	 * @return bool True when restricted metrics stay in the allow-list.
	 */
	private function may_select_restricted_metrics(): bool {
		return self::is_shareable_link_viewer() || $this->user_can_view_sales();
	}

	/**
	 * Resolve allowed filter keys. Strict mode exposes only safe dimensions (page/referrer/
	 * device family); non-strict additionally permits goal_id, bounce/new-visitor toggles,
	 * lookup-ID variants, and time_per_session. These are available to any logged-in Burst
	 * caller (admins and share-link viewers alike); strict mode only ever applies to
	 * shortcodes and unauthenticated contexts.
	 */
	private function init_allowed_filter_keys(): void {
		$keys = [
			'page_type',
			'page_id',
			'page_url',
			'referrer',
			'device',
			'browser',
			'platform',
			'status',
		];

		if ( ! $this->strict ) {
			$extra = [
				'goal_id',
				'bounces',
				'new_visitor',
				'device_id',
				'browser_id',
				'platform_id',
				'time_per_session',
			];

			$keys = array_merge( $keys, $extra );
		}

		$this->allowed_filter_keys = apply_filters( 'burst_statistics_allowed_filter_keys', $keys, $this->strict );
	}

	/**
	 * Resolve allowed group_by tokens. Strict mode uses an explicit hardcoded list so callers
	 * can't group by arbitrary metric values. Non-strict mode allows any allowed metric plus
	 * 'period' (the synthetic date-bucket dimension).
	 */
	private function init_allowed_group_by(): void {
		if ( $this->strict ) {
			$group_by = [
				'page_type',
				'page_id',
				'page_url',
				'referrer',
				'device',
				'browser',
				'platform',
				'period',
				'continent_code',
			];
		} else {
			$group_by   = $this->metrics();
			$group_by[] = 'period';
		}

		$this->allowed_group_by = apply_filters( 'burst_statistics_allowed_group_by', $group_by, $this->strict );
	}

	/**
	 * Resolve allowed order_by tokens. Each allowed metric gets three variants (bare, ASC,
	 * DESC) so the validator in Statistics_Query can match the user-supplied token verbatim.
	 */
	private function init_allowed_order_by(): void {
		$order_by = [];
		foreach ( $this->metrics() as $metric ) {
			$order_by[] = $metric . ' DESC';
			$order_by[] = $metric . ' ASC';
			$order_by[] = $metric;
		}

		$this->allowed_order_by = apply_filters( 'burst_statistics_allowed_order_by', $order_by, $this->strict );
	}
}
