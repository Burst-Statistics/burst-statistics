<?php
namespace Burst\Admin\Reports;

use Burst\Admin\Reports\DomainTypes\Report_Content_Block;
use Burst\Admin\Reports\DomainTypes\Report_Date_Range;
use Burst\Admin\Reports\DomainTypes\Report_Day_Of_Week;
use Burst\Admin\Reports\DomainTypes\Report_Format;
use Burst\Admin\Reports\DomainTypes\Report_Frequency;
use Burst\Admin\Reports\DomainTypes\Report_Week_Of_Month;
use Burst\Admin\Share\Services\Share_Token_Store;
use Burst\Admin\Statistics\Statistics_Query;
use Burst\Traits\Helper;
use Burst\Traits\Sanitize;

defined( 'ABSPATH' ) || exit;

class Report {
	use Helper;
	use Sanitize;

	/**
	 * Max length of report name column.
	 */
	protected const NAME_MAX_LENGTH = 255;

	/**
	 * Valid report delivery channels.
	 *
	 * @var string[]
	 */
	public const VALID_CHANNELS = [ 'email', 'both' ];

	/**
	 * Report ID.
	 */
	public ?int $id = null;

	/**
	 * Report name.
	 */
	public string $name = '';

	/**
	 * Report format.
	 */
	public string $format = '';

	/**
	 * Report frequency.
	 */
	public string $frequency = '';

	/**
	 * Day of month for monthly reports.
	 */
	public ?int $week_of_month = null;

	/**
	 * Day of week for weekly reports.
	 */
	public ?string $day_of_week = null;

	/**
	 * Time to send the report.
	 */
	public string $send_time = '';

	/**
	 * Fixed date to calculate date range back from.
	 */
	public string $fixed_end_date = '';

	/**
	 * Timestamp of last edit.
	 */
	public int $last_edit = 0;

	/**
	 * Whether the report is enabled.
	 */
	public bool $enabled = true;

	/**
	 * Whether the report is scheduled for automatic sending.
	 */
	public bool $scheduled = false;

	/**
	 * Report content settings.
	 */
	public array $content = [];

	/**
	 * Report email recipients.
	 */
	public array $recipients = [];

	/**
	 * Next scheduled send timestamp.
	 */
	public ?int $next_send_timestamp = null;

	/**
	 * The report date range.
	 */
	public string $date_range = '';

	/**
	 * If the report data is requests for a shared link..
	 */
	public bool $is_shared_link = false;

	/**
	 * Report delivery channels ('email', 'both').
	 */
	public string $channels = 'email';

	/**
	 * Set report delivery channels.
	 *
	 * @param string $channels Delivery channels ('email', 'both').
	 * @return Report Return report to allow method chaining.
	 */
	public function set_channels( string $channels ): Report {
		$this->channels = in_array( $channels, self::VALID_CHANNELS, true ) ? $channels : self::get_default_channels();

		return $this;
	}

	/**
	 * Get the delivery channel a new report starts with.
	 *
	 * The channel chosen in Settings › Notifications › Slack wins. Without a
	 * choice it is email, which Pro's Slack channel filters to 'both' once a
	 * valid Slack webhook is configured.
	 *
	 * @return string 'email' or 'both'.
	 */
	public static function get_default_channels(): string {
		$stored = (string) burst_get_option( 'default_report_channels', '' );
		if ( in_array( $stored, self::VALID_CHANNELS, true ) ) {
			return $stored;
		}

		/**
		 * Filter the delivery channel a new report starts with.
		 *
		 * @param string $channels 'email' or 'both'.
		 */
		$channels = (string) apply_filters( 'burst_default_report_channels', 'email' );

		return in_array( $channels, self::VALID_CHANNELS, true ) ? $channels : 'email';
	}

	/**
	 * The stored AI-generated summary text (persisted on the report row).
	 */
	public string $ai_summary = '';

	/**
	 * The queue_id of the send that generated the stored ai_summary.
	 * Used to determine when a new summary needs to be generated.
	 */
	public string $ai_summary_period = '';

	/**
	 * Set report ID.
	 *
	 * @param int $id ID.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_id( int $id ): Report {
		$this->id = $id;

		return $this;
	}

	/**
	 * Set report name.
	 *
	 * @param string $name Name.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_name( string $name ): Report {
		$this->name = $name;

		return $this;
	}

	/**
	 * Set report format.
	 *
	 * @param string $format Format.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_format( string $format ): Report {
		$this->format = $format;

		return $this;
	}

	/**
	 * Set report frequency.
	 *
	 * @param string $frequency Frequency.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_frequency( string $frequency ): Report {
		$this->frequency = $frequency;

		return $this;
	}

	/**
	 * Set fixed end date.
	 *
	 * @param string $fixed_end_date The date to calculate date range back from.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_fixed_end_date( string $fixed_end_date ): Report {
		$this->fixed_end_date = $fixed_end_date;

		return $this;
	}

	/**
	 * Set fixed end date to yesterday.
	 */
	public function set_fixed_end_date_to_yesterday(): Report {
		$yesterday            = gmdate( 'Y-m-d', strtotime( 'yesterday' ) );
		$this->fixed_end_date = $yesterday;
		$this->save();
		return $this;
	}

	/**
	 * Set day of month.
	 *
	 * @param int|null $week_of_month Day of month.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_week_of_month( ?int $week_of_month ): Report {
		$this->week_of_month = $week_of_month;

		return $this;
	}

	/**
	 * Set day of week.
	 *
	 * @param string|null $day_of_week Day of week.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_day_of_week( ?string $day_of_week ): Report {
		$this->day_of_week = $day_of_week;

		return $this;
	}

	/**
	 * Set send time.
	 *
	 * @param string $send_time Send time.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_send_time( string $send_time ): Report {
		$this->send_time = $send_time;

		return $this;
	}

	/**
	 * Set last edit timestamp.
	 *
	 * @param int $last_edit Last edit timestamp.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_last_edit( int $last_edit ): Report {
		$this->last_edit = $last_edit;

		return $this;
	}

	/**
	 * Set enabled status.
	 *
	 * @param bool $enabled Enabled status.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_enabled( bool $enabled ): Report {
		$this->enabled = $enabled;

		return $this;
	}

	/**
	 * Set scheduled status.
	 *
	 * @param bool $scheduled Scheduled status.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_scheduled( bool $scheduled ): Report {
		$this->scheduled = $scheduled;

		return $this;
	}

	/**
	 * Set content.
	 *
	 * @param array $content Content.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_content( array $content ): Report {
		$this->content = $content;

		return $this;
	}

	/**
	 * Set date range.
	 *
	 * @param string $date_range Date range.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_date_range( string $date_range ): Report {
		$this->date_range = $date_range;
		return $this;
	}

	/**
	 * Set recipients.
	 *
	 * @param array $recipients Recipients.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_recipients( array $recipients ): Report {
		$this->recipients = $recipients;

		return $this;
	}

	/**
	 * Set next send timestamp.
	 *
	 * @param int|null $next_send_timestamp Next send timestamp.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_next_send_timestamp( ?int $next_send_timestamp ): Report {
		$this->next_send_timestamp = $next_send_timestamp;

		return $this;
	}

	/**
	 * Set AI summary text.
	 *
	 * @param string $ai_summary Stored AI-generated summary.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_ai_summary( string $ai_summary ): Report {
		$this->ai_summary = $ai_summary;

		return $this;
	}

	/**
	 * Set AI summary period (queue_id of the send it was generated for).
	 *
	 * @param string $ai_summary_period The queue_id string.
	 * @return Report Return report to allow method chaining.
	 */
	public function set_ai_summary_period( string $ai_summary_period ): Report {
		$this->ai_summary_period = $ai_summary_period;

		return $this;
	}

	/**
	 * Constructor
	 */
	public function __construct( ?int $id = null, bool $is_shared_link = false ) {
		$this->is_shared_link = $is_shared_link;
		if ( ! empty( $id ) ) {
			$this->load( $id );
		}
	}

	/**
	 * Load report by ID
	 */
	public function load( int $id ): bool {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}burst_reports WHERE ID = %d", $id ),
			ARRAY_A
		);

		if ( ! $row ) {
			return false;
		}

		$this->set_id( absint( $row['ID'] ) )
			->set_name( (string) $row['name'] )
			->set_format( (string) $row['format'] )
			->set_date_range( Report_Date_range::from_string( $row['date_range'] ) )
			->set_content( json_decode( $row['content'], true ) ?: [] )
			->set_recipients( json_decode( $row['recipients'], true ) ?: [] )
			->set_frequency( (string) $row['frequency'] )
			->set_fixed_end_date( (string) $row['fixed_end_date'] )
			->set_week_of_month( Report_Week_Of_Month::from_int( $row['week_of_month'] ) )
			->set_day_of_week( Report_Day_Of_Week::from_string( $row['day_of_week'] ) )
			->set_send_time( (string) $row['send_time'] )
			->set_last_edit( absint( $row['last_edit'] ) )
			->set_enabled( (bool) $row['enabled'] )
			->set_scheduled( (bool) $row['scheduled'] )
			->set_channels( (string) ( $row['channels'] ?? 'email' ) )
			->set_next_send_timestamp( $this->get_next_send_timestamp() )
			->set_ai_summary( (string) ( $row['ai_summary'] ?? '' ) )
			->set_ai_summary_period( (string) ( $row['ai_summary_period'] ?? '' ) );

		return true;
	}

	/**
	 * Generate a unique report name.
	 *
	 * @param string $base_name Base name to start from.
	 * @return string Unique name.
	 */
	protected function get_unique_name( string $base_name ): string {
		global $wpdb;

		$name = $base_name;
		$i    = 1;

		while (
			$wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}burst_reports WHERE name = %s",
					$name
				)
			)
		) {
			$suffix = ' ' . $i;
			$max    = self::NAME_MAX_LENGTH - mb_strlen( $suffix );
			$name   = mb_substr( $base_name, 0, $max ) . $suffix;
			++$i;
		}

		return $name;
	}

	/**
	 * Create report
	 */
	public function create(): bool {
		global $wpdb;

		$this->sanitize();
		$this->name = $this->get_unique_name( $this->name );

		$inserted = $wpdb->insert(
			$wpdb->prefix . 'burst_reports',
			$this->to_db_array(),
			$this->get_formats()
		);

		if ( false === $inserted ) {
			return false;
		}

		$this->load( $wpdb->insert_id );
		return true;
	}


	/**
	 * Update report
	 */
	public function save(): bool {
		global $wpdb;

		if ( empty( $this->id ) ) {
			return $this->create();
		}
		$this->sanitize();

		return false !== $wpdb->update(
			$wpdb->prefix . 'burst_reports',
			$this->to_db_array(),
			[ 'ID' => $this->id ],
			$this->get_formats(),
			[ '%d' ]
		);
	}

	/**
	 * Delete the report and the share token of its story link. The token goes
	 * first: report tokens are not listed in the share links UI, so a token
	 * left behind could not be revoked, and the report is only deleted once its
	 * link has stopped working.
	 *
	 * Side effects: writes the burst_share_tokens option and deletes the row.
	 *
	 * @return bool Whether the report was deleted; false when the token could not be removed.
	 */
	public function delete(): bool {
		global $wpdb;

		if ( empty( $this->id ) ) {
			return false;
		}

		if ( ! Share_Token_Store::remove_report_tokens( $this->id ) ) {
			return false;
		}

		$table = $wpdb->prefix . 'burst_reports';

		return false !== $wpdb->delete(
			$table,
			[ 'ID' => $this->id ],
			[ '%d' ]
		);
	}

	/**
	 * Sanitize properties
	 */
	protected function sanitize(): void {
		$this->name           = $this->sanitize_name( $this->name );
		$this->format         = $this->sanitize_format( $this->format );
		$this->frequency      = $this->sanitize_frequency( $this->frequency );
		$this->day_of_week    = $this->sanitize_day_of_week( $this->day_of_week );
		$this->week_of_month  = $this->sanitize_week_of_month( $this->week_of_month );
		$this->send_time      = $this->sanitize_send_time( $this->send_time );
		$this->fixed_end_date = $this->sanitize_date_string( $this->fixed_end_date );
		$this->enabled        = rest_sanitize_boolean( $this->enabled );
		$this->scheduled      = rest_sanitize_boolean( $this->scheduled );
		$this->last_edit      = time();

		$this->content    = $this->sanitize_content( $this->content );
		$this->recipients = $this->sanitize_email_list( $this->recipients );
		$this->date_range = Report_Date_range::from_string( $this->date_range );
	}

	/**
	 * Sanitize date string in yyyy-MM-dd format.
	 */
	protected function sanitize_date_string( string $date_string ): string {
		// Check if the string matches yyyy-MM-dd format (e.g., 2025-01-13).
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_string ) ) {
			// Additionally validate it's a real date.
			$date_parts = explode( '-', $date_string );
			if ( checkdate( (int) $date_parts[1], (int) $date_parts[2], (int) $date_parts[0] ) ) {
				return $date_string;
			}
		}

		// Return empty string if invalid.
		return '';
	}

	/**
	 * Sanitize report name.
	 *
	 * @param string $name Report name.
	 * @return string Sanitized name.
	 */
	private function sanitize_name( string $name ): string {
		$name = sanitize_text_field( $name );

		if ( '' === $name ) {
			$name = __( 'Untitled report', 'burst-statistics' );
		}

		return mb_substr( $name, 0, self::NAME_MAX_LENGTH );
	}

	/**
	 * Sanitize report frequency.
	 *
	 * @param string $frequency Report frequency.
	 * @return string Sanitized frequency.
	 */
	private function sanitize_frequency( string $frequency ): string {
		return Report_Frequency::from_string( $frequency );
	}

	/**
	 * Sanitize report format.
	 *
	 * @param string $format Report format.
	 * @return string Sanitized format.
	 */
	private function sanitize_format( string $format ): string {
		return Report_Format::from_string( $format );
	}

	/**
	 * Sanitize day of week.
	 *
	 * @param string|null $day Day of week.
	 * @return string|null Sanitized day of week.
	 */
	private function sanitize_day_of_week( ?string $day ): ?string {
		return Report_Day_Of_Week::from_string( $day );
	}

	/**
	 * Sanitize day of month.
	 *
	 * @param int|null $day Day of month.
	 * @return int|null Sanitized day of month.
	 */
	private function sanitize_week_of_month( ?int $day ): ?int {
		return Report_Week_Of_Month::from_int( $day );
	}

	/**
	 * Sanitize send time.
	 *
	 * @param string $time Send time.
	 * @return string Sanitized send time.
	 */
	private function sanitize_send_time( string $time ): string {
		$time = sanitize_text_field( $time );

		if ( preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return $time;
		}

		return '09:00';
	}



	/**
	 * Convert to array for DB storage
	 */
	protected function to_db_array(): array {
		return [
			'name'           => $this->name,
			'format'         => $this->format,
			'frequency'      => $this->frequency,
			// Store NULL rather than '' for the DATE column when no anchor date is set.
			'fixed_end_date' => '' !== $this->fixed_end_date ? $this->fixed_end_date : null,
			'week_of_month'  => $this->week_of_month,
			'day_of_week'    => $this->day_of_week,
			'send_time'      => $this->send_time,
			'last_edit'      => $this->last_edit,
			'enabled'        => $this->enabled ? 1 : 0,
			'scheduled'      => $this->scheduled ? 1 : 0,
			'content'        => wp_json_encode( $this->content ),
			'recipients'     => wp_json_encode( $this->recipients ),
			'channels'       => $this->channels,
			'date_range'     => $this->date_range,
		];
	}


	/**
	 * Sanitize content array (recursive)
	 */
	public function sanitize_content( array $content ): array {
		$sanitized = [];

		foreach ( $content as $block ) {
			// Validate block structure.
			if ( ! is_array( $block ) || ! isset( $block['id'] ) ) {
				continue;
			}

			// Validate block ID.
			$valid_block_ids = Report_Content_Block::all_block_ids();
			if ( ! in_array( $block['id'], $valid_block_ids, true ) ) {
				continue;
			}

			if ( in_array( $block['id'], [ 'text_block', 'hero', 'footer', 'ai_summary' ], true ) ) {
				$block['content'] = isset( $block['content'] ) ? wp_kses_post( $block['content'] ) : '';
			} else {
				$block['content'] = isset( $block['content'] ) ? sanitize_textarea_field( $block['content'] ) : '';
			}

			$filters = isset( $block['filters'] ) ? $block['filters'] : [];
			// let Statistics_Query handle filter sanitizing.
			$qd = Statistics_Query::create( 'report_sanitize_content_filters' )
				->filters( $filters );

			// Sanitize block properties.
			$sanitized[] = [
				// already sanitized above.
				'id'                 => $block['id'],
				'filters'            => $qd->get_filters(),
				// $block['content'] is sanitized above.
				'content'            => $block['content'],
				'date_range'         => isset( $block['date_range'] ) ? Report_Date_Range::from_string( $block['date_range'] ) : '',
				'comment_title'      => isset( $block['comment_title'] ) ? sanitize_text_field( $block['comment_title'] ) : '',
				'comment_text'       => isset( $block['comment_text'] ) ? sanitize_textarea_field( $block['comment_text'] ) : '',
				'date_range_enabled' => isset( $block['date_range_enabled'] ) && (bool) $block['date_range_enabled'],
				'fixed_end_date'     => isset( $block['fixed_end_date'] ) ? $this->sanitize_date_string( $block['fixed_end_date'] ) : '',
			];
		}

		return $sanitized;
	}

	/**
	 * WPDB formats.
	 */
	protected function get_formats(): array {
		return [
			// name.
			'%s',
			// format.
			'%s',
			// frequency.
			'%s',
			// fixed_end_date.
			'%s',
			// week_of_month.
			'%d',
			// day_of_week.
			'%s',
			// send_time.
			'%s',
			// last_edit.
			'%d',
			// enabled.
			'%d',
			// scheduled.
			'%d',
			// content.
			'%s',
			// recipients.
			'%s',
			// date_range.
			'%s',
		];
	}

	/**
	 * Convert to array (API safe).
	 */
	public function to_array(): array {
		// if a report is not enabled, a visitor for a shared link should not be able to see it.
		if ( $this->is_shared_link && ! $this->enabled ) {
			return [];
		}

		$array = [
			'id'              => $this->id,
			'name'            => $this->name,
			'format'          => $this->format,
			'enabled'         => $this->enabled,
			'channels'        => $this->channels,
			'content'         => $this->content,
			'reportDateRange' => $this->date_range,
			'fixedEndDate'    => $this->fixed_end_date,
			'frequency'       => Report_Frequency::DEFAULT,
			'weekOfMonth'     => Report_Week_Of_Month::DEFAULT,
			'dayOfWeek'       => Report_Day_Of_Week::DEFAULT,
			'sendTime'        => '',
			'lastEdit'        => '',
			'scheduled'       => false,
			'recipients'      => [],
			'lastSendStatus'  => '',
			'lastSendMessage' => '',
		];

		if ( ! $this->is_shared_link ) {
			$last_send_status = ! empty( $this->id )
				? Report_Logs::instance()->get_report_status( $this->id )
				: [
					'status'  => '',
					'message' => '',
				];
			$array            = array_merge(
				$array,
				[
					'frequency'       => $this->frequency,
					'weekOfMonth'     => $this->week_of_month,
					'dayOfWeek'       => $this->day_of_week,
					'sendTime'        => $this->send_time,
					'lastEdit'        => $this->last_edit,
					'scheduled'       => $this->scheduled,
					'recipients'      => $this->recipients,
					'lastSendStatus'  => $last_send_status['status'],
					'lastSendMessage' => $last_send_status['message'],
					'ai_summary'      => $this->ai_summary,
				]
			);
		}
		return $array;
	}

	/**
	 * Get the most recent scheduled send moment at or before now.
	 *
	 * @return int|null The scheduled send timestamp or null when the report has no usable schedule.
	 */
	private function get_next_send_timestamp(): ?int {
		// The year in review goes out when the story is ready, not on a schedule,
		// so it never has a due moment it could miss.
		if ( Report_Format::YEAR_IN_REVIEW === $this->format ) {
			return null;
		}
		return $this->get_last_due_occurrence( time() );
	}

	/**
	 * Get the most recent scheduled send moment at or before $now.
	 *
	 * Unlike a "does today match the schedule" check, this looks back in time so
	 * a cron tick that runs after the target time — even on a later day — can
	 * still pick up a missed report. De-duplication (sending an occurrence only
	 * once) is handled separately via the report logs / queue_id, so it is safe
	 * for this to keep returning the same past occurrence until it is sent.
	 *
	 * @param int $now The reference timestamp (UTC).
	 * @return int|null The UTC timestamp of the occurrence, or null when there is no usable schedule.
	 */
	private function get_last_due_occurrence( int $now ): ?int {
		// Walk back one day at a time until we hit a calendar day that matches
		// the schedule and whose send_time has already passed. The look-back is
		// capped so a misconfigured (never-matching) schedule cannot loop
		// indefinitely; a monthly occurrence is always found within ~31 days.
		$max_lookback_days = 366;

		for ( $i = 0; $i <= $max_lookback_days; $i++ ) {
			$day_ts = $now - $i * DAY_IN_SECONDS;

			if ( ! $this->matches_schedule( $day_ts ) ) {
				continue;
			}

			$occurrence = $this->occurrence_timestamp_for_day( $day_ts );
			if ( $occurrence !== null && $occurrence <= $now ) {
				return $occurrence;
			}

			// The day matches but its send_time has not passed yet; keep
			// looking back for the previous matching day.
		}

		return null;
	}

	/**
	 * Build the UTC timestamp for send_time on the calendar day of $day_ts.
	 *
	 * @param int $day_ts A timestamp on the target calendar day (interpreted in the site timezone).
	 * @return int|null The UTC timestamp, or null on failure.
	 */
	private function occurrence_timestamp_for_day( int $day_ts ): ?int {
		$date = wp_date( 'Y-m-d', $day_ts );

		try {
			$dt = new \DateTime(
				"{$date} {$this->send_time}",
				wp_timezone()
			);
		} catch ( \Exception $e ) {
			self::error_log( 'Error getting scheduled timestamp:  ' . $e->getMessage() );
			return null;
		}

		$dt->setTimezone( new \DateTimeZone( 'UTC' ) );
		$ts = $dt->getTimestamp();

		return ! empty( $ts ) ? $ts : null;
	}

	/**
	 * Check if the report matches the schedule for the given timestamp.
	 *
	 * @param int $timestamp The timestamp to check against.
	 * @return bool True if it matches the schedule, false otherwise.
	 */
	private function matches_schedule( int $timestamp ): bool {
		return match ( $this->frequency ) {
			Report_Frequency::DAILY   => true,
			// Check if the current day in site timezone matches the report's day_of_week.
			Report_Frequency::WEEKLY  => (int) wp_date( 'N', $timestamp ) === $this->day_of_week_iso(),
			Report_Frequency::MONTHLY => $this->matches_monthly_schedule( $timestamp ),
			default   => false,
		};
	}

	/**
	 * Map the stored day_of_week to its ISO-8601 number (1 = Monday ... 7 = Sunday).
	 *
	 * Compared against wp_date( 'N' ) / gmdate( 'N' ), which are locale-independent,
	 * unlike the 'l' weekday name that wp_date() localizes (e.g. "mardi" on fr_FR).
	 *
	 * @return int|null The ISO weekday number, or null when no day is set.
	 */
	private function day_of_week_iso(): ?int {
		if ( null === $this->day_of_week ) {
			return null;
		}

		$map = [
			Report_Day_Of_Week::MONDAY    => 1,
			Report_Day_Of_Week::TUESDAY   => 2,
			Report_Day_Of_Week::WEDNESDAY => 3,
			Report_Day_Of_Week::THURSDAY  => 4,
			Report_Day_Of_Week::FRIDAY    => 5,
			Report_Day_Of_Week::SATURDAY  => 6,
			Report_Day_Of_Week::SUNDAY    => 7,
		];

		return $map[ $this->day_of_week ] ?? null;
	}

	/**
	 * Check if the report matches the monthly schedule for the given timestamp.
	 *
	 * @param int $timestamp The timestamp to check against.
	 * @return bool True if it matches the monthly schedule, false otherwise.
	 */
	private function matches_monthly_schedule( int $timestamp ): bool {
		// Check if the current day in site timezone matches the report's day_of_week.
		$expected_iso = $this->day_of_week_iso();
		if ( $expected_iso === null || (int) wp_date( 'N', $timestamp ) !== $expected_iso ) {
			return false;
		}

		$year  = (int) wp_date( 'Y', $timestamp );
		$month = (int) wp_date( 'm', $timestamp );

		$weekday_timestamps = [];

		// Days in the current month in site timezone.
		$days_in_month = (int) wp_date( 't', $timestamp );

		for ( $day = 1; $day <= $days_in_month; $day++ ) {
			// gmmktime + gmdate stay consistent in UTC: used here only to determine the calendar weekday
			// of the (year, month, day) triple, which is timezone-independent.
			$ts = gmmktime( 0, 0, 0, $month, $day, $year );
			if ( (int) gmdate( 'N', $ts ) === $expected_iso ) {
				// List of timestamps for the weekdays in the month.
				$weekday_timestamps[] = $ts;
			}
		}

		if ( empty( $weekday_timestamps ) ) {
			return false;
		}

		$ordinal = (int) $this->week_of_month;
		$today   = gmmktime( 0, 0, 0, $month, (int) wp_date( 'j', $timestamp ), $year );

		// -1 indicates the last occurrence of the weekday in the month.
		if ( $ordinal === Report_Week_Of_Month::LAST ) {
			return end( $weekday_timestamps ) === $today;
		}

		// Check if the current date matches the nth occurrence of the weekday in the month.
		$index = $ordinal - 1;
		return isset( $weekday_timestamps[ $index ] ) && $weekday_timestamps[ $index ] === $today;
	}
}
