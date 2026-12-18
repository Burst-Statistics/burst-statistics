<?php
namespace Burst\Admin\Statistics;

use Burst\Admin\Database\Query;
use Burst\Admin\Database\Query_Executor;
use Burst\Admin\Statistics\Metrics\Metric_Registry;
use Burst\Admin\Statistics\Query_Shapes\From_Strategy_Registry;
use Burst\Admin\Statistics\Query_Shapes\Session_Grain_Shape;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Database_Helper;
use Burst\Traits\Sanitize;

use function Burst\burst_loader;

defined( 'ABSPATH' ) || die();

/**
 * Statistics_Query class for building complex SQL queries.
 *
 * This class provides a structured way to build SQL queries for the Burst Statistics plugin.
 * It supports filtering, grouping, ordering, custom WHERE clauses, and more.
 */
class Statistics_Query {
	use Sanitize;
	use Admin_Helper;
	use Database_Helper;

	/**
	 * Strict mode - limits available options for frontend/non-privileged users
	 *
	 * @var bool $strict Whether strict mode is enabled.
	 */
	private bool $strict;

	/**
	 * Whitelist resolver — owns allowed metrics/filter keys/group_by/order_by.
	 */
	private Statistics_Allowlist $allowlist;

	/**
	 * Stable identifier for query family/source.
	 *
	 * @var string $id Query id used for deterministic fingerprinting.
	 */
	private string $id;

	/**
	 * Start date for the query (timestamp).
	 *
	 * @var int $date_start Start date for the query (timestamp).
	 */
	private int $date_start = 0;

	/**
	 * End date for the query (timestamp).
	 *
	 * @var int $date_end End date for the query (timestamp).
	 */
	private int $date_end = 0;

	/**
	 * Selected metrics for the query.
	 *
	 * @var array $select Metrics to select in the query.
	 */
	private array $select = [ '*' ];

	/**
	 * Filters for the query.
	 *
	 * @var array $filters Filters to apply in the query.
	 */
	private array $filters = [];

	/**
	 * Per-filter exclusion mode.
	 *
	 * Maps filter key → 'include' | 'exclude'.
	 *
	 * @var array<string, string> $filter_exclusions
	 */
	private array $filter_exclusions = [];

	/**
	 * When true, the builder emits a fixed `statistics.ID` SELECT and skips metric
	 * handling, yielding the set of statistics rows matching the active filters. Used
	 * to build IN(...) subqueries for feature blocks that assemble their own SQL.
	 */
	private bool $select_statistic_ids = false;

	/**
	 * When non-empty, a correlated `statistics.ID = <column>` condition is emitted, tying this
	 * (sub)query to an outer column. Used to build correlated EXISTS clauses for feature blocks.
	 * The value is a validated, developer-supplied column reference — never request data.
	 */
	private string $correlate_statistic_id_to = '';

	/**
	 * Group by clause for the query.
	 *
	 * @var string[] $group_by Group by clause for the query.
	 */
	private array $group_by = [];

	/**
	 * Order by clause for the query.
	 *
	 * @var string[] $order_by Order by clause for the query.
	 */
	private array $order_by = [];

	/**
	 * Offset for the query results.
	 *
	 * @var int $limit Limit for the query results.
	 */
	private int $limit = 0;

	/**
	 * Date modifiers for the query.
	 *
	 * @var array $date_modifiers Date modifiers for the query.
	 */
	private array $date_modifiers = [];

	/**
	 * Having clauses for the query.
	 *
	 * @var array $having HAVING clauses for the query.
	 */
	private array $having = [];

	/**
	 * Custom SELECT clause for the query.
	 *
	 * @var string $custom_select Custom SELECT clause for the query.
	 */
	private string $custom_select = '';

	/**
	 * Custom WHERE clause for the query.
	 *
	 * @var string $custom_where Custom WHERE clause for the query.
	 */
	private string $custom_where = '';

	private array $custom_where_parameters  = [];
	private array $custom_select_parameters = [];

	/**
	 * Accumulated SELECT expressions from metric handlers and strategies.
	 *
	 * @var array<int, array{expr: string, params: array}>
	 */
	private array $accumulated_selects = [];

	/**
	 * Ordered map of JOINs in caller insertion order. Every entry is a resolved JOIN
	 * (type/table/on/alias). Added by ->join() or ->with(). First write wins on
	 * alias collision.
	 *
	 * @var array<string, array{type: string, table: string, on: string, alias: string}>
	 */
	private array $joins = [];

	/**
	 * Subquery used as the FROM clause, or null for the default statistics table.
	 *
	 * @var \Burst\Admin\Database\Query|null
	 */
	private ?object $from_subquery_obj = null;

	/**
	 * Caller request to serve this query from the session-grain FROM subquery.
	 * Deliberately NOT reset in build_query_internal(): the swap itself happens
	 * inside the build via the registered From strategy, so the request must
	 * survive into it. Callers own the eligibility decision.
	 */
	private bool $session_grain_from_requested = false;

	/**
	 * Table alias for the FROM clause (subquery alias or 'statistics').
	 */
	private string $from_alias = 'statistics';

	/**
	 * Extra WHERE conditions added by metric handlers and strategies.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $additional_wheres = [];

	/**
	 * GROUP BY alias rewrites (e.g. 'parameter' → expanded SQL expression).
	 *
	 * @var array<string, string>
	 */
	private array $group_by_aliases = [];

	/**
	 * Whether fetch() must swap integer page ids under the page_url alias for
	 * display urls (page-grain queries, see Page_Url_Metric). Set during
	 * build, reset per build.
	 */
	private bool $hydrate_page_urls = false;

	/**
	 * Whether this build groups and filters pages through the dictionary.
	 */
	private bool $dictionary_page_reads = false;

	/**
	 * Whether fetch() drops rows whose url belongs to a non-public post.
	 * Set during build by Page_Url_Metric, reset per build.
	 */
	private bool $filter_page_urls_on_visibility = false;

	/**
	 * Whether this build already carries the visibility condition on the
	 * page id. Reset per build.
	 */
	private bool $has_page_id_visibility_condition = false;

	/**
	 * Whether this build already carries the visibility condition on the
	 * page url. Reset per build.
	 */
	private bool $has_page_url_visibility_condition = false;

	/**
	 * Cached site UTC offsets for the date range, see get_tz_offsets().
	 *
	 * @var array<int, array{0: int, 1: int}>|null
	 */
	private ?array $tz_offsets_cache = null;

	/**
	 * Cached period SQL format string.
	 */
	private ?string $period_fmt_cache = null;

	/**
	 * Cached available join definitions.
	 *
	 * @var array<string, array>|null
	 */
	private ?array $avail_joins_cache = null;

	/**
	 * Exclude bounces flag for the query.
	 *
	 * @var bool $exclude_bounces Whether to exclude bounces from the query.
	 */
	private bool $exclude_bounces = false;

	/**
	 * Sanitizer instance for filter/metric/group_by/order_by/custom_sql validation.
	 */
	private Statistics_Sanitizer $sanitizer;

	/**
	 * The executor of the last fetch, read by failed().
	 */
	private ?Query_Executor $last_executor = null;

	/**
	 * Whether the last fetch returned no real result: a database error, a
	 * timeout, or a bail because another process was running the same query.
	 *
	 * All return the same empty result as a period without data, so a caller
	 * that stores the result for good (the year in review) checks this before
	 * it saves a year of zeros.
	 */
	public function failed(): bool {
		return null !== $this->last_executor && ( $this->last_executor->failed || $this->last_executor->deferred );
	}

	/**
	 * Constructor to initialize the Statistics_Query object.
	 *
	 * @param string $id Query id used for deterministic fingerprinting.
	 */
	public function __construct( string $id ) {
		$this->strict    = $this->compute_strict_mode();
		$this->allowlist = new Statistics_Allowlist( $this->strict );
		$this->sanitizer = new Statistics_Sanitizer( $this );

		$this->id = sanitize_key( $id );

		if ( empty( $this->id ) ) {
			self::error_log( 'ID property is required for Query Data class.' );
		}
	}

	/**
	 * Set the exclusion mode ('include' or 'exclude') for a filter key.
	 * Used by Statistics_Sanitizer::normalize_filter_values().
	 *
	 * @param string $key  Filter key.
	 * @param string $mode 'include' or 'exclude'.
	 */
	public function set_filter_exclusion( string $key, string $mode ): void {
		$this->filter_exclusions[ $key ] = $mode;
		// The goals JOIN ON clause bakes in the inclusion/exclusion operator; invalidate
		// the cache so the next build emits the correct operator.
		$this->avail_joins_cache = null;
	}

	/**
	 * Restrict the allowed query options when the current request is a shareable link view.
	 */
	private function enforce_share_link_restrictions(): void {
		if ( ! self::is_shareable_link_viewer() ) {
			return;
		}

		$args = self::restrict_args_to_share_link(
			[
				'date_start' => $this->date_start,
				'date_end'   => $this->date_end,
				'filters'    => $this->get_filters_with_exclusion_prefix(),
			]
		);

		if ( isset( $args['date_start'] ) ) {
			$this->date_start = absint( $args['date_start'] );
		}
		if ( isset( $args['date_end'] ) ) {
			$this->date_end = absint( $args['date_end'] );
		}
		if ( isset( $args['filters'] ) && is_array( $args['filters'] ) ) {
			$this->apply_filter_values( $args['filters'] );
		}
	}

	/**
	 * Get the filters in the form a request sends them: an excluded value carries
	 * its '!' prefix again.
	 *
	 * The share restrictions hand back either these filters or the stored filters
	 * of the link, and the stored ones carry the prefix. Sending the normalized
	 * values would turn every exclusion of the viewer into an inclusion when the
	 * result is normalized again.
	 *
	 * @return array<string, mixed> The filters, excluded values prefixed with '!'.
	 */
	private function get_filters_with_exclusion_prefix(): array {
		$filters = [];
		foreach ( $this->filters as $key => $value ) {
			$is_excluded     = 'exclude' === ( $this->filter_exclusions[ $key ] ?? 'include' );
			$filters[ $key ] = $is_excluded && ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) ? '!' . $value : $value;
		}

		return $filters;
	}

	/**
	 * Replace the filters of the query by a set of filters in request form.
	 *
	 * Side effects: resets the exclusion mode of every filter, so a filter that is
	 * no longer part of the query cannot leave its exclusion behind, and clears the
	 * cached joins, because the goals JOIN bakes the exclusion into its ON clause.
	 *
	 * @param array<string, mixed> $filters Filters as a request sends them, '!' prefix for an exclusion.
	 */
	private function apply_filter_values( array $filters ): void {
		$this->filter_exclusions = [];
		$this->filters           = $this->sanitizer->normalize_filter_values( $filters );
		$this->filters           = $this->sanitizer->sanitize_filters( $this->filters );
		// The sanitizer can drop a filter after its mode was recorded.
		$this->filter_exclusions = array_intersect_key( $this->filter_exclusions, $this->filters );
		$this->exclude_bounces   = $this->exclude_bounces();
		$this->avail_joins_cache = null;
	}


	/**
	 * Sanitize device filter value.
	 *
	 * Kept on Statistics_Query (not moved to Statistics_Sanitizer) because the
	 * Sanitize trait's filter_validation_config() registers [$this, 'sanitize_device_filter']
	 * as a callback — that $this is the Statistics_Query instance.
	 *
	 * @param string $device Device value to sanitize.
	 * @return string Sanitized device value
	 */
	public function sanitize_device_filter( string $device ): string {
		$allowed_devices = [ 'desktop', 'tablet', 'mobile', 'other' ];

		if ( in_array( $device, $allowed_devices, true ) ) {
			return $device;
		}

		self::error_log( "Statistics_Query error: Device filter value '$device' is not allowed." );
		return '';
	}

	/**
	 * Get the resolved allowlist for this query (instance, strict-mode-aware).
	 */
	public function get_allowlist(): Statistics_Allowlist {
		return $this->allowlist;
	}

	/**
	 * Get the start date timestamp for the query.
	 *
	 * @return int Start date (timestamp).
	 */
	public function get_date_start(): int {
		return $this->date_start;
	}

	/**
	 * Get the end date timestamp for the query.
	 *
	 * @return int End date (timestamp).
	 */
	public function get_date_end(): int {
		return $this->date_end;
	}

	/**
	 * Get the query id used by stats fingerprinting.
	 */
	public function get_id(): string {
		$id = sanitize_key( $this->id );

		return $id !== '' ? $id : 'unknown_query';
	}

	/**
	 * SQL expression yielding a session's source category.
	 *
	 * Stored values win; sessions without a stored category (rows from before
	 * the source columns existed) fall back to classifying the raw referrer
	 * and campaign parameters on the fly. The CASE expression is provided via
	 * the burst_source_category_case_sql filter (registered by Pro); without a
	 * registrant the stored column is used as-is.
	 *
	 * Once the column is materialized the fallback is skipped entirely: the
	 * Pro CASE is ~31K characters of LIKE patterns, and a datatable that
	 * selects and groups on it ships it twice — enough to get the query
	 * killed on large hosts. Pair with with_source_category_joins() so the
	 * campaigns join is only added while the CASE still references it.
	 */
	public static function source_category_sql(): string {
		if ( self::source_category_is_materialized() ) {
			return self::source_category_materialized_sql();
		}

		$case_expr = (string) apply_filters( 'burst_source_category_case_sql', '' );
		if ( $case_expr === '' ) {
			return 'sessions.source_category';
		}

		return "COALESCE(NULLIF(sessions.source_category, ''), ({$case_expr}))";
	}

	/**
	 * Whether visitor counts must still fall back to the legacy uid string.
	 * On a migrating install the statistics backfill has not reached every
	 * historic row yet (those rows keep uid_id 0 and their uid string), and
	 * the uid_id indexes — the signal uid_id_active() probes — are only built
	 * by the finalize step. Counting uid_id alone would show ~0 visitors for
	 * historic ranges for the whole migration window.
	 *
	 * Memoized per blog for the request: uid_id_active() itself answers from
	 * the object cache, which the bitmap path already warms in the same
	 * request, so a finished install pays no schema probe here. Public so
	 * FROM strategies that replace the statistics table with a derived table
	 * (Referrer_Shape) can expose the legacy column while it is needed.
	 */
	public function legacy_uid_fallback_active(): bool {
		static $active = [];
		$blog_id       = get_current_blog_id();
		if ( ! isset( $active[ $blog_id ] ) ) {
			$active[ $blog_id ] = ! $this->uid_id_active();
		}
		return $active[ $blog_id ];
	}

	/**
	 * COUNT(DISTINCT) of visitors over the current FROM, limited to the rows
	 * matching $condition (a SQL boolean over the joined aliases, e.g. the
	 * non-bounce test) when given. Single source of truth for the visitor
	 * identity, shared by the visitors and first_time_visitors metrics.
	 *
	 * NULLIF drops the uid-0 bucket: unresolved visitors collapsed into one
	 * value would otherwise count as one fake visitor and make the SQL paths
	 * disagree by one with the bitmap path, which excludes uid 0.
	 *
	 * While legacy_uid_fallback_active(), a second term counts the rows the
	 * backfill has not converted yet by their legacy uid string. Two terms
	 * rather than one int/varchar CASE: a mixed CASE types as varchar and
	 * widens the DISTINCT key for every visitor, whereas the integer term
	 * stays narrow and the string term shrinks as the backfill converts rows.
	 * Hex uids never collide with integers. A visitor with rows on both sides
	 * of the backfill cursor is counted once per side until their historic
	 * rows are converted — transient, and it ends with the migration.
	 *
	 * A derived-table FROM must expose a uid column while the fallback is
	 * active: Referrer_Shape selects statistics.uid, the session-grain
	 * subquery exposes '' (session grain only runs once the migration is
	 * complete, so the legacy term is a no-op there by construction).
	 *
	 * @param string $condition SQL boolean limiting the counted rows, '' for all rows.
	 */
	public function visitor_count_sql( string $condition = '' ): string {
		$count = $condition === ''
			? 'COUNT(DISTINCT NULLIF(statistics.uid_id, 0))'
			: "COUNT(DISTINCT CASE WHEN {$condition} THEN NULLIF(statistics.uid_id, 0) END)";
		if ( ! $this->legacy_uid_fallback_active() ) {
			return $count;
		}

		$legacy_condition = $condition === '' ? 'statistics.uid_id = 0' : "{$condition} AND statistics.uid_id = 0";
		return "({$count} + COUNT(DISTINCT CASE WHEN {$legacy_condition} THEN NULLIF(statistics.uid, '') END))";
	}

	/**
	 * Join the tables source_category_sql() references: sessions always,
	 * campaigns only while the classifier fallback (which reads
	 * campaigns.medium / campaigns.source) is still in play.
	 */
	public function with_source_category_joins(): self {
		if ( self::source_category_is_materialized() ) {
			$this->with( 'sessions' );
		} else {
			$this->with( 'sessions', 'campaigns' );
		}

		return $this;
	}

	/**
	 * Whether sessions.source_category is fully materialized: every historic
	 * session carries a stored category and new sessions get one synchronously
	 * on write. Neutral gate — the registrant (Pro, once its backfill task has
	 * completed) owns the knowledge; without a registrant (free) the column is
	 * never written, so this stays false and behavior is unchanged.
	 */
	public static function source_category_is_materialized(): bool {
		return (bool) apply_filters( 'burst_source_category_materialized', false );
	}

	/**
	 * SQL expression yielding a session's source category from the materialized
	 * column alone — no classifier CASE, no campaigns join. Only valid when
	 * source_category_is_materialized(); '' can then only occur for a session
	 * in a mid-write race, which maps to 'direct' by convention (matching the
	 * session-grain sources blocks). Single source of truth: the Pro sources
	 * queries reuse this exact expression.
	 */
	public static function source_category_materialized_sql(): string {
		return "COALESCE(NULLIF(sessions.source_category, ''), 'direct')";
	}

	/**
	 * Build canonical payload for deterministic query fingerprinting.
	 *
	 * Absolute timestamps are intentionally excluded to avoid hash drift.
	 * We use date_range_days to keep range granularity in the key.
	 *
	 * @return array<string,mixed>
	 */
	public function get_fingerprint_payload(): array {
		$date_range_days = 0;
		if ( $this->date_start > 0 && $this->date_end > 0 && $this->date_end >= $this->date_start ) {
			$date_range_days = (int) ceil( ( $this->date_end - $this->date_start ) / DAY_IN_SECONDS );
		}

		$payload = [
			'id'                => $this->get_id(),
			'select'            => $this->normalize_list_for_fingerprint( $this->select ),
			'filters'           => $this->normalize_for_fingerprint( $this->filters ),
			'filter_exclusions' => $this->normalize_for_fingerprint( $this->filter_exclusions ),
			'group_by'          => $this->normalize_list_for_fingerprint( $this->group_by ),
			'order_by'          => $this->normalize_list_for_fingerprint( $this->order_by ),
			'limit'             => $this->limit,
			'exclude_bounces'   => $this->exclude_bounces,
			'date_range_days'   => $date_range_days,
		];

		ksort( $payload );

		return $payload;
	}

	/**
	 * Get deterministic hash for this query payload.
	 */
	public function get_fingerprint_hash(): string {
		$payload_json = wp_json_encode( $this->get_fingerprint_payload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( ! is_string( $payload_json ) || $payload_json === '' ) {
			$payload_json = $this->get_id();
		}

		// Use 64-bit hash to stay compatible with existing sql_hash column length.
		return hash( 'fnv1a64', $payload_json );
	}

	/**
	 * Normalize a list where element order is not semantically relevant.
	 *
	 * @param array<mixed> $values List values.
	 * @return array<mixed>
	 */
	private function normalize_list_for_fingerprint( array $values ): array {
		$values = array_map( [ $this, 'normalize_for_fingerprint' ], $values );
		usort( $values, [ $this, 'compare_normalized_values' ] );

		return $values;
	}

	/**
	 * Recursively normalize values for deterministic hashing.
	 *
	 * Mixed in/out: this recurses over arbitrary query-state values (arrays, scalars, bool, null) and returns the same shape normalized — genuinely polymorphic.
	 */
	private function normalize_for_fingerprint( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			if ( $this->is_list_array( $value ) ) {
				$normalized = array_map( [ $this, 'normalize_for_fingerprint' ], $value );
				usort( $normalized, [ $this, 'compare_normalized_values' ] );

				return $normalized;
			}

			ksort( $value );
			foreach ( $value as $key => $item ) {
				$value[ $key ] = $this->normalize_for_fingerprint( $item );
			}

			return $value;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || $value === null ) {
			return $value;
		}

		// @phpstan-ignore-next-line.
		if ( is_numeric( $value ) && ! str_contains( (string) $value, '.' ) ) {
			return (int) $value;
		}

		if ( is_numeric( $value ) ) {
			return (float) $value;
		}

		return (string) $value;
	}

	/**
	 * Polyfill for list array detection (for PHP < 8.1 compatibility).
	 *
	 * @param array<mixed> $value Array to inspect.
	 */
	private function is_list_array( array $value ): bool {
		$expected_key = 0;
		foreach ( array_keys( $value ) as $key ) {
			if ( $key !== $expected_key ) {
				return false;
			}
			++$expected_key;
		}

		return true;
	}

	/**
	 * Compare normalized values for deterministic list sorting.
	 *
	 * Mixed $a/$b: compares already-normalized values of any type by JSON-encoding them; the inputs are inherently polymorphic.
	 */
	private function compare_normalized_values( mixed $a, mixed $b ): int {
		$encoded_a = wp_json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$encoded_b = wp_json_encode( $b, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( ! is_string( $encoded_a ) ) {
			$encoded_a = (string) $a;
		}
		if ( ! is_string( $encoded_b ) ) {
			$encoded_b = (string) $b;
		}

		return strcmp( $encoded_a, $encoded_b );
	}

	/**
	 * Get the selected metrics for the query.
	 *
	 * @return array Selected metrics.
	 */
	public function get_select(): array {
		return $this->select;
	}

	/**
	 * Get the filters applied to the query.
	 *
	 * @return array Filters array.
	 */
	public function get_filters(): array {
		return $this->filters;
	}

	/**
	 * Get the order_by value for the query.
	 *
	 * @return string[] Order by clause.
	 */
	public function get_order_by_value(): array {
		return $this->order_by;
	}

	/**
	 * Get the date modifiers applied to the query.
	 *
	 * @return array Date modifiers.
	 */
	public function get_date_modifiers(): array {
		return $this->date_modifiers;
	}

	/**
	 * Get the group_by array.
	 *
	 * @return string[] Group by clauses.
	 */
	public function get_group_by(): array {
		return $this->group_by;
	}

	/**
	 * Get the limit value.
	 *
	 * @return int Limit.
	 */
	public function get_limit(): int {
		return $this->limit;
	}

	/**
	 * Get the having array.
	 *
	 * @return array Having clauses.
	 */
	public function get_having(): array {
		return $this->having;
	}

	/**
	 * Get the custom SELECT clause.
	 *
	 * @return string Custom SELECT clause.
	 */
	public function get_custom_select(): string {
		return $this->custom_select;
	}

	/**
	 * Get the custom WHERE clause.
	 *
	 * @return string Custom WHERE clause.
	 */
	public function get_custom_where(): string {
		return $this->custom_where;
	}

	/**
	 * Get the exclude_bounces flag.
	 *
	 * @return bool Whether bounces are excluded.
	 */
	public function get_exclude_bounces(): bool {
		return $this->exclude_bounces;
	}

	/**
	 * Get the filter_exclusions map.
	 *
	 * @return array<string, string> Per-filter exclusion modes.
	 */
	public function get_filter_exclusions(): array {
		return $this->filter_exclusions;
	}

	/**
	 * Set custom WHERE clause. Strict-mode gate: refused for share-link viewers.
	 *
	 * @param string $sql    Custom WHERE SQL template.
	 * @param array  $params Prepared statement parameters.
	 * @return $this
	 */
	public function set_custom_where( string $sql, array $params ): self {
		if ( $this->strict ) {
			self::error_log( 'Statistics_Query error: custom_where is not allowed in strict mode.' );
			return $this;
		}
		$prepared = $this->get_prepared_custom_sql( $sql, 'where' );
		if ( $prepared !== '' || $sql === '' ) {
			$this->custom_where_parameters = $params;
			$this->custom_where            = $prepared;
		}
		return $this;
	}

	/**
	 * Append to custom SELECT clause. Strict-mode gate: refused for share-link viewers.
	 *
	 * @param string $sql    SQL fragment to append (template with %s/%d placeholders).
	 * @param array  $params Prepared statement parameters for this fragment.
	 * @return $this
	 */
	public function append_custom_select( string $sql, array $params ): self {
		if ( $this->strict ) {
			self::error_log( 'Statistics_Query error: custom_select is not allowed in strict mode.' );
			return $this;
		}
		// Temporarily swap parameters so get_prepared_custom_sql sees only this fragment's
		// placeholders, then restore — $this->custom_select is already-prepared SQL so the
		// fragment params must not accumulate into $this->custom_select_parameters.
		$saved_params                   = $this->custom_select_parameters;
		$this->custom_select_parameters = $params;
		$prepared                       = $this->get_prepared_custom_sql( $sql, 'select' );
		$this->custom_select_parameters = $saved_params;
		if ( $prepared !== '' ) {
			$this->custom_select .= $prepared;
		}
		return $this;
	}

	/**
	 * Set date modifiers.
	 *
	 * @param array $value Date modifiers array.
	 * @return $this
	 */
	public function set_date_modifiers( array $value ): self {
		$this->date_modifiers = $value;
		return $this;
	}

	/**
	 * Create a new Statistics_Query instance.
	 *
	 * @param string $id Query ID.
	 */
	public static function create( string $id ): self {
		return new self( $id );
	}

	/**
	 * Set the metrics to SELECT.
	 *
	 * @param string|string[] $metrics Metric keys to select.
	 * @return $this
	 */
	public function select( string|array $metrics ): self {
		$this->select = $this->sanitizer->sanitize_metrics( is_array( $metrics ) ? $metrics : [ $metrics ] );
		// The goals JOIN ON depends on the select (see get_available_joins()).
		$this->avail_joins_cache = null;
		return $this;
	}

	/**
	 * Append a raw SQL expression to the SELECT clause.
	 *
	 * @param string $sql    Raw SQL fragment (may contain %s placeholders).
	 * @param array  $params Ordered values for each %s placeholder.
	 * @return $this
	 */
	public function select_raw( string $sql, array $params = [] ): self {
		return $this->append_custom_select( $sql, $params );
	}

	/**
	 * Add a grouped WHERE condition (AND/OR group) to the query.
	 *
	 * @param array $conditions Group definition with 'relation' key and condition entries.
	 * @return $this
	 */
	public function where_group( array $conditions ): self {
		$this->additional_wheres[] = [
			'type'       => 'group',
			'conditions' => $conditions,
		];
		return $this;
	}

	/**
	 * Add an IS NULL condition for the given column.
	 *
	 * @param string $column Qualified column name.
	 * @return $this
	 */
	public function where_null( string $column ): self {
		$this->additional_wheres[] = [
			'type'   => 'null',
			'column' => $column,
		];
		return $this;
	}

	/**
	 * Add an IS NOT NULL condition for the given column.
	 *
	 * @param string $column Qualified column name.
	 * @return $this
	 */
	public function where_not_null( string $column ): self {
		$this->additional_wheres[] = [
			'type'   => 'not_null',
			'column' => $column,
		];
		return $this;
	}

	/**
	 * Add a WHERE condition.
	 *
	 * @param string $column   Qualified column name.
	 * @param mixed  $value    Value to compare against.
	 * @param string $operator SQL comparison operator.
	 * @param string $dtype    wpdb placeholder type ('%s', '%d', '%f').
	 * @return $this
	 *
	 * Mixed $value: a query value is intentionally polymorphic — string|int|float for scalar comparisons, array for IN/NOT IN, null for IS NULL.
	 */
	public function where( string $column, mixed $value, string $operator = '=', string $dtype = '%s' ): self {
		$this->additional_wheres[] = [
			'type'     => 'where',
			'column'   => $column,
			'value'    => $value,
			'operator' => $operator,
			'dtype'    => $dtype,
		];
		return $this;
	}

	/**
	 * Add a WHERE IN condition.
	 *
	 * @param string $column Qualified column name.
	 * @param array  $values Values to match.
	 * @param string $dtype  wpdb placeholder type.
	 * @return $this
	 */
	public function where_in( string $column, array $values, string $dtype = '%s' ): self {
		return $this->where( $column, $values, 'IN', $dtype );
	}

	/**
	 * Add a raw WHERE expression. Blocked in strict mode.
	 *
	 * @param string $expr   Raw SQL expression.
	 * @param array  $params Ordered values for any placeholders.
	 * @return $this
	 */
	public function where_raw( string $expr, array $params = [] ): self {
		if ( $this->strict ) {
			self::error_log( 'Statistics_Query error: where_raw is not allowed in strict mode.' );
			return $this;
		}
		$this->additional_wheres[] = [
			'expr'   => $expr,
			'params' => $params,
		];
		return $this;
	}

	/**
	 * Add a raw HAVING condition. Blocked in strict mode.
	 *
	 * @param string $condition SQL condition string.
	 * @return $this
	 */
	public function having_raw( string $condition ): self {
		if ( $this->strict ) {
			self::error_log( 'Statistics_Query error: having_raw is not allowed in strict mode.' );
			return $this;
		}
		$this->having[] = $condition;
		return $this;
	}

	/**
	 * Add a JOIN via the fluent API.
	 *
	 * @param string $alias Table alias.
	 * @param string $table Table name (without prefix).
	 * @param string $on    ON condition SQL.
	 * @param string $type  JOIN type ('INNER' or 'LEFT').
	 * @return $this
	 */
	public function join( string $alias, string $table, string $on, string $type = 'INNER' ): self {
		if ( ! isset( $this->joins[ $alias ] ) ) {
			$this->joins[ $alias ] = [
				'type'  => strtoupper( $type ),
				'table' => $table,
				'on'    => $on,
				'alias' => $alias,
			];
		}
		return $this;
	}

	/**
	 * Set GROUP BY columns.
	 *
	 * Accepts:
	 *  - a single token: 'page_url'
	 *  - a comma-separated string: 'd.ID, d.name'
	 *  - a JSON-encoded array: '["page_url","device"]'
	 *  - an actual array: [ 'page_url', 'device' ]
	 *
	 * @param string|string[] $columns GROUP BY columns.
	 * @return $this
	 */
	public function group_by( string|array $columns ): self {
		$array_values   = is_array( $columns ) ? $columns : $this->ensure_array_if_applicable( $columns );
		$this->group_by = $this->sanitizer->sanitize_group_by( is_array( $array_values ) ? $array_values : [ $array_values ] );
		return $this;
	}

	/**
	 * Set ORDER BY clause.
	 *
	 * Accepts the same shapes as group_by(): single token, comma-separated string,
	 * JSON-encoded array, or array.
	 *
	 * @param string|string[] $clause ORDER BY clause(s).
	 * @return $this
	 */
	public function order_by( string|array $clause ): self {
		$array_values   = is_array( $clause ) ? $clause : $this->ensure_array_if_applicable( $clause );
		$this->order_by = is_array( $array_values ) ? $array_values : [ $array_values ];
		$this->order_by = $this->sanitizer->validate_order_by( $this->order_by );
		return $this;
	}

	/**
	 * Set row limit.
	 *
	 * @param int $n Row limit.
	 * @return $this
	 */
	public function limit( int $n ): self {
		$this->limit = absint( $n );
		return $this;
	}

	/**
	 * Bulk-apply a query-args array to the builder. Centralizes dispatch + type
	 * coercion so callers don't need to know the per-setter signatures.
	 *
	 * Unknown keys are ignored. Values that are the wrong shape for a given setter
	 * are coerced where unambiguous (e.g. scalar→string, limit→int) and skipped
	 * with a logged warning where coercion would be lossy (e.g. non-array filters).
	 *
	 * @param array<string, mixed> $args Query args keyed by setter name.
	 * @return $this
	 */
	public function apply_args( array $args ): self {
		foreach ( $args as $key => $value ) {
			if ( $key === 'select' ) {
				if ( is_array( $value ) ) {
					$this->select( $value );
				} elseif ( is_scalar( $value ) ) {
					$this->select( (string) $value );
				} else {
					self::error_log( "Statistics_Query error: apply_args ignoring 'select' — expected string|array, got " . gettype( $value ) );
				}
			} elseif ( $key === 'group_by' ) {
				if ( is_array( $value ) ) {
					$this->group_by( $value );
				} elseif ( is_scalar( $value ) ) {
					$this->group_by( (string) $value );
				} else {
					self::error_log( "Statistics_Query error: apply_args ignoring 'group_by' — expected string|array, got " . gettype( $value ) );
				}
			} elseif ( $key === 'order_by' ) {
				if ( is_array( $value ) ) {
					$this->order_by( $value );
				} elseif ( is_scalar( $value ) ) {
					$this->order_by( (string) $value );
				} else {
					self::error_log( "Statistics_Query error: apply_args ignoring 'order_by' — expected string|array, got " . gettype( $value ) );
				}
			} elseif ( $key === 'filters' ) {
				if ( is_array( $value ) || is_string( $value ) || $value === null ) {
					$this->filters( $value );
				} else {
					self::error_log( "Statistics_Query error: apply_args ignoring 'filters' — expected array|string|null, got " . gettype( $value ) );
				}
			} elseif ( $key === 'limit' ) {
				if ( is_numeric( $value ) ) {
					$this->limit( (int) $value );
				} else {
					self::error_log( "Statistics_Query error: apply_args ignoring 'limit' — expected numeric, got " . gettype( $value ) );
				}
			}
		}
		return $this;
	}

	/**
	 * Set the date range.
	 *
	 * @param int $start Unix timestamp for range start.
	 * @param int $end   Unix timestamp for range end.
	 * @return $this
	 */
	public function date_range( int $start, int $end ): self {
		$this->date_start = absint( $start );
		$this->date_end   = absint( $end );
		// Dynamic joins (session_orders, order_items, …) bake the date range into
		// their subquery SQL at resolve time; cached resolution would otherwise
		// retain stale dates if date_range() is called after the first with().
		$this->avail_joins_cache = null;
		// The period offsets depend on the DST transitions inside the range.
		$this->tz_offsets_cache = null;
		return $this;
	}

	/**
	 * Set filters. Invalidates the registered-joins cache because the goals JOIN ON is
	 * built with the current goal_id (see get_available_joins()).
	 *
	 * Accepts an array, a JSON-encoded array string, or any falsy/empty scalar
	 * (treated as "no filters"). Anything else is logged and ignored.
	 *
	 * @param array<string, mixed>|string|null $filters Filter key/value pairs.
	 * @return $this
	 */
	public function filters( array|string|null $filters ): self {
		if ( ! is_array( $filters ) ) {
			if ( $filters === null || $filters === '' ) {
				$filters = [];
			} else {
				$decoded = json_decode( $filters, true );
				if ( is_array( $decoded ) ) {
					$filters = $decoded;
				} else {
					self::error_log( 'Statistics_Query error: filters() ignoring non-array value: ' . substr( $filters, 0, 100 ) );
					$filters = [];
				}
			}
		}

		$this->apply_filter_values( $filters );
		return $this;
	}

	/**
	 * Get the prepared custom WHERE clause
	 *
	 * @return string Prepared custom WHERE clause
	 */
	public function get_prepared_custom_sql( string $custom_sql, string $context ): string {
		global $wpdb;

		if ( empty( $custom_sql ) ) {
			return '';
		}

		$custom_parameters = $context === 'select' ? $this->custom_select_parameters : $this->custom_where_parameters;

		if ( ! $this->sanitizer->validate_custom_sql_safety( $custom_sql, $context ) ) {
			self::error_log( "Statistics_Query error: Custom $context clause failed safety validation. Returning empty custom_" . $context );
			return '';
		}

		// Only %s, %d, %f are real placeholders; a bare '%' (e.g. inside LIKE '%term%') is not.
		$placeholder_count = preg_match_all( '/%[sdf]/', $custom_sql );
		if ( $placeholder_count !== count( $custom_parameters ) ) {
			self::error_log(
				'Statistics_Query error: Custom SQL clause placeholder count (' . $placeholder_count
				. ') does not match parameter count (' . count( $custom_parameters )
				. '). Returning empty custom_' . $context
			);
			return '';
		}

		if ( $placeholder_count === 0 ) {
			return $custom_sql;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The custom sql does not contain dynamic properties, any dynamic data is prepared below.
		return $wpdb->prepare( $custom_sql, ...$custom_parameters );
	}

	/**
	 * Check if bounces should be excluded from statistics.
	 *
	 * @return bool True if bounces should be excluded, false otherwise.
	 */
	private function exclude_bounces(): bool {
		if ( ! isset( $this->filters['bounces'] ) ) {
			return false;
		}

		return $this->filters['bounces'] === 'exclude';
	}

	/**
	 * Check if strict mode is enabled
	 *
	 * @return bool True if strict mode is enabled.
	 */
	public function is_strict(): bool {
		return $this->strict;
	}

	/**
	 * Decide whether this query instance runs in strict mode.
	 *
	 * Strict mode = consumer is NOT a trusted Burst caller. It returns true only for
	 * contexts with no logged-in Burst capability: frontend shortcodes and
	 * unauthenticated requests. Logged-in Burst REST callers with view_burst_statistics
	 * — which by design includes share-link viewers — are non-strict and may use the
	 * full SELECT/WHERE surface. Share-link scope is enforced separately (tab map,
	 * per-datatable metric allow-list, date/filter restrictions), not by strict mode,
	 * so do not add is_shareable_link_viewer() here.
	 */
	private function compute_strict_mode(): bool {
		return ! $this->has_admin_access();
	}

	/**
	 * Add a SELECT expression to the accumulator.
	 *
	 * @param string  $expression SQL expression (should include AS alias).
	 * @param mixed[] $params     Prepared-statement params for the expression.
	 * @return $this
	 */
	public function add_select( string $expression, array $params = [] ): self {
		$this->accumulated_selects[] = [
			'expr'   => $expression,
			'params' => $params,
		];
		return $this;
	}

	/**
	 * Request one or more named joins from Join_Registry. Each key's depends_on chain
	 * (e.g. 'locations' → 'sessions') is added first so dependents emit after their
	 * dependencies. First write wins on alias collision.
	 *
	 * @param string ...$keys Join keys defined in Join_Registry (e.g. 'sessions', 'goals').
	 * @return $this
	 */
	public function with( string ...$keys ): self {
		$available = $this->get_available_joins();
		$add       = function ( string $key ) use ( $available, &$add ): void {
			// Already added — first-write-wins. Common during dep recursion (e.g.
			// with('locations') pulls 'sessions', then a later with('sessions') no-ops).
			if ( isset( $this->joins[ $key ] ) ) {
				return;
			}

			// Unknown registry key — caller asked for a join that was never registered
			// via Join_Registry::register() / register_dynamic().
			if ( ! isset( $available[ $key ] ) ) {
				self::error_log( "Statistics_Query::with(): unknown join key '{$key}' — not registered in Join_Registry." );
				return;
			}

			foreach ( $available[ $key ]['depends_on'] ?? [] as $dep ) {
				$add( $dep );
			}
			$this->joins[ $key ] = $available[ $key ] + [ 'alias' => $key ];
		};
		foreach ( $keys as $key ) {
			$add( $key );
		}
		return $this;
	}

	/**
	 * Request the session-grain FROM subquery for this query. The swap happens
	 * during the build via the registered From strategy; the caller owns the
	 * eligibility decision (metrics, filters, readiness).
	 *
	 * @return $this
	 */
	public function request_session_grain_from(): self {
		$this->session_grain_from_requested = true;
		return $this;
	}

	/**
	 * Whether a caller requested the session-grain FROM subquery.
	 */
	public function is_session_grain_from_requested(): bool {
		return $this->session_grain_from_requested;
	}

	/**
	 * Set a subquery as the FROM clause. Only effective when called from a From
	 * strategy during the build: build_query_internal() resets this at the
	 * start of every build.
	 *
	 * @param \Burst\Admin\Database\Query $inner The inner Query object.
	 * @param string                      $alias The alias for the subquery.
	 * @return $this
	 */
	public function set_from_subquery( Query $inner, string $alias ): self {
		$this->from_subquery_obj = $inner;
		$this->from_alias        = $alias;
		return $this;
	}

	/**
	 * Add GROUP BY alias rewrites (e.g. 'parameter' → 'params.parameter, params.value').
	 *
	 * @param array<string, string> $aliases Map of group_by token → actual SQL expression.
	 * @return $this
	 */
	public function set_group_by_aliases( array $aliases ): self {
		$this->group_by_aliases = array_merge( $this->group_by_aliases, $aliases );
		return $this;
	}

	/**
	 * Get the site's UTC offsets over the date range (cached per instance).
	 *
	 * One entry for a range without a DST transition, one extra entry per
	 * transition otherwise, so period buckets use the offset that applied to
	 * each hit instead of today's offset.
	 *
	 * @return array<int, array{0: int, 1: int}> List of [ from_timestamp, offset_in_seconds ] pairs, ascending.
	 */
	public function get_tz_offsets(): array {
		if ( $this->tz_offsets_cache === null ) {
			$this->tz_offsets_cache = self::compute_tz_offsets( $this->get_date_start(), $this->get_date_end() );
		}
		return $this->tz_offsets_cache;
	}

	/**
	 * Get the MySQL date format string for period grouping (cached per instance).
	 *
	 * @return string Format string, or '' if no period grouping.
	 */
	public function get_period_sql_format(): string {
		if ( $this->period_fmt_cache === null ) {
			$date_modifiers         = $this->get_date_modifiers();
			$this->period_fmt_cache = $date_modifiers['sql_date_format'] ?? '';
		}
		return $this->period_fmt_cache;
	}

	/**
	 * Resolve every registered JOIN definition (static + dynamic) for this query and bake
	 * the goal_id filter into the goals JOIN ON clause when set. Cached per instance;
	 * invalidated by set_filters() because the goals ON depends on the current goal_id.
	 *
	 * The goals join only feeds the conversion metrics; which rows the goal filter keeps
	 * is decided by the session semi-join in add_goal_session_condition(). The goal id
	 * is baked into the ON so those metrics count completions of the filtered goal
	 * only. It is not added as a WHERE because goals is a LEFT JOIN — a WHERE on
	 * goals.goal_id would filter out rows with no matching goal row, silently
	 * downgrading the LEFT JOIN to an INNER JOIN and breaking conversion-rate math
	 * where the denominator must include sessions with no conversion.
	 *
	 * @return array<string, array{table: string, on: string, type?: string, depends_on?: array}>
	 */
	private function get_available_joins(): array {
		if ( $this->avail_joins_cache !== null ) {
			return $this->avail_joins_cache;
		}
		$available_joins = Join_Registry::resolve( $this );
		$filters         = $this->get_filters();
		$goal_id_filter  = $filters['goal_id'] ?? 0;
		if ( isset( $available_joins['goals'] ) ) {
			// The campaign and parameter attribution shapes drop the goal_id WHERE
			// (see should_suppress_goal_id_filter()), so the session NOT IN that
			// normally carries an exclusion is never added. The ON is then the only
			// goal constraint left and has to be negated itself, or `!5` would
			// count exactly the completions of goal 5.
			$is_negated                      = $this->should_suppress_goal_id_filter()
				&& 'exclude' === ( $this->get_filter_exclusions()['goal_id'] ?? 'include' );
			$available_joins['goals']['on'] .= self::goal_condition_sql( $goal_id_filter, 'goals.goal_id', $is_negated );
		}
		$this->avail_joins_cache = $available_joins;
		return $available_joins;
	}

	/**
	 * SQL fragment (" AND <column> ...", or '' when no goal filter is active)
	 * enforcing the goal_id filter on a goals join. Single source of truth for
	 * every goals-join builder — the hit-keyed ON baking above, the
	 * session-keyed derived table in Session_Grain_Shape and the session
	 * semi-join of the filter itself — so all paths count the same completions.
	 * An exclusion normally uses the same condition: add_goal_session_condition()
	 * negates it in the WHERE (`session_id NOT IN`).
	 *
	 * @param mixed  $goal_id_filter The goal_id filter value: 'all', a goal id, or 0/absent.
	 *                               Mixed because filter values arrive as strings or ints from the REST layer.
	 * @param string $column         Qualified goal id column (e.g. 'goals.goal_id').
	 * @param bool   $is_negated     Negate the condition in the join itself. Only for
	 *                               queries without the goal_id WHERE (see get_available_joins()).
	 */
	public static function goal_condition_sql( mixed $goal_id_filter, string $column, bool $is_negated = false ): string {
		global $wpdb;
		if ( 'all' === $goal_id_filter ) {
			$active_goal_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->prefix}burst_goals WHERE status = 'active'" );
			if ( empty( $active_goal_ids ) ) {
				// Excluding an empty set excludes nothing.
				return $is_negated ? '' : ' AND 1 = 0';
			}
			$in_operator = $is_negated ? 'NOT IN' : 'IN';
			return " AND {$column} {$in_operator} (" . implode( ',', array_map( 'intval', $active_goal_ids ) ) . ')';
		}
		if ( (int) $goal_id_filter > 0 ) {
			// An exclusion normally joins on `=` as well: the join finds the
			// completions of this goal and the WHERE keeps the rows without one
			// (see add_filter_condition()). Joining on `!=` would match every
			// other completed goal, one row each.
			$operator = $is_negated ? '!=' : '=';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- operator and column are fixed tokens, value is prepared.
			return (string) $wpdb->prepare( " AND {$column} {$operator} %d", (int) $goal_id_filter );
		}
		return '';
	}

	/**
	 * Build a Query object from all accumulated state. No parameters — self-contained.
	 */
	/**
	 * Emit a fixed `statistics.ID` SELECT and skip metric handling on the next build.
	 *
	 * The column is fixed and not user-controlled, so it is permitted even in strict
	 * mode (where arbitrary custom selects are blocked) — the IDs are consumed only as
	 * an IN(...) subquery, never returned to the caller.
	 *
	 * @return $this
	 */
	public function select_statistic_ids(): self {
		$this->select_statistic_ids = true;
		return $this;
	}

	/**
	 * Correlate this (sub)query to an outer column via `statistics.ID = <column>`.
	 *
	 * The condition is emitted directly during build, so — like select_statistic_ids() — it
	 * works even in strict mode (where where_raw() is blocked). The caller is responsible for
	 * passing a trusted, validated column reference (never request data).
	 *
	 * @param string $column Outer column reference (e.g. 's.ID').
	 * @return $this
	 */
	public function correlate_statistic_id( string $column ): self {
		$this->correlate_statistic_id_to = $column;
		return $this;
	}

	/**
	 * Build a prepared, correlated `EXISTS ( … )` clause that is true for outer rows whose
	 * statistic matches the active filters within the given date range.
	 *
	 * Feature blocks that assemble their own SQL (search terms, external links, forms) splice
	 * the result into their WHERE so the standard browser / page / referrer / country / …
	 * filters apply exactly as on the regular datatable query path. `$correlate_column` is the
	 * outer column holding the statistic id (e.g. `s.ID`, `ss.statistic_id`); the subquery is
	 * tied to it via `statistics.ID = <correlate_column>`.
	 *
	 * EXISTS — rather than `IN ( SELECT id … )` — is deliberate: it is a semi-join, so it never
	 * materialises the (potentially millions, on an all-time + filter query) set of matching
	 * ids, and it cannot double-count when a filter uses a 1:many join (e.g. `parameter`). Per
	 * outer row it is a primary-key seek on `statistics.ID`, so cost scales with the number of
	 * outer rows, not with how many statistics match the filter.
	 *
	 * Returns '' when no filters are active — callers then skip the constraint entirely.
	 *
	 * The returned SQL is already prepared (placeholder values substituted). When splicing it
	 * into a string passed through $wpdb->prepare() again, escape literal '%' first via
	 * str_replace( '%', '%%', $sql ) so the second prepare pass leaves LIKE wildcards intact.
	 *
	 * @param array  $filters          Active filter key/value pairs.
	 * @param int    $date_start       Range start as a Unix timestamp.
	 * @param int    $date_end         Range end as a Unix timestamp.
	 * @param string $correlate_column Outer column holding the statistic id (e.g. 's.ID').
	 * @return string Prepared `EXISTS ( … )` clause, or '' when no filters are active.
	 */
	public static function filtered_statistics_exists_sql( array $filters, int $date_start, int $date_end, string $correlate_column ): string {
		if ( empty( $filters ) ) {
			return '';
		}

		// $correlate_column is developer-supplied (never request data), but validate its shape
		// as defense-in-depth before splicing it into the raw correlation condition.
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*$/', $correlate_column ) ) {
			self::error_log( 'Statistics_Query error: filtered_statistics_exists_sql() rejected correlate column: ' . $correlate_column );
			return '';
		}

		$query = self::create( 'filtered_statistics_exists' )
			->date_range( $date_start, $date_end )
			->filters( $filters )
			->select_statistic_ids()
			->correlate_statistic_id( $correlate_column );

		// Honour share-link restrictions (date/filter tightening) like fetch() does.
		$query->enforce_share_link_restrictions();

		// If share-link restrictions stripped every filter, there is nothing left to
		// constrain on — skip the clause rather than emit an unbounded correlated scan.
		if ( empty( $query->get_filters() ) ) {
			return '';
		}

		return 'EXISTS ( ' . $query->to_query()->prepare_sql() . ' )';
	}

	/**
	 * Attach joins for identifying the referring page (internal previous hit or external session referrer).
	 *
	 * Joins burst_sessions as `sess` and the immediately preceding distinct hit as `prev`.
	 *
	 * @param Query  $query         The query builder instance.
	 * @param string $current_alias The alias for the current burst_statistics row (default 's').
	 * @return Query The query instance with left joins attached.
	 */
	public static function join_referring_page( Query $query, string $current_alias = 's' ): Query {
		global $wpdb;
		$stats_table = $wpdb->prefix . 'burst_statistics';
		$alias       = preg_replace( '/[^a-zA-Z0-9_]/', '', $current_alias );

		return $query
			->left_join( 'burst_sessions', "{$alias}.session_id = sess.ID", 'sess' )
			->left_join(
				'burst_statistics',
				"prev.ID = ( SELECT MAX(p.ID) FROM {$stats_table} p WHERE p.session_id = {$alias}.session_id AND p.ID < {$alias}.ID AND p.page_url != {$alias}.page_url )",
				'prev'
			);
	}

	/**
	 * Get SQL CASE expression that evaluates the referring page or fallback.
	 *
	 * Preference order:
	 * 1. Preceding page URL from the same session (prev.page_url)
	 * 2. Session referrer (sess.referrer)
	 * 3. Default fallback expression
	 *
	 * @param string $default_sql Fallback SQL expression (e.g. "''" or "'Direct / unknown'").
	 * @return string CASE expression SQL snippet.
	 */
	public static function get_referring_page_case_sql( string $default_sql = "''" ): string {
		return "CASE
			WHEN prev.page_url IS NOT NULL AND prev.page_url != '' THEN prev.page_url
			WHEN sess.referrer IS NOT NULL AND sess.referrer != '' THEN sess.referrer
			ELSE {$default_sql}
		END";
	}

	/**
	 * Compile the current builder state into an executable Query object.
	 *
	 * @return Query The compiled query ready for prepare_sql() or execution.
	 */
	public function to_query(): Query {
		// Snapshot joins so per-build additions by From_Strategy / metric handlers don't
		// leak into the next to_query() call. Durable entries added by the caller via
		// ->join() / ->with() before to_query() are restored at the end.
		$durable_joins  = $this->joins;
		$durable_wheres = $this->additional_wheres;
		try {
			return $this->build_query_internal();
		} finally {
			$this->joins             = $durable_joins;
			$this->additional_wheres = $durable_wheres;
		}
	}

	/**
	 * Build the Query object. Called from to_query() inside a snapshot/restore guard.
	 */
	private function build_query_internal(): Query {
		$this->accumulated_selects               = [];
		$this->from_subquery_obj                 = null;
		$this->from_alias                        = 'statistics';
		$this->group_by_aliases                  = [];
		$this->hydrate_page_urls                 = false;
		$this->dictionary_page_reads             = false;
		$this->filter_page_urls_on_visibility    = false;
		$this->has_page_id_visibility_condition  = false;
		$this->has_page_url_visibility_condition = false;
		// NOTE: additional_wheres is intentionally NOT reset here. It holds caller-supplied
		// conditions from ->where()/->where_group()/->where_raw()/->where_not_null(), which
		// must survive into the build. to_query() snapshots and restores it (like joins) so
		// any per-build additions by From_Strategy / metric handlers don't leak across builds.

		// Order matters: strategy first (it may set the FROM subquery and add joins via
		// join()), then metric handlers (read selected metrics and call with() to add
		// named joins). Custom-select callers still go through the metric loop so handlers
		// can add their joins even when the SELECT is overridden.
		$needs_page_identity = in_array( 'page_url', $this->get_group_by(), true ) || isset( $this->filters['page_url'] );
		$needs_page_identity = $needs_page_identity || (bool) array_intersect( $this->get_select(), [ 'page_weight', 'co2', 'measured_pageviews', 'page_weight_samples' ] );
		// A caller grouping on the stored column reads it under the legacy rule.
		$blocks_page_identity = in_array( 'statistics.page_id', $this->get_group_by(), true );
		foreach ( $this->additional_wheres as $entry ) {
			if ( 'group' === ( $entry['type'] ?? '' ) ) {
				// Query::where_group() accepts plain columns only, so a grouped
				// page condition keeps the whole request on one (legacy) rule.
				$blocks_page_identity = $blocks_page_identity || $this->group_has_page_id( $entry['conditions'] );
			} elseif ( 'statistics.page_id' === ( $entry['column'] ?? '' ) ) {
				$needs_page_identity  = true;
				$blocks_page_identity = $blocks_page_identity
					|| 'where' !== $entry['type']
					|| ! in_array( strtoupper( (string) $entry['operator'] ), [ '=', '!=', 'IN', 'NOT IN' ], true );
			}
		}
		if ( $needs_page_identity && ! $blocks_page_identity && ! $this->status_filter_allows_404() && ! $this->session_grain_from_requested ) {
			$this->dictionary_page_reads = ( new Page_Url_Read_Selection() )->is_enabled();
		}
		$strategy = From_Strategy_Registry::resolve( $this->get_id() );
		$strategy?->apply( $this );

		// Filter-only mode: feature blocks reuse this builder solely to resolve the set of
		// statistics rows matching the active filters. Emit a fixed, safe SELECT and skip
		// metric handling. statistics.ID is not user-controlled and is consumed only as an
		// IN(...) subquery, so it is allowed even in strict mode (where custom selects are not).
		if ( $this->select_statistic_ids ) {
			$this->accumulated_selects = [
				[
					'expr'   => 'statistics.ID',
					'params' => [],
				],
			];
		}

		$custom_select = $this->select_statistic_ids ? '' : $this->get_custom_select();
		foreach ( ( $this->select_statistic_ids ? [] : $this->get_select() ) as $metric ) {
			$handler = Metric_Registry::get( $metric );
			if ( $handler !== null ) {
				$handler->apply( $this );
			} elseif ( $custom_select === '' ) {
				// Chain-safe: handlers receive an accumulating SQL value (initially '')
				// so multiple registrants (core geo, Pro campaigns/ecommerce) compose
				// without clobbering each other. Each returns the incoming value when it
				// does not own the metric.
				$expr = apply_filters( 'burst_select_sql_for_metric', '', $metric, $this );
				if ( $expr !== $metric && $expr !== '' && $expr !== false ) {
					$safe_alias                  = preg_replace( '/[^a-zA-Z0-9_]/', '', $metric );
					$this->accumulated_selects[] = [
						'expr'   => "$expr AS $safe_alias",
						'params' => [],
					];
				}
			}
		}
		if ( $custom_select !== '' ) {
			$this->accumulated_selects = [
				[
					'expr'   => $custom_select,
					'params' => [],
				],
			];
		}

		// Guard against silent SELECT *: if no metric handler accumulated a SELECT
		// expression and no custom_select was supplied, force an explicit literal so
		// the downstream SELECT cannot leak every column of burst_statistics. This
		// path is reachable e.g. when select_raw() no-ops in strict mode.
		if ( empty( $this->accumulated_selects ) ) {
			self::error_log( 'Statistics_Query error: build_query_internal produced no SELECT expressions; emitting "SELECT 0" placeholder. Query id: ' . $this->get_id() );
			$this->accumulated_selects[] = [
				'expr'   => '0 AS empty_select_guard',
				'params' => [],
			];
		}

		// Filter-driven auto-join. Filter_Registry maps frontend filter keys to qualified
		// SQL columns (e.g. 'country_code' → 'locations.country_code'). Pull in any
		// registry alias whose column is referenced by a filter but not yet joined.
		$filter_map = Filter_Registry::all();
		foreach ( $this->get_filters() as $filter_key => $_value ) {
			if ( $filter_key === 'source_category' ) {
				// The materialized column needs no classifier fallback, so the
				// campaigns join (keyed on the hit id) can be skipped entirely.
				$this->with_source_category_joins();
				continue;
			}
			// The goal filter is a session semi-join (see
			// add_goal_session_condition()) and reads no column of the goals join.
			if ( $filter_key === 'goal_id' ) {
				continue;
			}
			$col = $filter_map[ $filter_key ] ?? '';
			if ( $col === '' || strpos( $col, '.' ) === false ) {
				continue;
			}
			$alias = strstr( $col, '.', true );
			// 'statistics' is the base FROM table, never registered as a join.
			if ( $alias === 'statistics' ) {
				continue;
			}
			if ( ! isset( $this->joins[ $alias ] ) ) {
				$this->with( $alias );
			}
		}

		if ( $this->dictionary_page_reads ) {
			$this->key_page_weight_joins_on_identity();
		}

		$q = Query::create();

		if ( $this->from_subquery_obj !== null ) {
			$q->from_subquery( $this->from_subquery_obj, $this->from_alias );
		} else {
			$q->from( 'burst_statistics', 'statistics' );
		}

		// JOINs emit in caller insertion order. A FROM subquery alias must not be
		// re-emitted as a JOIN — MySQL rejects `... AS statistics INNER JOIN ... AS
		// statistics ...`.
		$from_alias = $this->from_subquery_obj !== null ? $this->from_alias : '';
		foreach ( $this->joins as $alias => $join ) {
			if ( $alias === $from_alias ) {
				continue;
			}
			( $join['type'] ?? 'INNER' ) === 'LEFT'
				? $q->left_join( $join['table'], $join['on'], $alias )
				: $q->inner_join( $join['table'], $join['on'], $alias );
		}

		$this->build_filter_where( $q );

		// Exclude 404 hits (stored with page_type '404') unless a status filter is explicitly set.
		$filters = $this->get_filters();
		if ( ! isset( $filters['status'] ) ) {
			$q->where( 'statistics.page_type', '404', '!=' );
		}

		if ( $this->get_date_start() > 0 && $this->get_date_end() > 0 ) {
			$q->where_between( 'statistics.time', $this->get_date_start(), $this->get_date_end(), '%d' );
		}

		// Correlated EXISTS support: tie this subquery to an outer statistic id. Emitted here
		// (not via where_raw) so it survives strict mode. The column is validated by the caller.
		if ( $this->correlate_statistic_id_to !== '' ) {
			$q->where_raw( 'statistics.ID = ' . $this->correlate_statistic_id_to );
		}

		foreach ( $this->accumulated_selects as [ 'expr' => $expr, 'params' => $params ] ) {
			$q->select_raw( $expr, $params );
		}

		$period_fmt = $this->get_period_sql_format();
		if ( $period_fmt !== '' ) {
			$q->period_select( $this->get_tz_offsets(), $period_fmt );
		}

		foreach ( $this->additional_wheres as $entry ) {
			$type = $entry['type'] ?? 'raw';
			if ( $type === 'group' ) {
				$q->where_group( $entry['conditions'] );
			} elseif ( $type === 'null' ) {
				$q->where_null( $entry['column'] );
			} elseif ( $type === 'not_null' ) {
				$q->where_not_null( $entry['column'] );
			} elseif ( $type === 'where' ) {
				if ( $this->dictionary_page_reads && 'statistics.page_id' === $entry['column'] ) {
					// Only these four operators select dictionary reads, see build_query_internal().
					$match = ( new Page_Url_Read_Selection() )->identity_in_sql( 'statistics', (array) $entry['value'] );
					$q->where_raw( in_array( strtoupper( $entry['operator'] ), [ '!=', 'NOT IN' ], true ) ? "NOT {$match}" : $match );
				} else {
					$q->where( $entry['column'], $entry['value'], $entry['operator'], $entry['dtype'] );
				}
			} else {
				$q->where_raw( $entry['expr'], $entry['params'] );
			}
		}

		$group_cols = $this->get_group_by();
		if ( ! empty( $group_cols ) ) {
			$aliases = $this->group_by_aliases;
			$fixed   = array_map(
				static function ( string $col ) use ( $aliases ): string {
					return $aliases[ trim( $col ) ] ?? $col;
				},
				$group_cols
			);
			if ( $this->dictionary_page_reads && $this->hydrate_page_urls ) {
				$q->group_by_raw( implode( ', ', $fixed ) );
			} else {
				$q->group_by( implode( ', ', $fixed ) );
			}
		}

		$order_parts = $this->get_order_by_value();
		if ( ! empty( $order_parts ) ) {
			// Values pass Statistics_Sanitizer::validate_order_by(): allowlist or regex limited to
			// [a-zA-Z_]\w*( (ASC|DESC))?. No injection chars survive the gate, but
			// esc_sql is retained as defense-in-depth.
			$q->order_by_raw( implode( ', ', array_map( static fn( string $v ): string => (string) esc_sql( $v ), $order_parts ) ) );
		}

		if ( $this->get_limit() > 0 ) {
			$q->limit( $this->get_limit() );
		}

		foreach ( $this->get_having() as $condition ) {
			$condition_string = is_array( $condition ) ? implode( ' ', $condition ) : (string) $condition;
			$q->having_raw( $condition_string );
		}

		return $q;
	}

	/**
	 * Compute the site's UTC offsets between two timestamps.
	 *
	 * @param int $start Range start timestamp.
	 * @param int $end   Range end timestamp.
	 * @return array<int, array{0: int, 1: int}> List of [ from_timestamp, offset_in_seconds ] pairs, ascending.
	 */
	private static function compute_tz_offsets( int $start, int $end ): array {
		$timezone = wp_timezone();
		// A fixed-offset timezone (gmt_offset setting) has no transitions and returns false.
		$transitions = $end > $start ? $timezone->getTransitions( $start, $end ) : false;
		if ( empty( $transitions ) ) {
			return [ [ $start, $timezone->getOffset( new \DateTimeImmutable( '@' . $start ) ) ] ];
		}

		$offsets = [];
		foreach ( $transitions as $transition ) {
			$offsets[] = [ (int) $transition['ts'], (int) $transition['offset'] ];
		}
		return $offsets;
	}

	/**
	 * Returns true when the query spans more than 30 days (triggers longer cache TTLs and timeouts).
	 */
	private function is_expensive_aggregation_window(): bool {
		return $this->compute_date_range_days() > 30;
	}

	/**
	 * Compute the date range in days from the current date_start/date_end.
	 *
	 * @return int Number of days (0 if timestamps are unset or invalid).
	 */
	private function compute_date_range_days(): int {
		$start = $this->get_date_start();
		$end   = $this->get_date_end();
		if ( $start <= 0 || $end <= 0 || $end < $start ) {
			return 0;
		}
		return (int) ceil( ( $end - $start ) / DAY_IN_SECONDS );
	}

	/**
	 * Resolve the per-query SQL execution timeout in milliseconds.
	 *
	 * @return int Timeout in milliseconds.
	 */
	private function get_query_timeout_ms(): int {
		return $this->resolve_query_timeout_ms(
			'burst_query_timeout_ms',
			'burst_query_timeout_ms_background',
			$this,
			30000,
			900000,
			0,
			true
		);
	}

	/**
	 * Resolve the result cache TTL in seconds. Extended for expensive (>30 day) windows.
	 *
	 * @return int TTL in seconds.
	 */
	private function get_query_cache_ttl(): int {
		$default_ttl = 30;
		if ( $this->is_expensive_aggregation_window() ) {
			$default_ttl = 300;
		}
		// Ranges that end before today (site timezone) aggregate closed days
		// only — that data no longer changes, so an hour of caching is safe
		// without invalidation machinery. Ranges touching today (including the
		// live/today blocks) keep the short TTL so current numbers stay fresh.
		if ( $this->range_ends_before_today() ) {
			$default_ttl = HOUR_IN_SECONDS;
		}
		$option_ttl = (int) get_option( 'burst_query_results_cache_ttl', -1 );
		if ( $option_ttl >= 0 ) {
			$default_ttl = $option_ttl;
		}
		return max( 0, (int) apply_filters( 'burst_query_results_cache_ttl', $default_ttl, $this ) );
	}

	/**
	 * Whether the query's date range ends before today's start in the site
	 * timezone — i.e. it aggregates closed days only.
	 */
	private function range_ends_before_today(): bool {
		$end = $this->get_date_end();
		if ( $end <= 0 ) {
			return false;
		}
		return $end < ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();
	}

	/**
	 * Check whether single-flight deduplication is active (requires an external object cache).
	 */
	private function is_query_single_flight_enabled(): bool {
		$enabled = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
		return (bool) apply_filters( 'burst_query_single_flight_enabled', $enabled, $this );
	}

	/**
	 * How long (ms) a second request should poll waiting for the first to populate the cache.
	 *
	 * @return int Wait time in milliseconds.
	 */
	private function get_query_single_flight_wait_ms(): int {
		return max( 0, (int) apply_filters( 'burst_query_single_flight_wait_ms', 1200, $this ) );
	}

	/**
	 * Compute the single-flight lock TTL in seconds from the query timeout.
	 *
	 * @param int $timeout_ms Query timeout in milliseconds.
	 * @return int Lock TTL in seconds.
	 */
	private function get_query_single_flight_lock_ttl( int $timeout_ms ): int {
		$derived_ttl = (int) ceil( $timeout_ms / 1000 ) + 2;
		$default_ttl = max( 5, $derived_ttl );
		return max( 1, (int) apply_filters( 'burst_query_single_flight_lock_ttl', $default_ttl, $this, $timeout_ms ) );
	}

	/**
	 * Compute the cooldown TTL (seconds) applied after a timed-out query to prevent hammering.
	 *
	 * @param int $timeout_ms Query timeout in milliseconds.
	 * @return int Cooldown TTL in seconds.
	 */
	private function get_query_timeout_cooldown_ttl( int $timeout_ms ): int {
		$expensive_window = $this->is_expensive_aggregation_window();
		$base             = $expensive_window
			? max( 60, (int) ceil( $timeout_ms / 1000 ) )
			: max( 30, (int) ceil( $timeout_ms / 1000 ) );
		return (int) apply_filters( 'burst_query_timeout_cooldown_ttl', $base, $this, $timeout_ms );
	}

	/**
	 * Apply all active filters as WHERE conditions on the given Query object.
	 *
	 * @param Query $query The query being assembled.
	 */
	private function build_filter_where( Query $query ): void {
		$filters          = $this->get_filters();
		$possible_filters = Filter_Registry::all();

		// goal_id is normally enforced as a session semi-join (see add_goal_session_condition()).
		// When campaign/parameter attribution shapes are active, the goals JOIN ON constraint
		// (see get_available_joins()) is the correct one and a WHERE would double-filter the
		// attribution subquery results.
		if ( $this->should_suppress_goal_id_filter() ) {
			unset( $possible_filters['goal_id'] );
		}

		// Frontend sends human-readable values for these filters (e.g. browser='Chrome'); the
		// SQL columns store lookup-table IDs. Resolve to IDs before building WHERE clauses.
		$mappable = [ 'browser', 'browser_version', 'platform', 'device' ];
		foreach ( $filters as $filter_name => $filter_value ) {
			if ( in_array( $filter_name, $mappable, true ) ) {
				$filters[ $filter_name ] = burst_loader()->frontend->tracking->get_lookup_table_id( $filter_name, $filter_value );
			}
		}

		// Handle virtual filters that have no SQL column mapping in Filter_Registry.
		if ( ! empty( $filters['source_category'] ) ) {
			$sc_value      = $filters['source_category'];
			$sc_is_exclude = ( $this->get_filter_exclusions()['source_category'] ?? 'include' ) === 'exclude';
			$this->add_filter_condition( $query, 'source_category', '', $sc_value, $sc_is_exclude );
			unset( $filters['source_category'] );
		}

		// A total filtered on a page must not describe a page the lists leave
		// out: a wildcard filter would otherwise spell out a hidden path.
		if ( isset( $filters['page_url'] ) && '' !== (string) $filters['page_url'] ) {
			$this->add_page_filter_visibility_condition( $query );
		}

		foreach ( $filters as $filter => $value ) {
			if ( ! array_key_exists( $filter, $possible_filters ) ) {
				continue;
			}
			if ( $filter === 'status' && $value === 'all' ) {
				continue;
			}
			$column     = $possible_filters[ $filter ];
			$is_exclude = ( $this->get_filter_exclusions()[ $filter ] ?? 'include' ) === 'exclude';
			$this->add_filter_condition( $query, $filter, $column, $value, $is_exclude );
		}

		$custom = $this->get_custom_where();
		if ( $custom !== '' ) {
			$stripped = trim( preg_replace( '/^AND\s+/i', '', trim( $custom ) ) );
			if ( $stripped !== '' ) {
				$query->where_raw( str_replace( '%', '%%', $stripped ) );
			}
		}
	}

	/**
	 * Whether the query itself joins burst_parameters under the 'params' alias:
	 * the registered join for a selected 'parameter' metric, or the FROM
	 * subquery of Parameter_Conversion_Shape. Those queries group by parameter,
	 * so the parameter filter stays a row-level condition on that alias.
	 */
	private function has_parameter_rows(): bool {
		return isset( $this->joins['params'] ) || $this->from_alias === 'params';
	}

	/**
	 * Apply the parameter filter as a correlated (NOT) EXISTS on burst_parameters.
	 *
	 * A hit has one burst_parameters row per URL parameter, so joining the table to
	 * filter on it repeats the hit once per matching row: sums such as revenue and
	 * pageviews were multiplied, and an exclusion matched every other parameter of
	 * the hit. A semi-join never repeats a row, and per hit it is an index seek on
	 * (statistic_id, parameter, value). A value with '=' matches one parameter and
	 * value, a bare value matches a parameter name or a value.
	 *
	 * @param Query  $query      The query being assembled.
	 * @param string $value      Filter value, e.g. 'utm_source=google' or 'ref'.
	 * @param bool   $is_exclude Whether to keep the hits without a matching parameter.
	 */
	private function add_parameter_exists_condition( Query $query, string $value, bool $is_exclude ): void {
		global $wpdb;
		$value = sanitize_text_field( $value );
		if ( str_contains( $value, '=' ) ) {
			[ $name, $param_value ] = explode( '=', $value, 2 );
			$match                  = 'p_filter.parameter = %s AND p_filter.value = %s';
			$args                   = [ $name, $param_value ];
		} else {
			$match = '( p_filter.parameter = %s OR p_filter.value = %s )';
			$args  = [ $value, $value ];
		}
		$operator = $is_exclude ? 'NOT EXISTS' : 'EXISTS';
		$query->where_raw(
			"{$operator} ( SELECT 1 FROM {$wpdb->prefix}burst_parameters p_filter WHERE p_filter.statistic_id = statistics.ID AND {$match} )",
			$args
		);
	}

	/**
	 * Apply the goal_id filter as a session semi-join: keep every hit of a session
	 * that completed the goal (or, for an exclusion, of a session that did not).
	 *
	 * A goal describes a visit, not the single hit it fired on. Keyed on the hit,
	 * a goal filter only ever kept the page the goal completed on (a thank-you
	 * page goal showed nothing but the thank-you page) and combined with any
	 * other hit-level filter, such as a UTM parameter on the landing page, it
	 * matched nothing. The semi-join never repeats a row, so sums such as revenue
	 * and pageviews are counted once however often the session completed the
	 * goal, and it needs no goals join: the conversions metrics keep their own
	 * goals join, still restricted to the filtered goal (see get_available_joins()).
	 * Both the hit-grain FROM and the session-grain FROM expose
	 * statistics.session_id, so both grains filter the same sessions.
	 *
	 * Completions count when their hit falls in the date range, the same window
	 * the goals join uses.
	 *
	 * @param Query  $query      The query being assembled.
	 * @param string $value      Filter value: 'all' or a goal id.
	 * @param bool   $is_exclude Whether to keep the sessions without a completion.
	 */
	private function add_goal_session_condition( Query $query, string $value, bool $is_exclude ): void {
		$goal_condition = self::goal_condition_sql( $value, 'g_filter.goal_id' );
		if ( $goal_condition === '' ) {
			// The value names no goal (the sanitizer turns anything else into 0):
			// no session completed it, so an inclusion matches nothing and an
			// exclusion excludes nothing.
			if ( ! $is_exclude ) {
				$query->where_raw( '1 = 0' );
			}
			return;
		}
		$query->where_raw( $this->session_semi_join_sql( 'burst_goal_statistics', 'g_filter', $goal_condition, $is_exclude ) );
	}

	/**
	 * SQL condition keeping the hits of the sessions that have a row in a
	 * per-hit table (goal completions, orders) in the date range, or with
	 * $is_exclude the hits of the sessions that have none. The condition is
	 * `statistics.session_id [NOT] IN ( SELECT st_filter.session_id FROM <table>
	 * <alias> INNER JOIN burst_statistics st_filter ON st_filter.ID =
	 * <alias>.statistic_id WHERE st_filter.session_id IS NOT NULL AND
	 * st_filter.time BETWEEN … <condition> )`.
	 *
	 * Single source of truth for every session-scoped filter (the goal filter
	 * here, the Pro sales filter). A semi-join never repeats a row, so sums such
	 * as revenue and pageviews count once however many matching rows a session
	 * has. It reads only statistics.session_id, which the hit-grain FROM, the
	 * session-grain FROM and the campaign and parameter attribution shapes all
	 * expose. NULL session ids are left out of the set: a single NULL in it
	 * would make every NOT IN comparison unknown and an exclusion would keep
	 * nothing.
	 *
	 * @param string $table      Unprefixed table name with a statistic_id column, e.g. 'burst_orders'.
	 * @param string $alias      Alias for that table, referenced by $condition.
	 * @param string $condition  Extra SQL (" AND …") on the table, already prepared, or ''.
	 * @param bool   $is_exclude Whether to keep the sessions without a matching row.
	 * @return string SQL condition without a leading AND.
	 * @throws \InvalidArgumentException When the table or alias is not a plain identifier.
	 */
	public function session_semi_join_sql( string $table, string $alias, string $condition, bool $is_exclude ): string {
		global $wpdb;
		// Identifiers cannot be prepared: only plain burst table names and aliases pass.
		if ( ! preg_match( '/^burst_[a-z_]+$/', $table ) || ! preg_match( '/^[a-z_]+$/', $alias ) ) {
			throw new \InvalidArgumentException( 'Invalid table or alias for a session filter.' );
		}
		$date_condition = '';
		if ( $this->get_date_start() > 0 && $this->get_date_end() > 0 ) {
			$date_condition = (string) $wpdb->prepare( ' AND st_filter.time BETWEEN %d AND %d', $this->get_date_start(), $this->get_date_end() );
		}
		$operator = $is_exclude ? 'NOT IN' : 'IN';
		return "statistics.session_id {$operator} ( SELECT st_filter.session_id FROM {$wpdb->prefix}{$table} {$alias} INNER JOIN {$wpdb->prefix}burst_statistics st_filter ON st_filter.ID = {$alias}.statistic_id WHERE st_filter.session_id IS NOT NULL{$date_condition}{$condition} )";
	}

	/**
	 * Returns true when the goal_id filter should be omitted — specifically when a
	 * campaign or parameter metric is selected alongside conversion metrics, which uses a
	 * JOIN-based attribution subquery incompatible with a direct goal_id WHERE clause.
	 *
	 * Background: Campaign_Conversion_Shape and Parameter_Conversion_Shape pre-aggregate the
	 * inner statistics rows by attribution key (uid + campaign params or parameter/value).
	 * The goal_id constraint is already applied inside that subquery via the goals join.
	 * Re-applying it on the outer SELECT would filter out conversions whose attribution row
	 * doesn't itself contain a goals.goal_id column — incorrectly zeroing out valid metrics.
	 */
	private function should_suppress_goal_id_filter(): bool {
		$select          = $this->get_select();
		$campaign_params = [ 'source', 'utm_source', 'medium', 'campaign', 'term', 'content' ];
		$goal_or_conv    = in_array( 'conversion_rate', $select, true )
			|| in_array( 'conversions', $select, true )
			|| isset( $this->get_filters()['goal_id'] );
		$sales_or_rev    = in_array( 'sales', $select, true ) || in_array( 'revenue', $select, true );
		$is_conversion   = $goal_or_conv || $sales_or_rev;
		$has_campaign    = ! empty( array_intersect( $campaign_params, $select ) );
		$has_parameter   = in_array( 'parameter', $select, true );
		return $is_conversion && ( $has_campaign || $has_parameter );
	}

	/**
	 * Emit a WHERE condition for a single filter key onto the Query.
	 *
	 * @param Query  $query      The query being assembled.
	 * @param string $filter     Filter key (e.g. 'referrer', 'parameter').
	 * @param string $column     Qualified SQL column for this filter.
	 * @param string $value      Filter value from the request.
	 * @param bool   $is_exclude Whether to negate the condition.
	 */
	private function add_filter_condition( Query $query, string $filter, string $column, string $value, bool $is_exclude ): void {
		global $wpdb;
		$eq_operator  = $is_exclude ? '!=' : '=';
		$like_keyword = $is_exclude ? 'NOT LIKE' : 'LIKE';

		if ( $filter === 'goal_id' ) {
			$this->add_goal_session_condition( $query, $value, $is_exclude );
			return;
		}

		if ( $filter === 'parameter' && ! $this->has_parameter_rows() ) {
			$this->add_parameter_exists_condition( $query, $value, $is_exclude );
			return;
		}

		if ( $filter === 'status' ) {
			// Virtual filter: there is no status column, 404 hits are stored with page_type '404'.
			// '404' selects those rows, '200' selects everything else; exclusion inverts the match.
			$matches_404 = ( $value === '404' ) !== $is_exclude;
			$query->where( 'statistics.page_type', '404', $matches_404 ? '=' : '!=' );
			return;
		}

		if ( $filter === 'new_visitor' && $value !== '' ) {
			// By this point the value has been normalised to 'include' or 'exclude' by
			// Statistics_Sanitizer::sanitize_include_exclude(). $is_exclude tracks the
			// '!' prefix exclusion logic handled upstream, so XOR here gives the correct
			// IN / NOT IN operator for every combination.
			$is_new   = ( $value === 'include' );
			$operator = ( $is_new !== $is_exclude ) ? 'IN' : 'NOT IN';
			// Once the denormalized session columns are backfilled, the set of
			// first-time visitor ids is answerable from the sessions table
			// alone: an indexed scan over the session rows in range instead of
			// scanning every hit and probing sessions per hit. Range
			// membership then follows the session start — the convention every
			// session-grain surface uses. Until the backfill completes the
			// hit-driven subquery remains: its first_time_visit reads are
			// equally unbackfilled, so the two stay consistent per window.
			// $operator is derived from a boolean comparison and can only be 'IN' or 'NOT IN'.
			if ( Session_Grain_Shape::session_grain_ready() ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$sql = $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"statistics.uid_id {$operator} ( SELECT sess_new.uid_id FROM {$wpdb->prefix}burst_sessions sess_new WHERE sess_new.first_time_visit = 1 AND sess_new.has_pageview = 1 AND sess_new.uid_id > 0 AND sess_new.start_time BETWEEN %d AND %d )",
					$this->date_start,
					$this->date_end
				);
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$sql = $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"statistics.uid_id {$operator} ( SELECT st_new.uid_id FROM {$wpdb->prefix}burst_statistics st_new INNER JOIN {$wpdb->prefix}burst_sessions sess_new ON st_new.session_id = sess_new.ID WHERE sess_new.first_time_visit = 1 AND st_new.time BETWEEN %d AND %d )",
					$this->date_start,
					$this->date_end
				);
			}
			$query->where_raw( $sql );
			return;
		}

		if ( $filter === 'entry_exit_pages' && $value !== '' ) {
			if ( $value === 'entry' ) {
				// Bound the subquery to the active date range. Orphaned rows with a
				// NULL session_id would otherwise collapse into one NULL group and
				// surface a phantom entry page.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
				$query->where_raw(
					$wpdb->prepare(
						"statistics.ID IN ( SELECT MIN(ID) FROM {$wpdb->prefix}burst_statistics WHERE time BETWEEN %d AND %d AND session_id IS NOT NULL GROUP BY session_id )",
						$this->date_start,
						$this->date_end
					)
				);
			} else {
				// Bound the subquery to the active date range; an unscoped
				// SELECT MAX(ID) ... GROUP BY session_id scans the whole table.
				// Exclude NULL session_id rows to avoid a phantom exit page.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
				$query->where_raw(
					$wpdb->prepare(
						"statistics.ID IN ( SELECT MAX(ID) FROM {$wpdb->prefix}burst_statistics WHERE time BETWEEN %d AND %d AND session_id IS NOT NULL GROUP BY session_id )",
						$this->date_start,
						$this->date_end
					)
				);
			}
			return;
		} elseif ( $filter === 'source_category' && $value !== '' ) {
			// Materialized column: filter on the stored value directly — no
			// classifier CASE, no campaigns join. ''→'direct' matches the
			// session-grain sources convention for a mid-write race row.
			if ( self::source_category_is_materialized() ) {
				$this->with( 'sessions' );
				$cat_expr = self::source_category_materialized_sql();
				$operator = $is_exclude ? '!=' : '=';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
				$query->where_raw( "({$cat_expr}) {$operator} %s", [ $value ] );
				return;
			}

			// source_category is stored on sessions (with dynamic fallback for historic sessions).
			$case_expr = (string) apply_filters( 'burst_source_category_case_sql', '' );
			if ( $case_expr === '' ) {
				return;
			}
			$this->with( 'sessions', 'campaigns' );

			$cat_expr = self::source_category_sql();

			// Bind the value as %s like every other filter: esc_sql plus string
			// interpolation would leave a literal '%' in the value to desync the
			// placeholder count when the assembled query is prepared.
			$operator = $is_exclude ? '!=' : '=';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
			$query->where_raw( "({$cat_expr}) {$operator} %s", [ $value ] );
			return;
		} elseif ( $filter === 'page_url' && ! empty( $this->page_filter_page_ids( $value ) ) ) {
			// The page tables group on statistics.page_id and label each row
			// with its canonical url (see Page_Url_Metric). Filtering on that
			// url string would miss the hits stored under the post's other
			// urls (an old slug), so a page filter could show 0 for a row the
			// Pages table counts. Filter on the same page_ids instead.
			if ( $this->dictionary_page_reads ) {
				// The first id is the url's current identity, see page_grain_ids_for_url().
				$match = ( new Page_Url_Read_Selection() )->identity_in_sql( 'statistics', [ $this->page_filter_page_ids( $value )[0] ] );
				$query->where_raw( $is_exclude ? "NOT {$match}" : $match );
			} elseif ( $is_exclude ) {
				$query->where_not_in( 'statistics.page_id', $this->page_filter_page_ids( $value ), '%d' );
			} else {
				$query->where_in( 'statistics.page_id', $this->page_filter_page_ids( $value ), '%d' );
			}
		} elseif ( $value === 'include' ) {
			$query->where( $column, 1, '=', '%d' );
		} elseif ( $value === 'exclude' ) {
			$query->where( $column, 0, '=', '%d' );
		} elseif ( is_numeric( $value ) ) {
			$query->where( $column, (int) $value, $eq_operator, '%d' );
		} elseif ( str_ends_with( $value, '*' ) ) {
			$like = $wpdb->esc_like( substr( $value, 0, -1 ) ) . '%';
			$query->where( $column, $like, $like_keyword );
		} elseif ( str_contains( $value, ',' ) ) {
			$raw_values  = array_filter( array_map( 'trim', explode( ',', $value ) ), static fn( string $v ): bool => '' !== $v );
			$are_numeric = true;
			foreach ( $raw_values as $v ) {
				if ( ! is_numeric( $v ) ) {
					$are_numeric = false;
					break;
				}
			}
			$type   = $are_numeric ? '%d' : '%s';
			$values = $are_numeric
				? array_map( 'intval', $raw_values )
				: array_map( 'sanitize_text_field', $raw_values );

			if ( ! empty( $values ) ) {
				if ( $is_exclude ) {
					$query->where_not_in( $column, $values, $type );
				} else {
					$query->where_in( $column, $values, $type );
				}
			}
		} elseif ( $filter === 'parameter' ) {
			$include_value = str_contains( $value, '=' );
			$value         = sanitize_text_field( $value );
			if ( $include_value ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$query->where_raw( str_replace( '%', '%%', $wpdb->prepare( "CONCAT(params.parameter, '=', params.value) $eq_operator %s", $value ) ) );
			} elseif ( $is_exclude ) {
				$query->where_group(
					[
						'relation' => 'AND',
						[
							'column'   => 'params.parameter',
							'value'    => $value,
							'operator' => '!=',
							'type'     => '%s',
						],
						[
							'column'   => 'params.value',
							'value'    => $value,
							'operator' => '!=',
							'type'     => '%s',
						],
					]
				);
			} else {
				$query->where_group(
					[
						'relation' => 'OR',
						[
							'column'   => 'params.parameter',
							'value'    => $value,
							'operator' => '=',
							'type'     => '%s',
						],
						[
							'column'   => 'params.value',
							'value'    => $value,
							'operator' => '=',
							'type'     => '%s',
						],
					]
				);
			}
		} else {
			$value = sanitize_text_field( $value );
			if ( $filter === 'referrer' ) {
				$like = '%' . $wpdb->esc_like( $value ) . '%';
				if ( $is_exclude ) {
					$query->where_group(
						[
							'relation' => 'OR',
							[
								'column'   => $column,
								'value'    => $like,
								'operator' => $like_keyword,
								'type'     => '%s',
							],
							[
								'column'   => $column,
								'operator' => 'IS NULL',
							],
						]
					);
				} else {
					$query->where( $column, $like, $like_keyword );
				}
			} else {
				$query->where( $column, $value, $eq_operator );
			}
		}
	}

	/**
	 * Build a configured Query_Executor for running this query.
	 *
	 * @param int $timeout_ms Maximum execution time in milliseconds.
	 */
	private function build_executor( int $timeout_ms ): Query_Executor {
		$this->last_executor = Query_Executor::create();
		return $this->last_executor
			->fingerprint( $this->get_fingerprint_hash() )
			->cache_ttl( $this->get_query_cache_ttl() )
			->cache_group( 'burst_stats_query_results' )
			->single_flight( $this->is_query_single_flight_enabled() )
			->single_flight_wait_ms( $this->get_query_single_flight_wait_ms() )
			->single_flight_lock_ttl( $this->get_query_single_flight_lock_ttl( $timeout_ms ) )
			->timeout_ms( $timeout_ms )
			->timeout_cooldown_ttl( $this->get_query_timeout_cooldown_ttl( $timeout_ms ) )
			->date_range_days( $this->compute_date_range_days() );
	}

	/**
	 * Execute the query and return all matching rows.
	 *
	 * @param string $output_type wpdb output type constant (ARRAY_A, ARRAY_N, OBJECT).
	 * @return array<int, mixed>
	 */
	public function fetch( string $output_type = ARRAY_A ): array {
		$this->enforce_share_link_restrictions();
		do_action( 'burst_statistics_query', $this );
		$q          = $this->to_query();
		$timeout_ms = $this->get_query_timeout_ms();
		$sql        = $this->add_query_timeout_hint( $q->prepare_sql(), $timeout_ms );
		$result     = $this->build_executor( $timeout_ms )->run( $sql, 'get', $output_type );
		if ( ! is_array( $result ) ) {
			return [];
		}
		if ( $this->hydrate_page_urls ) {
			$result = $this->hydrate_page_url_rows( $result );
		}
		if ( $this->filter_page_urls_on_visibility ) {
			$result = Post_Visibility::create()->filter_rows( $result );
		}
		return $result;
	}

	/**
	 * Page-grain queries select the integer page_id under the page_url alias
	 * (see Page_Url_Metric); this marks the built query for hydration so
	 * fetch() swaps the ids for display urls afterwards. Set during build,
	 * reset per build.
	 */
	public function request_page_url_hydration(): void {
		$this->hydrate_page_urls = true;
	}

	/**
	 * Page identity to group on: the stored page_id, or under dictionary
	 * reads the post the hit's URL maps to now (joins the dictionary). Call
	 * it before the joins are emitted, as metric handlers and joins do.
	 *
	 * @return string Trusted SQL expression for the page's identity.
	 */
	public function page_identity_sql(): string {
		if ( ! $this->dictionary_page_reads ) {
			return 'statistics.page_id';
		}
		$this->join( 'page_url_dictionary', 'burst_page_urls', 'page_url_dictionary.ID = statistics.page_url_id', 'LEFT' );
		return ( new Page_Url_Read_Selection() )->identity_sql( 'statistics', 'page_url_dictionary' );
	}

	/**
	 * Key the page weight joins on the page identity the rows are grouped
	 * on. Runs on the joins of this build, so it also reaches the joins a
	 * caller added before the read was chosen (Page_Weight). The dictionary
	 * join moves first, since their ON clauses now reference it; to_query()
	 * restores the caller's joins afterwards.
	 */
	private function key_page_weight_joins_on_identity(): void {
		$aliases = array_intersect( [ 'page_weights', 'sample_counts' ], array_keys( $this->joins ) );
		if ( empty( $aliases ) ) {
			return;
		}
		$identity    = $this->page_identity_sql();
		$this->joins = [ 'page_url_dictionary' => $this->joins['page_url_dictionary'] ] + $this->joins;
		foreach ( $aliases as $alias ) {
			$this->joins[ $alias ]['on'] = str_replace( 'statistics.page_id', $identity, $this->joins[ $alias ]['on'] );
		}
	}

	/**
	 * Whether a where_group() condition tree filters on statistics.page_id.
	 *
	 * @param array<int|string, mixed> $conditions Group as passed to where_group().
	 * @return bool Whether any leaf names the column.
	 */
	private function group_has_page_id( array $conditions ): bool {
		foreach ( $conditions as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			if ( isset( $child['relation'] ) ? $this->group_has_page_id( $child ) : 'statistics.page_id' === ( $child['column'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tell FROM strategies whether their projection needs the dictionary reference.
	 *
	 * @return bool Whether this build selected dictionary reads.
	 */
	public function uses_dictionary_page_reads(): bool {
		return $this->dictionary_page_reads;
	}

	/**
	 * Leave the posts the current request may not see out of this query (see
	 * Post_Visibility). Called by Page_Url_Metric, which shows page urls, and
	 * for a page filter, so a filtered total says nothing about a page the
	 * lists leave out. Totals without a page filter stay as they are:
	 * session-grain queries cannot carry the condition, and hit-grain and
	 * session-grain blocks have to agree.
	 *
	 * A query on the url string can return 404 hits, which carry no post id,
	 * so it also matches on the url; the page-grain query never selects those
	 * and stays a scan on page_id.
	 *
	 * Runs during the build: to_query() restores additional_wheres afterwards,
	 * so the condition does not pile up over builds. Added directly instead
	 * of through where_raw(): it has to hold in strict mode too.
	 *
	 * @param bool $is_url_grain Whether the query reads the url string instead of only the page id.
	 */
	public function exclude_non_public_pages( bool $is_url_grain ): void {
		$visibility = Post_Visibility::create();
		if ( ! $visibility->is_restricted() ) {
			return;
		}

		$conditions = [];
		if ( ! $this->has_page_id_visibility_condition ) {
			// A page-grain row shows the post its identity resolves to, which
			// under dictionary reads can differ from the stored page_id.
			$page_column                            = $is_url_grain ? 'statistics.page_id' : $this->page_identity_sql();
			$conditions[]                           = $visibility->get_sql( $page_column );
			$this->has_page_id_visibility_condition = true;
		}
		if ( $is_url_grain && ! $this->has_page_url_visibility_condition ) {
			$conditions[]                            = $visibility->get_sql( '', 'statistics.page_url' );
			$this->has_page_url_visibility_condition = true;
		}

		foreach ( $conditions as $condition ) {
			if ( '' === $condition ) {
				continue;
			}
			$this->additional_wheres[] = [
				'expr'   => $condition,
				'params' => [],
			];
		}
	}

	/**
	 * Leave the posts the current request may not see out of a query that
	 * filters on a page. The filter reads the url string or resolves it to
	 * page ids, so both conditions apply; whatever Page_Url_Metric already
	 * added for this build is not added twice. The 404 table of a restricted
	 * request is empty while a page filter is active, as a consequence.
	 *
	 * @param Query $query The query being assembled.
	 */
	private function add_page_filter_visibility_condition( Query $query ): void {
		$visibility = Post_Visibility::create();
		if ( ! $visibility->is_restricted() ) {
			return;
		}

		$condition = $visibility->get_sql(
			$this->has_page_id_visibility_condition ? '' : 'statistics.page_id',
			$this->has_page_url_visibility_condition ? '' : 'statistics.page_url'
		);
		if ( '' !== $condition ) {
			$query->where_raw( $condition );
		}

		// A 404 hit has no post id, and a path that was only requested logged
		// out is not in the page dictionary, so nothing in SQL ties it to its
		// post. A page filter of a restricted request therefore counts no 404
		// hits at all; without that a wildcard filter walks such a path.
		if ( $this->status_filter_allows_404() ) {
			$query->where( 'statistics.page_type', '404', '!=' );
		}
	}

	/**
	 * Mark the built query as one whose rows can be 404 hits shown by url, so
	 * fetch() drops the rows that belong to a non-public post afterwards (see
	 * Post_Visibility::filter_rows()). Set during build, reset per build.
	 */
	public function request_page_url_visibility_filter(): void {
		$this->filter_page_urls_on_visibility = true;
	}

	/**
	 * Whether the query's status filter lets 404 hits into the result set.
	 *
	 * 404 hits are stored with page_id = 0 by design (the tracker never assigns
	 * them a dictionary id and the backfill skips them), so under page-grain
	 * grouping every distinct 404 url would collapse into a single row whose
	 * page_id 0 hydrates to an empty url, and a page_id filter would never
	 * match them. Without a status filter the builder appends
	 * page_type != '404' itself (see build_query_internal()), which keeps the
	 * page-grain path safe. With one, the rows are excluded only for '200'
	 * include or '404' exclude — 'all' skips the page_type condition entirely,
	 * and '404' include / '200' exclude select 404 rows. In those cases the
	 * caller must keep grouping and filtering on the url string.
	 */
	public function status_filter_allows_404(): bool {
		$filters = $this->get_filters();
		if ( ! isset( $filters['status'] ) ) {
			return false;
		}

		// The sanitizer casts numeric values to int; compare as string like
		// add_filter_condition() effectively does after PHP's type coercion.
		$status     = (string) $filters['status'];
		$is_exclude = ( $this->get_filter_exclusions()['status'] ?? 'include' ) === 'exclude';
		return 'all' === $status || ( ( '404' === $status ) !== $is_exclude );
	}

	/**
	 * The page_ids a page_url filter value selects, or [] to filter on the url
	 * string: wildcard and list values are url patterns, and 404 hits carry
	 * page_id 0 (see status_filter_allows_404()).
	 *
	 * @param string $value The page_url filter value.
	 * @return int[]
	 */
	private function page_filter_page_ids( string $value ): array {
		if ( str_ends_with( $value, '*' ) || str_contains( $value, ',' ) || $this->status_filter_allows_404() ) {
			return [];
		}
		return $this->page_grain_ids_for_url( $value );
	}

	/**
	 * Replace integer page ids under the page_url alias with display urls, in
	 * bulk over the grouped result rows: negative ids are burst_page_urls rows
	 * (the url IS the identity), positive ids resolve to the post's canonical
	 * row, falling back to the most recently seen url for that post id (a
	 * post the weekly sweep has not promoted yet, or a deleted post that
	 * never got a canonical assigned). A few chunked IN() lookups (see
	 * chunk_ids_for_in_list()) against the small dictionary — never per
	 * statistics row, and never a permalink lookup: the dictionary is the
	 * only source of display urls.
	 * A post id with hits always has a row, registered by the tracker
	 * (resolve_page_id()) or the seed/backfill; deriving a url from
	 * get_permalink() here is not possible, as the REST optimizer leaves
	 * plugin post types unregistered on this request (a WooCommerce product
	 * would get a wrong, post-style permalink).
	 *
	 * @param array<int, array<string, mixed>|object> $rows Fetched result rows.
	 * @return array<int, array<string, mixed>|object>
	 */
	private function hydrate_page_url_rows( array $rows ): array {
		global $wpdb;

		$negative_ids = [];
		$positive_ids = [];
		foreach ( $rows as $row ) {
			$page_id = (int) ( is_object( $row ) ? ( $row->page_url ?? 0 ) : ( $row['page_url'] ?? 0 ) );
			if ( $page_id < 0 ) {
				$negative_ids[ -$page_id ] = true;
			} elseif ( $page_id > 0 ) {
				$positive_ids[ $page_id ] = true;
			}
		}

		$url_map = [];
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name, integer id lists.
		foreach ( $this->chunk_ids_for_in_list( array_keys( $negative_ids ) ) as $chunk ) {
			$id_list = implode( ',', $chunk );
			foreach ( $wpdb->get_results( "SELECT ID, page_url FROM {$wpdb->prefix}burst_page_urls WHERE ID IN ({$id_list})", ARRAY_A ) as $dict_row ) {
				$url_map[ - (int) $dict_row['ID'] ] = (string) $dict_row['page_url'];
			}
		}
        // phpcs:enable
		$url_map += $this->get_page_paths_by_post_id( array_keys( $positive_ids ) );

		foreach ( $rows as $index => $row ) {
			if ( is_object( $row ) ) {
				$page_id       = (int) ( $row->page_url ?? 0 );
				$row->page_url = $url_map[ $page_id ] ?? '';
			} else {
				$page_id                    = (int) ( $row['page_url'] ?? 0 );
				$rows[ $index ]['page_url'] = $url_map[ $page_id ] ?? '';
			}
		}

		return $rows;
	}

	/**
	 * Execute the query and return the first matching row, or null if none.
	 *
	 * @template T of string
	 * @phpstan-param T $output_type
	 * @param string $output_type wpdb output type constant.
	 * @phpstan-return (T is 'OBJECT' ? object|null : array<string, mixed>|null)
	 */
	public function fetch_row( string $output_type = ARRAY_A ): null|array|object {
		$this->enforce_share_link_restrictions();
		do_action( 'burst_statistics_query', $this );
		$q          = $this->to_query();
		$timeout_ms = $this->get_query_timeout_ms();
		$sql        = $this->add_query_timeout_hint( $q->prepare_sql(), $timeout_ms );
		$result     = $this->build_executor( $timeout_ms )->run( $sql, 'get_row', $output_type ) ?: null;
		if ( null !== $result && $this->hydrate_page_urls ) {
			$result = $this->hydrate_page_url_rows( [ $result ] )[0];
		}
		if ( null !== $result && $this->filter_page_urls_on_visibility ) {
			$result = Post_Visibility::create()->filter_rows( [ $result ] )[0] ?? null;
		}
		return $result;
	}

	/**
	 * Execute the query and return the first column of the first row. Cache-bypassed.
	 */
	public function fetch_var(): string|int|float|null {
		$this->enforce_share_link_restrictions();
		do_action( 'burst_statistics_query', $this );
		$q          = $this->to_query();
		$timeout_ms = $this->get_query_timeout_ms();
		$sql        = $this->add_query_timeout_hint( $q->prepare_sql(), $timeout_ms );
		return $this->build_executor( $timeout_ms )
			->cache_ttl( 0 )
			->single_flight( false )
			->run( $sql, 'get_var' );
	}

	/**
	 * Build and return the prepared SQL string without executing it.
	 *
	 * @return string Prepared SQL.
	 */
	public function prepare_sql(): string {
		$this->enforce_share_link_restrictions();
		do_action( 'burst_statistics_query', $this );
		$q          = $this->to_query();
		$timeout_ms = $this->get_query_timeout_ms();
		return $this->add_query_timeout_hint( $q->prepare_sql(), $timeout_ms );
	}
}
