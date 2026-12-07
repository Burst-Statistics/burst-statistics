<?php
namespace Burst\Traits;

use Burst\Admin\Notifications\Alert_Preferences;

/**
 * Trait containing sanitization methods for consistent data cleaning throughout the application.
 */
trait Sanitize {
	use Helper;

	/**
	 * Sanitize hash fragment from URL.
	 * Allows alphanumeric, /, ?, =, &, _, -, ., % characters (% for URL encoding).
	 *
	 * @param string $hash The hash fragment to sanitize (including the # character).
	 * @return string Sanitized hash fragment.
	 */
	private static function sanitize_hash_fragment( string $hash ): string {
		if ( empty( $hash ) ) {
			return '';
		}

		// Sanitize hash: allow alphanumeric, /, ?, =, &, _, -, ., % characters.
		// Hash fragments are client-side only, but we sanitize to prevent XSS if displayed.
		return preg_replace( '/[^#a-zA-Z0-9\/?=&_\-.%]/', '', $hash );
	}

	/**
	 * Sanitize a relative URL, ensuring it starts with a slash and doesn't contain the domain.
	 *
	 * @param string $url URL to sanitize.
	 * @return string Sanitized URL.
	 */
	public function sanitize_relative_url( string $url ): string {
		$url = sanitize_text_field( $url );
		if ( empty( $url ) ) {
			return '/';
		}

		// Remove protocol and domain if present (make URL relative).
		$url_without_protocol = preg_replace( '(^https?://)', '', $url );
		if ( $url_without_protocol !== $url ) {
			// URL had a protocol, so also remove the domain.
			$parts = explode( '/', $url_without_protocol, 2 );
			if ( count( $parts ) === 2 ) {
				$url = '/' . $parts[1];
			} else {
				$url = '/';
			}
		}

		// Ensure URL starts with a slash.
		if ( strpos( $url, '/' ) !== 0 ) {
			$url = '/' . $url;
		}

		return trailingslashit( filter_var( $url, FILTER_SANITIZE_URL ) );
	}

	/**
	 * Sanitize an IP field, with each IP on a new line.
	 *
	 * @param string $value The IP field value to sanitize.
	 * @return string Sanitized IP field.
	 */
	public function sanitize_ip_field( string $value ): string {
		$ips = explode( PHP_EOL, $value );
		// Remove whitespace.
		$ips = array_map( 'trim', $ips );
		$ips = array_filter(
			$ips,
			function ( $line ) {
				return $line !== '';
			}
		);
		// Remove duplicates.
		$ips = array_unique( $ips );
		// Sanitize each ip.
		$ips = array_map( 'sanitize_text_field', $ips );
		return implode( PHP_EOL, $ips );
	}

	/**
	 * Sanitize a field value based on its type.
	 *
	 * A value of the wrong type, or outside the set of values the field allows,
	 * is refused rather than coerced: casting an array to '' or 1 would store a
	 * value nobody chose while the save reports success. A field with a fixed set
	 * of values (radio, select, checkbox_group, on/off toggles) only accepts a
	 * value from that set, read from the field's own 'options'.
	 *
	 * @param mixed                $value The value to sanitize.
	 * @param string               $type  The field type.
	 * @param array<string, mixed> $field The field config, for its options, default and unsanitized type.
	 * @return mixed The sanitized value, or null when the value is refused and must not be stored.
	 */
	// phpcs:disable
	public function sanitize_field( $value, string $type, array $field = [] ) {
		// phpcs:enable

		$type = $this->sanitize_field_type( $type );

		// Unknown field types fall back to 'checkbox', and some of them store an
		// id (image_picker), so the unsanitized type decides whether a value is
		// limited to 0 and 1.
		if ( in_array( $type, $this->toggle_field_types(), true ) ) {
			if ( ! in_array( $field['type'] ?? $type, $this->toggle_field_types(), true ) ) {
				return $this->sanitize_int( $value );
			}

			/**
			 * Filter the value of an on/off setting before it is saved.
			 *
			 * @param int|null             $value Sanitized value (0 or 1), null when refused.
			 * @param array<string, mixed> $field Field config.
			 */
			return apply_filters( 'burst_toggle_value', $this->sanitize_toggle( $value ), $field );
		}

		switch ( $type ) {
			case 'number':
			case 'hidden':
				return $this->sanitize_int( $value );
			case 'radio':
			case 'select':
				return $this->sanitize_choice( $value, $field );
			case 'checkbox_group':
			case 'user_role_blocklist':
				return $this->sanitize_choices( $value, $field );
			case 'email':
				return $this->is_scalar_or_null( $value ) ? sanitize_email( (string) $value ) : null;
			case 'color_picker':
				// sanitize_hex_color() returns null for an invalid color, which refuses it as well.
				return $this->is_scalar_or_null( $value ) ? sanitize_hex_color( (string) $value ) : null;
			case 'ip_blocklist':
				return $this->is_scalar_or_null( $value ) ? $this->sanitize_ip_field( (string) $value ) : null;
			case 'email_reports':
				if ( empty( $value ) ) {
					return [];
				}
				return is_array( $value ) ? $this->sanitize_email_reports( $value ) : null;
			case 'email_list':
				return $this->sanitize_email_list( $value );
			case 'alert_channels':
				return $this->sanitize_alert_channels( $value );
			case 'license':
				if ( ! $this->is_scalar_or_null( $value ) ) {
					return null;
				}
				return $this->is_pro() && class_exists( '\\Burst\\Pro\\Admin\\Licensing\\Licensing' ) ? ( new \Burst\Pro\Admin\Licensing\Licensing() )->sanitize_license( (string) $value ) : '';
			case 'wysiwyg':
			case 'textarea':
				return $this->is_scalar_or_null( $value ) ? wp_kses_post( (string) $value ) : null;
			case 'css':
				return $this->is_scalar_or_null( $value ) ? $this->sanitize_css( (string) $value ) : null;
			default:
				return $this->is_scalar_or_null( $value ) ? sanitize_text_field( (string) $value ) : null;
		}
	}

	/**
	 * Whether a value is a scalar or null, so it can be read as a single string or number.
	 *
	 * @param mixed $value The value to check.
	 * @return bool True for a scalar or null, false for arrays and objects.
	 */
	// phpcs:disable
	private function is_scalar_or_null( $value ): bool {
		// phpcs:enable
		return null === $value || is_scalar( $value );
	}

	/**
	 * The field types that are on/off toggles and only store 0 or 1.
	 *
	 * @return string[] Field types.
	 */
	private function toggle_field_types(): array {
		return [ 'checkbox', 'anonymous_usage_data', 'integration_row', 'uptime_monitoring' ];
	}

	/**
	 * Sanitize an on/off value to 0 or 1.
	 *
	 * Accepts booleans, 0 and 1 as integers or strings, and an empty value as off.
	 *
	 * @param mixed $value The value to sanitize.
	 * @return int|null 0 or 1, or null when the value is not an on/off value.
	 */
	// phpcs:disable
	private function sanitize_toggle( $value ): ?int {
		// phpcs:enable
		if ( null === $value || '' === $value ) {
			return 0;
		}
		if ( is_bool( $value ) ) {
			return (int) $value;
		}
		if ( in_array( $value, [ 0, 1, '0', '1' ], true ) ) {
			return (int) $value;
		}
		return null;
	}

	/**
	 * Sanitize a whole number, such as a count or a timestamp.
	 *
	 * @param mixed $value The value to sanitize.
	 * @return int|null The number, 0 for an empty value, or null when the value is not numeric.
	 */
	// phpcs:disable
	private function sanitize_int( $value ): ?int {
		// phpcs:enable
		if ( null === $value || '' === $value ) {
			return 0;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) ) ) {
			return (int) $value;
		}
		return null;
	}

	/**
	 * The values a field allows: the keys of its options.
	 *
	 * @param array<string, mixed> $field The field config.
	 * @return string[]|null The allowed values, or null when the field has no list of options.
	 */
	private function get_allowed_field_values( array $field ): ?array {
		if ( ! isset( $field['options'] ) || ! is_array( $field['options'] ) ) {
			return null;
		}
		return array_map( 'strval', array_keys( $field['options'] ) );
	}

	/**
	 * Sanitize the value of a single-choice field (radio, select) against its options.
	 *
	 * The field's default is allowed too, because some defaults ('' or false)
	 * mean "nothing chosen yet" and are not an option of their own.
	 *
	 * @param mixed                $value The value to sanitize.
	 * @param array<string, mixed> $field The field config.
	 * @return mixed The chosen option or the default, or null when the value is not allowed.
	 */
	// phpcs:disable
	private function sanitize_choice( $value, array $field ) {
		// phpcs:enable
		if ( ! $this->is_scalar_or_null( $value ) ) {
			return null;
		}

		$value   = sanitize_text_field( (string) $value );
		$allowed = $this->get_allowed_field_values( $field );
		if ( null === $allowed || in_array( $value, $allowed, true ) ) {
			return $value;
		}

		$default = $field['default'] ?? null;
		if ( $this->is_scalar_or_null( $default ) && (string) $default === $value ) {
			return $default;
		}
		return null;
	}

	/**
	 * Sanitize the value of a multiple-choice field (checkbox_group) against its options.
	 *
	 * Unknown entries are dropped instead of refusing the whole field: a stored
	 * selection can hold a choice that no longer exists, such as the role of a
	 * plugin that was removed, and the next save would otherwise always fail.
	 *
	 * @param mixed                $value The value to sanitize.
	 * @param array<string, mixed> $field The field config.
	 * @return string[]|null The chosen options, or null when the value is not a list.
	 */
	// phpcs:disable
	private function sanitize_choices( $value, array $field ): ?array {
		// phpcs:enable
		if ( empty( $value ) ) {
			return [];
		}
		if ( ! is_array( $value ) ) {
			return null;
		}

		$allowed = $this->get_allowed_field_values( $field );
		$choices = [];
		foreach ( $value as $choice ) {
			if ( ! is_scalar( $choice ) ) {
				continue;
			}
			$choice = sanitize_text_field( (string) $choice );
			if ( null === $allowed || in_array( $choice, $allowed, true ) ) {
				$choices[] = $choice;
			}
		}
		return $choices;
	}

	/**
	 * Strictly sanitize a Custom CSS value.
	 *
	 * Allows CSS variables and standard CSS, but removes anything that could load
	 * external resources or break out of the inline <style> element it is rendered in.
	 *
	 * @param string $css The raw CSS.
	 * @return string The sanitized CSS.
	 */
	public function sanitize_css( string $css ): string {
		// Strip CSS comments first so split-token obfuscation (e.g. "@imp/**/ort") cannot bypass the checks below.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		// Strip HTML tag starts (e.g. "</style>", "<script>", "<!--") so the value cannot break out of, or inject markup
		// into, the <style> element it is rendered in. A "<" is only removed when it begins a tag ("<" + letter / "!" / "/"),
		// which preserves the CSS child combinator ">" and range media queries such as "@media (width < 600px)".
		$css = (string) preg_replace( '#<(?=[!/a-z])#i', '', $css );

		$denylist = [
			'#@\s*import#i',
			'#@\s*charset#i',
			'#expression\s*\(#i',
			'#javascript\s*:#i',
			'#vbscript\s*:#i',
			'#behaviou?r\s*:#i',
			'#-moz-binding#i',
		];

		// Strip plain url(...) and the denylisted at-rules/tokens (the common, non-evasive case). \s* guards against
		// whitespace-based evasion. A publicly shared report must never load external resources.
		$css = (string) preg_replace( '#url\s*\([^)]*\)?#i', '', $css );
		$css = (string) preg_replace( $denylist, '', $css );

		// Backstop against CSS escape-sequence evasion: the browser decodes "\75rl(" to "url(" and "@\69mport" to
		// "@import", but the literal token never appears in the raw source, so the strip above misses it. Decode the
		// escapes into a detection-only copy; if any denylisted token or markup reappears, the value is hostile -> drop it.
		$decoded  = $this->decode_css_escapes( $css );
		$patterns = array_merge( $denylist, [ '#url\s*\(#i', '#<\s*[a-z!/]#i' ] );
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $decoded ) ) {
				return '';
			}
		}

		return trim( $css );
	}

	/**
	 * Decode CSS escape sequences for detection purposes only.
	 *
	 * @param string $css The CSS to decode.
	 * @return string The CSS with escape sequences resolved.
	 */
	private function decode_css_escapes( string $css ): string {
		// Unicode escape: "\" + 1-6 hex digits + optional single trailing whitespace -> the code point.
		$css = (string) preg_replace_callback(
			'/\\\\([0-9A-Fa-f]{1,6})\s?/',
			static function ( array $m ): string {
				$code = hexdec( $m[1] );
				if ( $code < 128 ) {
					return chr( $code );
				}
				return function_exists( 'mb_chr' ) ? (string) mb_chr( $code, 'UTF-8' ) : '';
			},
			$css
		);
		// Simple escape: "\" + any other character -> that character (e.g. "\@" -> "@").
		return (string) preg_replace( '/\\\\(.)/s', '$1', $css );
	}

	/**
	 * Sanitize type against list of allowed field types.
	 *
	 * @param string $type The field type to sanitize.
	 * @return string Sanitized field type.
	 */
	public function sanitize_field_type( string $type ): string {
		$types   = $this->allowed_field_types();
		$default = $this->default_field_type();

		if ( in_array( $type, $types, true ) ) {
			return $type;
		}

		return $default;
	}

	/**
	 * Sanitize a status.
	 *
	 * @param string $status The status to sanitize.
	 * @return string Sanitized status.
	 */
	public function sanitize_status( string $status ): string {
		$statuses = $this->allowed_goal_statuses();
		$default  = $this->default_status();

		if ( in_array( $status, $statuses, true ) ) {
			return $status;
		}

		return $default;
	}

	/**
	 * Sanitize an interval string.
	 *
	 * @param string $interval The interval to sanitize.
	 * @return string Sanitized interval.
	 */
	public function sanitize_interval( string $interval ): string {
		$intervals = $this->allowed_intervals();
		$default   = $this->default_interval();

		if ( in_array( $interval, $intervals, true ) ) {
			return $interval;
		}

		return $default;
	}

	/**
	 * Sanitize a goal metric.
	 *
	 * @param string $metric The goal metric to sanitize.
	 * @return string Sanitized goal metric.
	 */
	public function sanitize_goal_conversion_metric( string $metric ): string {
		$metrics = $this->allowed_goal_metrics();
		$default = $this->default_goal_metric();

		if ( in_array( $metric, $metrics, true ) ) {
			return $metric;
		}

		return $default;
	}

	/**
	 * Sanitize archive status.
	 *
	 * @param string $status The archive status to sanitize.
	 * @return string Sanitized archive status.
	 */
	public function sanitize_archive_status( string $status ): string {
		$statuses = $this->allowed_archive_statuses();
		$default  = $this->default_archive_status();

		if ( in_array( $status, $statuses, true ) ) {
			return $status;
		}

		return $default;
	}

	/**
	 * Sanitize lookup table type.
	 *
	 * @param string $type The lookup table type to sanitize.
	 * @return string Sanitized lookup table type.
	 */
	public function sanitize_lookup_table_type( string $type ): string {
		$types   = $this->allowed_lookup_table_types();
		$default = $this->default_lookup_table_type();

		if ( in_array( $type, $types, true ) ) {
			return $type;
		}

		return $default;
	}

	/**
	 * Sanitize a collection of email reports.
	 *
	 * @param array $email_reports Array of email reports to sanitize.
	 * @return array<array<string, mixed>> Sanitized email reports.
	 */
	public function sanitize_email_reports( array $email_reports ): array {
		$sanitized_email_reports = [];
		foreach ( $email_reports as $report ) {
			if ( ! isset( $report['email'] ) ) {
				continue;
			}

			$sanitized_report          = [];
			$sanitized_report['email'] = sanitize_email( $report['email'] );
			if ( isset( $report['frequency'] ) ) {
				$sanitized_report['frequency'] = $this->sanitize_interval( $report['frequency'] );
			}
			$sanitized_email_reports[] = $sanitized_report;
		}

		return $sanitized_email_reports;
	}

	/**
	 * Sanitize a list of email addresses.
	 *
	 * Accepts an array, a JSON array or a comma or newline separated string (the
	 * last two for WP-CLI). Invalid addresses are dropped, duplicates removed
	 * (case-insensitive) and the list is capped. Used for report recipients and
	 * alert email recipients; the React side mirrors the cap (MAX_EMAIL_RECIPIENTS).
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum number of addresses kept.
	 * @return string[] Valid, unique email addresses.
	 */
	public function sanitize_email_list( mixed $value, int $max = 100 ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : preg_split( '/[\s,]+/', $value );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		$emails = [];
		foreach ( $value as $email ) {
			if ( ! is_string( $email ) ) {
				continue;
			}

			$email = sanitize_email( $email );
			$key   = strtolower( $email );
			if ( '' === $email || ! is_email( $email ) || isset( $emails[ $key ] ) ) {
				continue;
			}

			$emails[ $key ] = $email;
			if ( count( $emails ) >= $max ) {
				break;
			}
		}

		return array_values( $emails );
	}

	/**
	 * Sanitize the alert grid: known alerts and channels only, booleans only.
	 *
	 * Only the rows this install stores are kept: free leaves out the Pro rows
	 * (Alert_Preferences::get_storable_rows()). Missing channels get their
	 * default. Accepts a JSON object as well, for WP-CLI.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, array<string, bool>> Alert switches keyed by alert and channel.
	 */
	public function sanitize_alert_channels( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}

		$alerts = array_intersect_key( Alert_Preferences::get_defaults(), array_flip( ( new Alert_Preferences() )->get_storable_rows() ) );
		if ( ! is_array( $value ) ) {
			return $alerts;
		}

		foreach ( $alerts as $row => $channels ) {
			if ( ! isset( $value[ $row ] ) || ! is_array( $value[ $row ] ) ) {
				continue;
			}

			foreach ( array_keys( $channels ) as $channel ) {
				if ( array_key_exists( $channel, $value[ $row ] ) ) {
					$alerts[ $row ][ $channel ] = (bool) filter_var( $value[ $row ][ $channel ], FILTER_VALIDATE_BOOLEAN );
				}
			}
		}

		return $alerts;
	}

	/**
	 * Sanitize and destructure a URL.
	 *
	 * Ensures the URL is safe and valid, then extracts its components.
	 *
	 * @param string|null $url The input URL.
	 * @return array{
	 *     scheme: string,
	 *     host: string,
	 *     path: string,
	 *     parameters: string,
	 *     fragment: string
	 * }
	 */
	public function sanitize_url( ?string $url ): array {
		$url_destructured = [
			'scheme'     => 'https',
			'host'       => '',
			'path'       => '',
			'parameters' => '',
			'fragment'   => '',
		];

		if ( empty( $url ) ) {
			return $url_destructured;
		}

		if ( ! function_exists( 'wp_kses_bad_protocol' ) ) {
			require_once ABSPATH . '/wp-includes/kses.php';
		}

		$sanitized_url = filter_var( $url, FILTER_SANITIZE_URL );
		// Validate the URL.
		if ( ! filter_var( $sanitized_url, FILTER_VALIDATE_URL ) ) {
			return $url_destructured;
		}

		if ( ! function_exists( 'wp_parse_url' ) ) {
			require_once ABSPATH . '/wp-includes/http.php';
		}
		$url = wp_parse_url( esc_url_raw( $sanitized_url ) );
		if ( isset( $url['host'] ) ) {
			$path                       = $url['path'] ?? '';
			$url_destructured['host']   = $url['host'];
			$url_destructured['scheme'] = $url['scheme'];
			// Not cut here: fit_to_column() needs the full path to give a long one its own hash when the hit is prepared.
			$url_destructured['path'] = trailingslashit( $path );
			// Cap query parameters length to 1000 characters to prevent query string flooding.
			$raw_params                     = $url['query'] ?? '';
			$url_destructured['parameters'] = mb_substr( $raw_params, 0, 1000, 'UTF-8' );
			// The fragment is kept apart from the query: gluing it onto the
			// parameters string corrupts the last query value
			// ('currency=USD' + 'pricing' became 'currency=USDpricing') and
			// breaks the campaign parameter parsing that splits on '&'.
			$url_destructured['fragment'] = $url['fragment'] ?? '';
		}
		return $url_destructured;
	}

	/**
	 * Sanitize a user ID.
	 *
	 * @param mixed $uid User ID to sanitize.
	 * @return string Sanitized user ID, or '' when it is not valid.
	 *
	 * mixed: comes straight from a cookie or tracking data, where a visitor can send an array.
	 */
	public function sanitize_uid( mixed $uid ): string {
		if ( ! is_string( $uid ) && ! is_int( $uid ) ) {
			return '';
		}

		$uid = (string) $uid;
		if ( strlen( $uid ) === 0 || strlen( $uid ) > 64 || ! preg_match( '/^[a-z0-9-]+$/', $uid ) ) {
			return '';
		}

		return $uid;
	}

	/**
	 * Sanitize a fingerprint.
	 *
	 * @param mixed $fingerprint Fingerprint to sanitize.
	 * @return string Sanitized fingerprint, or '' when it is not valid.
	 *
	 * mixed: comes straight from tracking data, where a visitor can send an array.
	 */
	public function sanitize_fingerprint( mixed $fingerprint ): string {
		// Shared with buffer-endpoint.php, which runs without WordPress.
		require_once dirname( __DIR__ ) . '/session-path.php';
		return \burst_sanitize_fingerprint( $fingerprint );
	}

	/**
	 * Sanitize the scroll-zone dwell times sent by the tracker: a JSON object
	 * with exactly the four fixed zone keys and a millisecond integer each.
	 * Anything else — unknown keys, non-numeric values, malformed or oversized
	 * input — is dropped, and values are clamped to one day, so the TEXT
	 * column only ever stores the ~60-byte canonical shape (the beacon is
	 * public, so the raw value is attacker-controlled) and the aggregation can
	 * trust the numbers.
	 *
	 * @param mixed $dwell_zones Raw request value.
	 * @return string Canonical JSON, or '' when nothing valid was sent.
	 */
	public function sanitize_dwell_zones( mixed $dwell_zones ): string {
		if ( ! is_string( $dwell_zones ) || '' === $dwell_zones || strlen( $dwell_zones ) > 255 ) {
			return '';
		}
		$decoded = json_decode( wp_unslash( $dwell_zones ), true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}
		$max_ms    = DAY_IN_SECONDS * 1000;
		$sanitized = [];
		foreach ( [ '0_25', '25_50', '50_75', '75_100' ] as $zone ) {
			$value = $decoded[ $zone ] ?? 0;
			if ( ! is_int( $value ) && ! is_float( $value ) ) {
				$value = 0;
			}
			$sanitized[ $zone ] = min( $max_ms, max( 0, (int) $value ) );
		}
		if ( 0 === array_sum( $sanitized ) ) {
			return '';
		}
		return (string) wp_json_encode( $sanitized );
	}

	/**
	 * Memoized referrer spam list as a lookup map [ host => true ].
	 *
	 * @var array<string, bool>|null
	 */
	protected static ?array $referrer_spam_lookup = null;

	/**
	 * Reset the referrer spam lookup memo (e.g. for unit tests).
	 */
	public static function reset_referrer_spam_lookup(): void {
		self::$referrer_spam_lookup = null;
	}

	/**
	 * Get the referrer spam lookup set.
	 *
	 * Reads the spam list file once per process, applies the filter, and
	 * converts to an associative array for O(1) isset() lookups.
	 *
	 * @return array<string, bool> Associative array of spam domains as keys.
	 */
	protected function get_referrer_spam_lookup(): array {
		if ( null !== self::$referrer_spam_lookup ) {
			return self::$referrer_spam_lookup;
		}

		if ( ! defined( 'BURST_PATH' ) ) {
			$dir     = plugin_dir_path( __FILE__ );
			$src_pos = strpos( $dir, '/includes/' );
			$dir     = $src_pos !== false ? substr( $dir, 0, $src_pos + 1 ) : $dir;
			define( 'BURST_PATH', $dir );
		}

		$spam_file = BURST_PATH . 'lib/vendor/matomo/referrer-spam-list/spammers.txt';
		$raw_list  = file_exists( $spam_file ) ? file( $spam_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : [];
		if ( ! is_array( $raw_list ) ) {
			$raw_list = [];
		}

		/**
		 * Filters the raw list of referrer spam domains.
		 *
		 * @param array<int, string> $raw_list List of domain names considered spam.
		 */
		$filtered_list = apply_filters( 'burst_referrer_spam_list', $raw_list );

		// Host names are case-insensitive: keys are lowercased here and the
		// referrer host is lowercased before the lookup.
		$lookup = [];
		if ( is_array( $filtered_list ) ) {
			foreach ( $filtered_list as $domain ) {
				$domain = is_string( $domain ) ? strtolower( trim( $domain ) ) : '';
				if ( '' !== $domain ) {
					$lookup[ $domain ] = true;
				}
			}
		}

		self::$referrer_spam_lookup = $lookup;
		return self::$referrer_spam_lookup;
	}

	/**
	 * Sanitize referrer.
	 *
	 * @param string|null $referrer Referrer URL to sanitize.
	 * @return string Sanitized referrer URL.
	 */
	public function sanitize_referrer( ?string $referrer ): string {
		if ( empty( $referrer ) ) {
			return '';
		}

		$referrer = filter_var( $referrer, FILTER_SANITIZE_URL );
		// we use parse_url instead of wp_parse_url so we don't need to load a wp file here.
        //phpcs:ignore
        $referrer_host = parse_url( $referrer, PHP_URL_HOST );
		// No referrer header = direct traffic.
		if ( empty( $referrer_host ) ) {
			return '';
		}

		// Sanitize current host.
		if ( isset( $_SERVER['HTTP_HOST'] ) ) {
			$current_host = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		} elseif ( isset( $_SERVER['SERVER_NAME'] ) ) {
			$current_host = sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) );
		} else {
			// we use parse_url so we don't need to load a wp file here.
            //phpcs:ignore
			$current_host = parse_url( site_url(), PHP_URL_HOST );
		}

		$current_host  = preg_replace( '/^www\./i', '', $current_host );
		$referrer_host = preg_replace( '/^www\./i', '', $referrer_host );

		// don't track if referrer is the same as current host.
		// if referrer_url starts with current_host, then it is not a referrer.
		if ( str_starts_with( $referrer_host, $current_host ) ) {
			return '';
		}

		$spam_lookup = $this->get_referrer_spam_lookup();
		$host_lower  = strtolower( $referrer_host );
		if ( isset( $spam_lookup[ $host_lower ] ) ) {
			return 'spammer';
		}

		$parts       = explode( '.', $host_lower );
		$parts_count = count( $parts );
		while ( $parts_count > 2 ) {
			array_shift( $parts );
			--$parts_count;
			$parent = implode( '.', $parts );
			if ( isset( $spam_lookup[ $parent ] ) ) {
				return 'spammer';
			}
		}

		return untrailingslashit( $referrer_host );
	}

	/**
	 * Sanitize time on page.
	 *
	 * @param string|null $time_on_page Time on page to sanitize.
	 * @return int Sanitized time on page.
	 */
	public function sanitize_time_on_page( ?string $time_on_page ): int {
		return max( 0, min( 86400000, (int) $time_on_page ) );
	}

	/**
	 * Configuration file for validation rules
	 * These values define valid options for various fields throughout the application
	 * All values can be filtered using WordPress hooks
	 */

	/**
	 * Allowed goal statuses
	 *
	 * @return array<int, string> List of valid goal statuses
	 */
	public function allowed_goal_statuses(): array {
		return apply_filters(
			'burst_allowed_goal_statuses',
			[
				'all',
				'active',
				'inactive',
				'archived',
			]
		);
	}

	/**
	 * Default status (fallback when an invalid status is provided)
	 *
	 * @return string Default status
	 */
	public function default_status(): string {
		return apply_filters( 'burst_default_status', 'inactive' );
	}

	/**
	 * Allowed field types
	 *
	 * @return array<int, string> List of valid field types
	 */
	public function allowed_field_types(): array {
		return apply_filters(
			'burst_allowed_field_types',
			[
				'hidden',
				'database',
				'checkbox',
				'radio',
				'text',
				'textarea',
				'number',
				'email',
				'select',
				'ip_blocklist',
				'email_reports',
				'user_role_blocklist',
				'checkbox_group',
				'license',
				'anonymous_usage_data',
				'css',
				'integration_row',
				'integrations_intro',
				'slack_webhook',
				'email_list',
				'alert_channels',
				'uptime_monitoring',
			]
		);
	}

	/**
	 * Default field type (fallback when an invalid field type is provided)
	 *
	 * @return string Default field type
	 */
	public function default_field_type(): string {
		return apply_filters( 'burst_default_field_type', 'checkbox' );
	}

	/**
	 * Allowed interval types
	 *
	 * @return array<int, string> List of valid interval types
	 */
	public function allowed_intervals(): array {
		return apply_filters(
			'burst_allowed_intervals',
			[
				'hour',
				'day',
				'week',
				'month',
			]
		);
	}

	/**
	 * Default interval (fallback when an invalid interval is provided)
	 *
	 * @return string Default interval
	 */
	public function default_interval(): string {
		return apply_filters( 'burst_default_interval', 'day' );
	}

	/**
	 * Allowed goal metric types
	 *
	 * @return array<int, string> List of valid goal metric names
	 */
	public function allowed_goal_metrics(): array {
		return apply_filters(
			'burst_allowed_goal_metrics',
			[
				'pageviews',
				'visitors',
				'sessions',
			]
		);
	}

	/**
	 * Default goal metric (fallback when an invalid goal metric is provided)
	 *
	 * @return string Default goal metric
	 */
	public function default_goal_metric(): string {
		return apply_filters( 'burst_default_goal_metric', 'pageviews' );
	}

	/**
	 * Allowed archive statuses
	 *
	 * @return array<int, string> List of valid archive statuses
	 */
	public function allowed_archive_statuses(): array {
		return apply_filters(
			'burst_allowed_archive_statuses',
			[
				'archived',
				'restored',
				'archiving',
				'failed',
				'deleted',
			]
		);
	}

	/**
	 * Default archive status
	 *
	 * @return string Default archive status
	 */
	public function default_archive_status(): string {
		return apply_filters( 'burst_default_archive_status', 'archived' );
	}

	/**
	 * Allowed lookup table types
	 *
	 * @return array<int, string> List of valid lookup table types
	 */
	public function allowed_lookup_table_types(): array {
		return apply_filters(
			'burst_allowed_lookup_table_types',
			[
				'browser',
				'browser_version',
				'device',
				'platform',
			]
		);
	}

	/**
	 * Default lookup table type
	 *
	 * @return string Default lookup table type
	 */
	public function default_lookup_table_type(): string {
		return apply_filters( 'burst_default_lookup_table_type', 'browser' );
	}

	/**
	 * Configuration for filter validation
	 *
	 * @return array<string, array<string, string>> Filter validation configuration
	 */
	public function filter_validation_config(): array {
		return apply_filters(
			'burst_filter_validation_config',
			[
				'goal_id'     => [
					'sanitize' => [ $this, 'sanitize_goal_id_filter' ],
					'type'     => 'int',
				],
				'bounces'     => [
					'sanitize' => [ $this, 'sanitize_include_exclude' ],
					'type'     => 'string',
				],
				'page_id'     => [
					'sanitize' => 'absint',
					'type'     => 'int',
				],
				'page_url'    => [
					'sanitize' => 'sanitize_text_field',
					'type'     => 'string',
				],
				'referrer'    => [
					'sanitize' => 'sanitize_text_field',
					'type'     => 'string',
				],
				'device'      => [
					'sanitize' => [ $this, 'sanitize_device_filter' ],
					'type'     => 'string',
				],
				'new_visitor' => [
					'sanitize' => [ $this, 'sanitize_include_exclude' ],
					'type'     => 'string',
				],
			]
		);
	}

	/**
	 * Sanitize device filter value
	 *
	 * @param string $device Device value to sanitize.
	 * @return string Sanitized device value
	 */
	public function sanitize_device_filter( string $device ): string {
		$allowed_devices = [ 'desktop', 'tablet', 'mobile', 'other' ];

		if ( in_array( $device, $allowed_devices, true ) ) {
			return $device;
		}

		return '';
	}

	/**
	 * Sanitize the goal filter: a goal id, or 'all' for every active goal (the
	 * goals dashboard's All goals view).
	 *
	 * @param string $value Value to sanitize.
	 * @return int|string The goal id, or 'all'.
	 */
	public function sanitize_goal_id_filter( string $value ): int|string {
		return 'all' === $value ? 'all' : absint( $value );
	}

	/**
	 * Sanitize include or exclude values.
	 *
	 * Accepts canonical string values ('include' / 'exclude') as well as the
	 * common boolean-like string aliases ('1', '0', 'true', 'false') that the
	 * frontend or REST API may transmit.
	 *
	 * @param string $value value to sanitize.
	 * @return string 'include' or 'exclude'.
	 */
	public function sanitize_include_exclude( string $value ): string {
		if ( $value === 'include' || $value === '1' || $value === 'true' ) {
			return 'include';
		}

		return 'exclude';
	}

	/**
	 * Sanitize and convert a boolean value.
	 *
	 * @param string $value The value to sanitize.
	 * @return bool Sanitized boolean value.
	 */
	public function sanitize_and_convert_boolean( string $value ): bool {
		if ( $value === 'include' ) {
			return true;
		}
		if ( $value === 'exclude' ) {
			return false;
		}
		return false;
	}

	/**
	 * Default goal type (fallback when an invalid goal type is provided)
	 *
	 * @return string Default goal type
	 */
	public function default_goal_type(): string {
		return apply_filters( 'burst_default_goal_type', 'clicks' );
	}

	/**
	 * Get available arguments for a specific data type
	 *
	 * @param string $type The data type for which to get available arguments.
	 * @return array<int, string> List of available arguments for the specified data type
	 */
	public function get_data_available_args( string $type ): array {
		$default_args = [ 'filters', 'metrics', 'group_by', 'goal_id', 'date_start', 'date_end', 'compare_mode', 'compare_date_start', 'compare_date_end' ];

		// Allow filtering of available args by type.
		return apply_filters( 'burst_get_data_available_args', $default_args, $type );
	}

	/**
	 * Sanitize date string for use in date queries.
	 *
	 * @param string|null $date Date string to sanitize (expected format: Y-m-d).
	 * @return string Sanitized date string in Y-m-d format or empty string if invalid.
	 */
	public function normalize_date( ?string $date ): string {
		if ( empty( $date ) ) {
			return '';
		}

		// Remove any non-date characters and trim.
		$date = trim( sanitize_text_field( $date ) );

		// Try to create DateTime object from Y-m-d format.
		$datetime = \DateTime::createFromFormat( 'Y-m-d H:i:s', $date, wp_timezone() );
		// Check if the date was parsed successfully and matches the input exactly.
		if ( ! $datetime || $datetime->format( 'Y-m-d H:i:s' ) !== $date ) {
			return '';
		}

		// Return the unix timestamp as string instead of int.
		return (string) self::convert_date_to_unix( $datetime->format( 'Y-m-d H:i:s' ) );
	}
}
