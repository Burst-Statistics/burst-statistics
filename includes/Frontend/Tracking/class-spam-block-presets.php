<?php
/**
 * Curated browser/user-agent blocking presets and shared rule matcher.
 *
 * @package Burst
 */

namespace Burst\Frontend\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Defines selectable spam/bot browser blocking presets and evaluates whether
 * an incoming hit matches enabled presets or custom block rules.
 */
class Spam_Block_Presets {

	public const PRESET_ANCIENT_BROWSERS      = 'ancient_browsers';
	public const PRESET_OUTDATED_BROWSERS     = 'outdated_browsers';
	public const PRESET_UNIDENTIFIED_BROWSERS = 'unidentified_browsers';

	/**
	 * Canonical preset slugs. Stored separately from get_presets() so tracking
	 * endpoints running under SHORTINIT (without l10n/__()) never call __().
	 *
	 * @var string[]
	 */
	public const PRESET_KEYS = [
		self::PRESET_ANCIENT_BROWSERS,
		self::PRESET_OUTDATED_BROWSERS,
		self::PRESET_UNIDENTIFIED_BROWSERS,
	];

	/**
	 * Major version cutoffs (exclusive upper bound) per preset and browser name.
	 *
	 * @var array<string, array<string, int>>
	 */
	private const VERSION_CUTOFFS = [
		self::PRESET_ANCIENT_BROWSERS  => [
			'Chrome'  => 100,
			'Edge'    => 100,
			'Firefox' => 100,
			'Safari'  => 13,
			'Opera'   => 85,
		],
		self::PRESET_OUTDATED_BROWSERS => [
			'Chrome'  => 126,
			'Edge'    => 126,
			'Firefox' => 126,
			'Safari'  => 18,
			'Opera'   => 110,
		],
	];

	/**
	 * Discontinued Internet Explorer browser identifiers.
	 *
	 * @var string[]
	 */
	private const LEGACY_IE_BROWSERS = [ 'MSIE', 'IEMobile' ];

	/**
	 * Prefix of a custom block rule that targets a parsed browser. Burst-specific,
	 * so an existing text rule such as `browser:` keeps matching as plain text.
	 */
	public const BROWSER_RULE_PREFIX = 'burst-browser:';

	/**
	 * Metadata for all supported blocking presets, in display order.
	 *
	 * @return array<string, array{label: string, description: string}>
	 */
	public static function get_presets(): array {
		return [
			self::PRESET_ANCIENT_BROWSERS      => [
				'label'       => __( 'Ancient browsers (pre-2022 and Internet Explorer)', 'burst-statistics' ),
				'description' => __( 'Blocks Internet Explorer plus Chrome, Edge and Firefox below version 100, Safari below 13 and Opera below 85. Keeps Windows 7 and 8.1 final browser versions working.', 'burst-statistics' ),
			],
			self::PRESET_OUTDATED_BROWSERS     => [
				'label'       => __( 'Outdated browsers (more than 2 years old)', 'burst-statistics' ),
				'description' => __( 'Blocks Chrome, Edge and Firefox below version 126, Safari below 18, Opera below 110 and Internet Explorer. May exclude visitors on older devices that cannot update.', 'burst-statistics' ),
			],
			self::PRESET_UNIDENTIFIED_BROWSERS => [
				'label'       => __( 'Unidentified browser user agents', 'burst-statistics' ),
				'description' => __( 'Blocks hits carrying a user agent that does not identify a known browser family (for example bare Mozilla/5.0 or custom scraper tokens).', 'burst-statistics' ),
			],
		];
	}

	/**
	 * Options array for the settings field config (key => label).
	 *
	 * @return array<string, string>
	 */
	public static function get_field_options(): array {
		$options = [];
		foreach ( self::get_presets() as $key => $preset ) {
			$options[ $key ] = $preset['label'];
		}
		return $options;
	}

	/**
	 * Per-option helper descriptions for the settings field config (key => description).
	 *
	 * @return array<string, string>
	 */
	public static function get_option_descriptions(): array {
		$descriptions = [];
		foreach ( self::get_presets() as $key => $preset ) {
			$descriptions[ $key ] = $preset['description'];
		}
		return $descriptions;
	}

	/**
	 * Normalize an option value into a valid list of preset keys.
	 *
	 * Mixed $raw: burst_get_option() can return any stored type (array, bool or string) on legacy/corrupted options.
	 *
	 * @param mixed $raw Raw option value.
	 * @return string[]
	 */
	public static function normalize_selected_presets( mixed $raw ): array {
		if ( empty( $raw ) || ! is_array( $raw ) ) {
			return [];
		}

		$filtered = [];
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			if ( in_array( $item, self::PRESET_KEYS, true ) && ! in_array( $item, $filtered, true ) ) {
				$filtered[] = $item;
			}
		}
		return $filtered;
	}

	/**
	 * Check whether a hit matches any enabled blocking preset.
	 *
	 * @param string[] $enabled_presets Selected preset slugs.
	 * @param string   $browser         Parsed browser name ('' if unrecognized or omitted).
	 * @param string   $browser_version Parsed browser version string.
	 * @param string   $raw_user_agent  Raw payload user agent string (empty on update beacons).
	 */
	public static function matches_any_preset(
		array $enabled_presets,
		string $browser,
		string $browser_version,
		string $raw_user_agent = ''
	): bool {
		foreach ( $enabled_presets as $preset ) {
			if ( self::matches_preset( $preset, $browser, $browser_version, $raw_user_agent ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a hit matches a single blocking preset.
	 */
	public static function matches_preset(
		string $preset,
		string $browser,
		string $browser_version,
		string $raw_user_agent = ''
	): bool {
		if ( self::PRESET_UNIDENTIFIED_BROWSERS === $preset ) {
			// Update hits intentionally omit payload user_agent; only block hits that
			// explicitly sent a user_agent the parser could not identify.
			return '' !== trim( $raw_user_agent ) && '' === $browser;
		}

		if ( '' === $browser ) {
			return false;
		}

		if ( isset( self::VERSION_CUTOFFS[ $preset ] ) ) {
			if ( in_array( $browser, self::LEGACY_IE_BROWSERS, true ) ) {
				return true;
			}

			$cutoff = self::VERSION_CUTOFFS[ $preset ][ $browser ] ?? null;
			if ( null === $cutoff ) {
				return false;
			}

			$major = self::extract_major_version( $browser_version );
			return $major > 0 && $major < $cutoff;
		}

		return false;
	}

	/**
	 * Extract the leading integer major version from a version string.
	 */
	public static function extract_major_version( string $version ): int {
		if ( 1 !== preg_match( '/^(\d+)/', trim( $version ), $matches ) ) {
			return 0;
		}

		return (int) $matches[1];
	}

	/**
	 * Suggest a custom_block_rules line targeting a specific parsed browser + version.
	 *
	 * Uses the explicit `burst-browser:Name/Version` syntax so suggestions match the
	 * parsed browser family rather than substrings shared across Chromium browsers
	 * (such as Edge or Opera user agents containing Chrome/x.y.z).
	 */
	public static function get_suggested_rule( string $browser, string $browser_version ): string {
		$browser         = trim( $browser );
		$browser_version = trim( $browser_version );

		if ( '' === $browser ) {
			return '';
		}

		return self::BROWSER_RULE_PREFIX . ( '' !== $browser_version ? "{$browser}/{$browser_version}" : $browser );
	}

	/**
	 * Parse an explicit browser-targeting rule line (`burst-browser:Name/Version` or `burst-browser:Name`).
	 *
	 * @param string $rule Trimmed custom block rule line.
	 * @return array{browser: string, version: string}|null Null when the line is not an explicit browser rule.
	 */
	public static function parse_browser_rule( string $rule ): ?array {
		$rule = trim( $rule );
		if ( 0 !== stripos( $rule, self::BROWSER_RULE_PREFIX ) ) {
			return null;
		}

		$spec = trim( substr( $rule, strlen( self::BROWSER_RULE_PREFIX ) ) );
		if ( '' === $spec ) {
			return null;
		}

		$parts   = explode( '/', $spec, 2 );
		$browser = trim( $parts[0] );
		$version = isset( $parts[1] ) ? trim( $parts[1] ) : '';

		if ( '' === $browser ) {
			return null;
		}

		return [
			'browser' => $browser,
			'version' => $version,
		];
	}

	/**
	 * Determine whether a parsed (browser, browser_version) pair satisfies an explicit browser rule.
	 *
	 * @param array{browser: string, version: string} $rule            Parsed browser rule.
	 * @param string                                  $browser         Parsed hit browser name.
	 * @param string                                  $browser_version Parsed hit browser version.
	 */
	private static function matches_browser_rule( array $rule, string $browser, string $browser_version ): bool {
		if ( '' === $browser || 0 !== strcasecmp( $rule['browser'], $browser ) ) {
			return false;
		}

		if ( '' === $rule['version'] ) {
			return true;
		}

		if ( '' === $browser_version ) {
			return false;
		}

		$rule_version = strtolower( $rule['version'] );
		$hit_version  = strtolower( $browser_version );

		return $hit_version === $rule_version || str_starts_with( $hit_version, $rule_version . '.' );
	}

	/**
	 * Match custom_block_rules text against page URL, referrer, user agents, and parsed browser info.
	 *
	 * @param string          $block_rules       Raw newline-delimited rules setting value.
	 * @param string          $page_url          Full request URL.
	 * @param string          $referrer          Sanitized referrer URL.
	 * @param string|string[] $user_agents       Request User-Agent header/payload string(s).
	 * @param callable|null   $on_invalid_regex  Optional callback invoked with an invalid regex pattern.
	 * @param bool            $omit_empty_fields Omit empty string fields (only for synthetic/partial checks).
	 * @param string          $browser           Parsed browser name for explicit browser rules.
	 * @param string          $browser_version   Parsed browser version for explicit browser rules.
	 */
	public static function matches_custom_block_rules(
		string $block_rules,
		string $page_url,
		string $referrer,
		string|array $user_agents,
		?callable $on_invalid_regex = null,
		bool $omit_empty_fields = false,
		string $browser = '',
		string $browser_version = ''
	): bool {
		if ( '' === trim( $block_rules ) ) {
			return false;
		}

		$rules = array_filter(
			array_map( 'trim', explode( "\n", $block_rules ) ),
			static fn( string $rule ): bool => '' !== $rule
		);

		$ua_list    = is_array( $user_agents ) ? $user_agents : [ $user_agents ];
		$raw_fields = array_merge( [ $page_url, $referrer ], array_map( 'strval', $ua_list ) );
		if ( $omit_empty_fields ) {
			$raw_fields = array_filter(
				$raw_fields,
				static fn( string $value ): bool => '' !== $value
			);
		}
		$fields_to_check = array_values( array_unique( $raw_fields ) );

		foreach ( $rules as $rule ) {
			$browser_rule = self::parse_browser_rule( $rule );
			if ( null !== $browser_rule ) {
				if ( self::matches_browser_rule( $browser_rule, $browser, $browser_version ) ) {
					return true;
				}
				continue;
			}

			$is_regex = 1 === preg_match( '/^\/.*\/[imsxu]*$/', $rule );

			if ( $is_regex ) {
				foreach ( $fields_to_check as $field ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Intentionally suppressing errors for user-provided regex patterns.
					$match_result = @preg_match( $rule, $field );

					if ( false === $match_result ) {
						if ( null !== $on_invalid_regex ) {
							$on_invalid_regex( $rule );
						}
						break;
					}

					if ( 1 === $match_result ) {
						return true;
					}
				}
				continue;
			}

			foreach ( $fields_to_check as $field ) {
				if ( false !== stripos( $field, $rule ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Determine whether a detected browser + version is already covered by
	 * either selected presets or an explicit browser-version rule in custom_block_rules.
	 *
	 * @param string[] $enabled_presets Selected preset slugs.
	 * @param string   $custom_rules    Custom block rules textarea value.
	 * @param string   $browser         Browser name.
	 * @param string   $browser_version Browser version.
	 */
	public static function is_browser_version_blocked(
		array $enabled_presets,
		string $custom_rules,
		string $browser,
		string $browser_version
	): bool {
		if ( self::matches_any_preset( $enabled_presets, $browser, $browser_version ) ) {
			return true;
		}

		if ( '' === trim( $custom_rules ) ) {
			return false;
		}

		$rules = array_filter(
			array_map( 'trim', explode( "\n", $custom_rules ) ),
			static fn( string $rule ): bool => '' !== $rule
		);

		foreach ( $rules as $rule ) {
			$browser_rule = self::parse_browser_rule( $rule );
			if ( null !== $browser_rule && self::matches_browser_rule( $browser_rule, $browser, $browser_version ) ) {
				return true;
			}
		}

		return false;
	}
}
