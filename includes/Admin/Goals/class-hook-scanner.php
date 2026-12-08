<?php
/**
 * Scan active WordPress plugins and themes for declared action hooks.
 *
 * @package Burst
 */

namespace Burst\Admin\Goals;

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;

defined( 'ABSPATH' ) || exit;

/**
 * Statically scan active plugins and the active theme for literal do_action() calls.
 *
 * Results are cached in Admin_Options and rebuilt only when the set of active
 * plugins, their versions, or the active/parent theme changes.
 */
class Hook_Scanner {

	/**
	 * Stored key under Admin_Option_Category::SCANNED_HOOKS.
	 */
	public const OPTION_KEY = 'scanned_hooks';

	/**
	 * Schema version for cached scan results.
	 */
	public const CACHE_VERSION = 2;

	/**
	 * Maximum number of PHP files scanned in one pass.
	 */
	public const MAX_FILES = 10000;

	/**
	 * Maximum file size in bytes read during scanning (1 MiB).
	 */
	public const MAX_FILE_BYTES = 1048576;

	/**
	 * Wall-clock time budget in seconds for one scan pass.
	 */
	public const TIME_BUDGET = 3.0;

	/**
	 * Lowercase directory names excluded recursively during scanning.
	 *
	 * @var string[]
	 */
	private const EXCLUDED_DIRS = [
		'node_modules',
		'vendor',
		'.git',
		'tests',
		'test',
		'languages',
	];

	/**
	 * Common WordPress core lifecycle actions to exclude from suggestions.
	 *
	 * @var string[]
	 */
	private const CORE_ACTIONS = [
		'muplugins_loaded',
		'registered_taxonomy',
		'registered_post_type',
		'plugins_loaded',
		'sanitize_comment_cookies',
		'setup_theme',
		'unload_textdomain',
		'load_textdomain',
		'after_setup_theme',
		'init',
		'widgets_init',
		'register_sidebar',
		'wp_register_sidebar_widget',
		'wp_loaded',
		'parse_request',
		'send_headers',
		'parse_query',
		'pre_get_posts',
		'posts_selection',
		'wp',
		'template_redirect',
		'wp_enqueue_scripts',
		'wp_print_styles',
		'wp_print_scripts',
		'wp_head',
		'wp_body_open',
		'loop_start',
		'the_post',
		'loop_end',
		'get_sidebar',
		'wp_footer',
		'wp_print_footer_scripts',
		'shutdown',
		'wp_before_admin_bar_render',
		'wp_after_admin_bar_render',
		'wp_default_scripts',
		'wp_default_styles',
		'auth_cookie_valid',
		'set_current_user',
		'rest_api_init',
		'rest_request_before_callbacks',
		'rest_request_after_callbacks',
		'dynamic_sidebar_before',
		'dynamic_sidebar_after',
		'dynamic_sidebar',
		'enqueue_block_assets',
		'wp_load_speculation_rules',
		'parse_term_query',
		'pre_get_terms',
		'parse_tax_query',
		'pre_get_comments',
		'parse_comment_query',
		'wp_ajax_nopriv_heartbeat',
		'wp_ajax_nopriv_generate-password',
	];

	/**
	 * Search cached or freshly scanned hooks: prefix matches first, then substring matches.
	 *
	 * @param string $search Search query.
	 * @param int    $limit  Maximum number of matches to return.
	 * @return string[] Matching hook names.
	 */
	public static function get_matching_hooks( string $search = '', int $limit = 20 ): array {
		$limit = max( 1, $limit );
		$hooks = ( new self() )->get_hooks();

		$search = trim( strtolower( $search ) );
		if ( '' === $search ) {
			return array_values( array_slice( $hooks, 0, $limit ) );
		}

		$prefix_matches    = [];
		$substring_matches = [];

		foreach ( $hooks as $hook ) {
			$hook_lower = strtolower( $hook );
			if ( str_starts_with( $hook_lower, $search ) ) {
				$prefix_matches[] = $hook;
			} elseif ( false !== strpos( $hook_lower, $search ) ) {
				$substring_matches[] = $hook;
			}
		}

		return array_values( array_slice( array_merge( $prefix_matches, $substring_matches ), 0, $limit ) );
	}

	/**
	 * Delete cached scan results so the next lookup triggers a fresh scan.
	 */
	public static function invalidate_cache(): void {
		Admin_Options::delete( Admin_Option_Category::SCANNED_HOOKS, self::OPTION_KEY );
	}

	/**
	 * Return cached hooks per active plugin/theme entry and incrementally scan any uncached entries.
	 *
	 * The active theme (and parent theme) is ordered before plugins so budget-limited passes
	 * never starve theme hooks. When the budget runs out inside an entry, its file position and
	 * the hooks found so far are stored in `pending` under its key, and a later request resumes from that
	 * position instead of starting the entry over. An entry larger than one pass's budget
	 * therefore completes over several requests and never blocks the entries after it.
	 *
	 * @param int   $max_files   Maximum PHP files to scan in this pass.
	 * @param float $time_budget Wall-clock budget in seconds for this pass.
	 * @return string[] Sorted unique allowed hook names.
	 */
	public function get_hooks( int $max_files = self::MAX_FILES, float $time_budget = self::TIME_BUDGET ): array {
		$integrations      = $this->get_integrations();
		$wrapper_functions = $this->collect_wrapper_hook_functions( $integrations );
		$call_names        = $this->build_call_names( $wrapper_functions );
		$entries           = $this->get_environment_entries();
		$cached            = Admin_Options::get( Admin_Option_Category::SCANNED_HOOKS, self::OPTION_KEY, null );

		$cache_valid = is_array( $cached )
			&& ( $cached['version'] ?? 0 ) === self::CACHE_VERSION
			&& ( $cached['hook_functions'] ?? [] ) === $wrapper_functions
			&& isset( $cached['entries'] )
			&& is_array( $cached['entries'] );

		$cached_entries    = $cache_valid ? $cached['entries'] : [];
		$cached_pending    = $cache_valid ? $this->normalize_pending( is_array( $cached['pending'] ?? null ) ? $cached['pending'] : [] ) : [];
		$pending           = [];
		$completed_entries = [];
		$uncached_entries  = [];
		$found_hooks       = [];

		foreach ( $entries as $entry ) {
			$key = $entry['key'];
			if ( isset( $cached_entries[ $key ] ) && is_array( $cached_entries[ $key ] ) ) {
				$entry_hooks               = $this->normalize_hooks( $cached_entries[ $key ] );
				$completed_entries[ $key ] = $entry_hooks;
				foreach ( $entry_hooks as $hook ) {
					$found_hooks[ $hook ] = true;
				}
			} else {
				$uncached_entries[ $key ] = $entry['path'];
			}
		}

		// Keep the progress of unfinished entries that are still active, also when this pass does not reach them.
		$pending = array_intersect_key( $cached_pending, $uncached_entries );

		if ( ! empty( $uncached_entries ) ) {
			$files_scanned = 0;
			$deadline      = microtime( true ) + $time_budget;

			foreach ( $uncached_entries as $key => $path ) {
				if ( $files_scanned >= $max_files || microtime( true ) >= $deadline ) {
					break;
				}

				// Resume an entry that a previous pass left unfinished.
				$position    = 0;
				$entry_found = [];
				if ( isset( $pending[ $key ] ) ) {
					$position    = $pending[ $key ]['position'];
					$entry_found = array_fill_keys( $pending[ $key ]['hooks'], true );
				}

				$completed = $this->scan_single_target(
					$path,
					$max_files,
					self::MAX_FILE_BYTES,
					$deadline,
					$files_scanned,
					$entry_found,
					$call_names,
					$position
				);

				$entry_hooks = array_keys( $entry_found );
				sort( $entry_hooks );
				foreach ( $entry_hooks as $hook ) {
					$found_hooks[ $hook ] = true;
				}

				if ( $completed ) {
					$completed_entries[ $key ] = $entry_hooks;
					unset( $pending[ $key ] );
				} else {
					// Store how far this entry got, so a later request continues from there.
					$pending[ $key ] = [
						'position' => $position,
						'hooks'    => $entry_hooks,
					];
					break;
				}
			}
		}

		// Keep cached keys in canonical $entries order so updating a non-last plugin does not trigger a redundant write on the next read.
		$ordered_entries = [];
		foreach ( $entries as $entry ) {
			$key = $entry['key'];
			if ( isset( $completed_entries[ $key ] ) ) {
				$ordered_entries[ $key ] = $completed_entries[ $key ];
			}
		}
		$completed_entries = $ordered_entries;

		$should_persist = ! $cache_valid
			? ( ! empty( $completed_entries ) || ! empty( $pending ) || empty( $entries ) )
			: ( $completed_entries !== $cached_entries || $pending !== $cached_pending );

		if ( $should_persist ) {
			Admin_Options::update(
				Admin_Option_Category::SCANNED_HOOKS,
				self::OPTION_KEY,
				[
					'version'        => self::CACHE_VERSION,
					'hook_functions' => $wrapper_functions,
					'entries'        => $completed_entries,
					'pending'        => $pending,
				]
			);
		}

		foreach ( $this->collect_active_integration_hooks( $integrations ) as $hook ) {
			$found_hooks[ $hook ] = true;
		}

		$hooks = array_keys( $found_hooks );
		sort( $hooks );
		return $hooks;
	}

	/**
	 * Scan a list of plugin/theme files and directories for allowed literal action hooks.
	 *
	 * @param string[] $paths          Files or directories to scan.
	 * @param int      $max_files      Maximum PHP files to inspect across all paths.
	 * @param int      $max_file_bytes Maximum byte size per PHP file.
	 * @param float    $time_budget    Wall-clock budget in seconds.
	 * @return string[] Sorted unique allowed hook names.
	 */
	public function scan_paths(
		array $paths,
		int $max_files = self::MAX_FILES,
		int $max_file_bytes = self::MAX_FILE_BYTES,
		float $time_budget = self::TIME_BUDGET
	): array {
		$found         = [];
		$files_scanned = 0;
		$deadline      = microtime( true ) + $time_budget;
		$call_names    = $this->build_call_names( $this->collect_wrapper_hook_functions( $this->get_integrations() ) );

		foreach ( $paths as $path ) {
			$position = 0;
			if ( ! $this->scan_single_target( $path, $max_files, $max_file_bytes, $deadline, $files_scanned, $found, $call_names, $position ) ) {
				break;
			}
		}

		$hooks = array_keys( $found );
		sort( $hooks );
		return $hooks;
	}

	/**
	 * Scan one file or directory target and report whether it completed within budget.
	 *
	 * @param string              $path           File or directory path.
	 * @param int                 $max_files      Maximum PHP files to inspect.
	 * @param int                 $max_file_bytes Maximum byte size per PHP file.
	 * @param float               $deadline       Microtime deadline.
	 * @param int                 $files_scanned  Counter incremented per inspected PHP file.
	 * @param array<string, bool> $found          Collected hook map passed by reference.
	 * @param string[]            $call_names     Normalized function names to scan.
	 * @param int                 $position       Files of this target already handled; skipped on entry and advanced per scanned file.
	 * @return bool True when the whole target finished within limits; false when truncated.
	 */
	private function scan_single_target(
		string $path,
		int $max_files,
		int $max_file_bytes,
		float $deadline,
		int &$files_scanned,
		array &$found,
		array $call_names,
		int &$position
	): bool {
		if ( $files_scanned >= $max_files || microtime( true ) >= $deadline ) {
			return false;
		}

		if ( is_file( $path ) ) {
			if ( 'php' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
				$this->collect_from_file( $path, $max_file_bytes, $found, $call_names );
				++$files_scanned;
			}
			return true;
		}

		if ( ! is_dir( $path ) || ! is_readable( $path ) ) {
			return true;
		}

		return $this->scan_directory( $path, $max_files, $max_file_bytes, $deadline, $files_scanned, $found, $call_names, $position );
	}

	/**
	 * Extract allowed literal action names from PHP source code.
	 *
	 * Captures do_action(), do_action_ref_array(), and integration-declared wrapper
	 * calls whose first argument is a single literal string (or array element 0 for wrappers).
	 *
	 * @param string        $contents             Raw PHP file contents.
	 * @param string[]|null $extra_hook_functions Optional wrapper functions overriding integration declarations.
	 * @return string[] Unique allowed hook names found in the source.
	 */
	public function extract_hooks_from_php( string $contents, ?array $extra_hook_functions = null ): array {
		$wrappers = null !== $extra_hook_functions
			? $this->normalize_function_names( $extra_hook_functions )
			: $this->collect_wrapper_hook_functions( $this->get_integrations() );

		return $this->extract_hooks_from_source( $contents, $this->build_call_names( $wrappers ) );
	}

	/**
	 * Check whether an action hook should be suggested.
	 *
	 * @param string $hook Hook name.
	 * @return bool True if allowed.
	 */
	public function is_action_allowed( string $hook ): bool {
		$len = strlen( $hook );

		if ( $len < 2 || $len > 191 ) {
			return false;
		}

		if ( ! preg_match( '/^[a-zA-Z0-9_\-\/]+\z/', $hook ) ) {
			return false;
		}

		if ( in_array( $hook, self::CORE_ACTIONS, true ) ) {
			return false;
		}

		if ( str_starts_with( $hook, 'burst_' ) || str_starts_with( $hook, 'wp_ajax_nopriv_burst_' ) ) {
			return false;
		}

		// Skip admin-only actions while preserving visitor-callable wp_ajax_nopriv_* hooks.
		if (
			str_starts_with( $hook, 'admin_' ) ||
			str_starts_with( $hook, 'load-' ) ||
			( str_starts_with( $hook, 'wp_ajax_' ) && ! str_starts_with( $hook, 'wp_ajax_nopriv_' ) ) ||
			str_starts_with( $hook, 'network_admin_' ) ||
			str_starts_with( $hook, 'user_admin_' ) ||
			str_starts_with( $hook, 'in_admin_' ) ||
			str_starts_with( $hook, '_admin_' ) ||
			str_starts_with( $hook, 'all_admin_' ) ||
			'adminmenu' === $hook ||
			'current_screen' === $hook ||
			str_starts_with( $hook, 'toplevel_page_' )
		) {
			return false;
		}

		if (
			str_starts_with( $hook, 'save_post_' ) ||
			str_starts_with( $hook, 'update_option' ) ||
			str_starts_with( $hook, 'updated_option' ) ||
			str_starts_with( $hook, 'add_option' ) ||
			str_starts_with( $hook, 'added_option' ) ||
			str_starts_with( $hook, 'delete_option' ) ||
			str_starts_with( $hook, 'deleted_option' ) ||
			str_starts_with( $hook, 'pre_update_option_' ) ||
			str_starts_with( $hook, 'update_site_option' ) ||
			str_starts_with( $hook, 'set_transient' ) ||
			str_starts_with( $hook, 'delete_transient' ) ||
			str_starts_with( $hook, 'deleted_transient' ) ||
			str_starts_with( $hook, 'clean_post_cache_' ) ||
			str_starts_with( $hook, 'clean_term_cache_' ) ||
			str_starts_with( $hook, 'registered_post_type_' ) ||
			str_starts_with( $hook, 'registered_taxonomy_' )
		) {
			return false;
		}

		if ( preg_match( '/[_-]\d+\z/', $hook ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Build ordered scan entries (active themes first, then active plugins excluding Burst).
	 *
	 * @return array<int, array{key: string, path: string}> Ordered scan targets.
	 */
	private function get_environment_entries(): array {
		$entries = [];

		$theme          = wp_get_theme();
		$stylesheet     = $theme->get_stylesheet();
		$template       = $theme->get_template();
		$theme_version  = (string) $theme->get( 'Version' );
		$parent         = $theme->parent();
		$parent_version = $parent instanceof \WP_Theme ? (string) $parent->get( 'Version' ) : '';

		$stylesheet_dir = get_stylesheet_directory();
		$template_dir   = get_template_directory();

		$entries[] = [
			'key'  => 'theme:' . $stylesheet . '@' . $theme_version,
			'path' => $stylesheet_dir,
		];
		if ( $template_dir !== $stylesheet_dir ) {
			$entries[] = [
				'key'  => 'theme:' . $template . '@' . $parent_version,
				'path' => $template_dir,
			];
		}

		$active_plugins = $this->get_active_plugin_files();

		foreach ( $active_plugins as $plugin_file ) {
			if ( BURST_PLUGIN === $plugin_file ) {
				continue;
			}

			$main_file   = WP_PLUGIN_DIR . '/' . $plugin_file;
			$version     = $this->read_plugin_version( $main_file );
			$plugin_dir  = dirname( $plugin_file );
			$target_path = '.' !== $plugin_dir ? WP_PLUGIN_DIR . '/' . $plugin_dir : $main_file;

			$entries[] = [
				'key'  => 'plugin:' . $plugin_file . '@' . $version,
				'path' => $target_path,
			];
		}

		return $entries;
	}

	/**
	 * Load integration definitions filtered through burst_integrations.
	 *
	 * @return array<string, array<string, mixed>> Integration map keyed by slug.
	 */
	private function get_integrations(): array {
		$path = defined( 'BURST_PATH' )
			? BURST_PATH . 'includes/Integrations/integrations.php'
			: dirname( __DIR__, 2 ) . '/Integrations/integrations.php';

		if ( ! is_file( $path ) ) {
			return [];
		}

		$integrations = require $path;
		if ( ! is_array( $integrations ) ) {
			return [];
		}

		$filtered = apply_filters( 'burst_integrations', $integrations );
		return is_array( $filtered ) ? $filtered : $integrations;
	}

	/**
	 * Collect sorted unique wrapper function names declared by integrations.
	 *
	 * @param array<string, array<string, mixed>> $integrations Integration definitions.
	 * @return string[] Lowercase wrapper function names excluding core do_action/do_action_ref_array.
	 */
	private function collect_wrapper_hook_functions( array $integrations ): array {
		$wrappers = [];
		foreach ( $integrations as $details ) {
			if ( ! is_array( $details ) || empty( $details['hook_functions'] ) || ! is_array( $details['hook_functions'] ) ) {
				continue;
			}
			foreach ( $details['hook_functions'] as $fn ) {
				if ( is_string( $fn ) && '' !== $fn ) {
					$wrappers[] = $fn;
				}
			}
		}

		return array_values(
			array_diff(
				$this->normalize_function_names( $wrappers ),
				[ 'do_action', 'do_action_ref_array' ]
			)
		);
	}

	/**
	 * Normalize a list of PHP function names to unique sorted lowercase names.
	 *
	 * @param mixed[] $functions Candidate function names.
	 * @return string[] Sorted unique lowercase function names.
	 */
	private function normalize_function_names( array $functions ): array {
		$normalized = [];
		foreach ( $functions as $fn ) {
			if ( ! is_string( $fn ) ) {
				continue;
			}
			$clean = ltrim( strtolower( trim( $fn ) ), '\\' );
			if ( '' !== $clean ) {
				$normalized[ $clean ] = true;
			}
		}
		$names = array_keys( $normalized );
		sort( $names );
		return $names;
	}

	/**
	 * Build the full list of callable hook emitter function names for scanning.
	 *
	 * @param string[] $wrapper_functions Normalized wrapper function names.
	 * @return string[] Core and wrapper function names.
	 */
	private function build_call_names( array $wrapper_functions ): array {
		return array_values(
			array_unique(
				array_merge( [ 'do_action', 'do_action_ref_array' ], $wrapper_functions )
			)
		);
	}

	/**
	 * Collect declared hook-type goals from integrations active on this site.
	 *
	 * @param array<string, array<string, mixed>> $integrations Integration definitions.
	 * @return string[] Allowed hook names declared on active integrations.
	 */
	private function collect_active_integration_hooks( array $integrations ): array {
		$active_plugins = $this->get_active_plugin_files();
		$active_slugs   = [];
		foreach ( $active_plugins as $plugin_file ) {
			$dir = dirname( $plugin_file );
			$raw = '.' !== $dir ? $dir : basename( $plugin_file, '.php' );

			$active_slugs[ strtolower( $raw ) ]                                  = true;
			$active_slugs[ str_replace( [ '-', '_' ], '', strtolower( $raw ) ) ] = true;
		}

		$theme     = wp_get_theme();
		$theme_ids = array_filter(
			[
				strtolower( (string) $theme->get( 'Name' ) ),
				strtolower( (string) $theme->get_stylesheet() ),
				strtolower( (string) $theme->get_template() ),
			],
			static fn( string $id ): bool => '' !== $id
		);

			$hooks = [];
			foreach ( $integrations as $slug => $details ) {
				if ( ! is_array( $details ) || empty( $details['goals'] ) || ! is_array( $details['goals'] ) ) {
					continue;
				}
				if ( ! $this->is_integration_present( (string) $slug, $details, $active_slugs, $theme_ids ) ) {
					continue;
				}

				foreach ( $details['goals'] as $goal ) {
					if ( ! is_array( $goal ) || 'hook' !== ( $goal['type'] ?? '' ) ) {
						continue;
					}
					$hook = $goal['hook'] ?? '';
					if ( is_string( $hook ) && $this->is_action_allowed( $hook ) ) {
						$hooks[] = $hook;
					}
				}
			}

			return array_values( array_unique( $hooks ) );
	}

	/**
	 * Check whether an integration's plugin or theme is active (even when REST optimizer hides runtime symbols).
	 *
	 * @param string               $slug         Integration key.
	 * @param array<string, mixed> $details      Integration configuration.
	 * @param array<string, bool>  $active_slugs Active plugin folder/slug map.
	 * @param string[]             $theme_ids    Active theme identifiers.
	 */
	private function is_integration_present( string $slug, array $details, array $active_slugs, array $theme_ids ): bool {
		$symbol = isset( $details['constant_or_function'] ) ? (string) $details['constant_or_function'] : '';
		if ( '' !== $symbol && ( defined( $symbol ) || function_exists( $symbol ) || class_exists( $symbol ) || in_array( strtolower( $symbol ), $theme_ids, true ) ) ) {
			return true;
		}

		$candidates = [
			strtolower( $slug ),
			str_replace( [ '-', '_' ], '', strtolower( $slug ) ),
		];
		if ( ! empty( $details['wporg_slug'] ) && is_string( $details['wporg_slug'] ) ) {
			$wporg        = strtolower( $details['wporg_slug'] );
			$candidates[] = $wporg;
			$candidates[] = str_replace( [ '-', '_' ], '', $wporg );
		}

		foreach ( $candidates as $candidate ) {
			if ( isset( $active_slugs[ $candidate ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Collect active single-site and network-activated plugin basenames.
	 *
	 * @return string[] Sorted unique plugin basenames.
	 */
	private function get_active_plugin_files(): array {
		// Temporarily unhook the REST API optimizer's active_plugins filter so static scanning
		// sees every genuinely active plugin without re-enabling third-party plugin execution.
		$optimizer_priority = has_filter( 'option_active_plugins', 'burst_exclude_plugins_for_rest_api' );
		if ( is_int( $optimizer_priority ) ) {
			remove_filter( 'option_active_plugins', 'burst_exclude_plugins_for_rest_api', $optimizer_priority );
		}

		try {
			$active = get_option( 'active_plugins', [] );
		} finally {
			if ( is_int( $optimizer_priority ) ) {
				add_filter( 'option_active_plugins', 'burst_exclude_plugins_for_rest_api', $optimizer_priority );
			}
		}

		$active = is_array( $active ) ? $active : [];

		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', [] );
			if ( is_array( $network ) ) {
				$active = array_merge( $active, array_keys( $network ) );
			}
		}

		$active = array_values(
			array_unique(
				array_filter(
					array_map( 'strval', $active ),
					static fn( string $plugin ): bool => '' !== $plugin
				)
			)
		);
		sort( $active );
		return $active;
	}

	/**
	 * Read the declared Version header of a plugin main file.
	 *
	 * @param string $main_file Absolute path to plugin main PHP file.
	 * @return string Version header value or empty string.
	 */
	private function read_plugin_version( string $main_file ): string {
		if ( ! is_file( $main_file ) || ! is_readable( $main_file ) ) {
			return '';
		}

		$headers = get_file_data( $main_file, [ 'Version' => 'Version' ] );
		return isset( $headers['Version'] ) ? (string) $headers['Version'] : '';
	}

	/**
	 * Recursively scan a directory of PHP files within configured limits.
	 *
	 * @param string              $directory      Root directory to traverse.
	 * @param int                 $max_files      Maximum PHP files to inspect.
	 * @param int                 $max_file_bytes Maximum byte size per PHP file.
	 * @param float               $deadline       Microtime deadline.
	 * @param int                 $files_scanned  Counter incremented per inspected PHP file.
	 * @param array<string, bool> $found          Collected hook map passed by reference.
	 * @param string[]            $call_names     Normalized function names to scan.
	 * @param int                 $position       PHP files of this directory already handled in an earlier pass. They are
	 *                                            skipped without reading; the value is advanced for every file scanned now.
	 * @return bool True when traversal finished without hitting file or time caps.
	 */
	private function scan_directory(
		string $directory,
		int $max_files,
		int $max_file_bytes,
		float $deadline,
		int &$files_scanned,
		array &$found,
		array $call_names,
		int &$position
	): bool {
		try {
			$dir_iterator = new \RecursiveDirectoryIterator(
				$directory,
				\FilesystemIterator::SKIP_DOTS
			);

			$filter_iterator = new \RecursiveCallbackFilterIterator(
				$dir_iterator,
				static function ( \SplFileInfo $current ): bool {
					if ( $current->isLink() ) {
						return false;
					}
					if ( $current->isDir() ) {
						return ! in_array( strtolower( $current->getFilename() ), self::EXCLUDED_DIRS, true );
					}
					return 'php' === strtolower( $current->getExtension() );
				}
			);

			$iterator = new \RecursiveIteratorIterator(
				$filter_iterator,
				\RecursiveIteratorIterator::SELF_FIRST,
				\RecursiveIteratorIterator::CATCH_GET_CHILD
			);

			$index = 0;
			foreach ( $iterator as $file ) {
				if ( ! $file instanceof \SplFileInfo || ! $file->isFile() ) {
					continue;
				}

				// Skip files an earlier pass already scanned; the iterator order is stable for an unchanged directory.
				if ( $index++ < $position ) {
					continue;
				}

				if ( $files_scanned >= $max_files || microtime( true ) >= $deadline ) {
					return false;
				}

				$this->collect_from_file( $file->getPathname(), $max_file_bytes, $found, $call_names );
				++$files_scanned;
				++$position;
			}
		} catch ( \UnexpectedValueException $e ) {
			return true;
		}

		return true;
	}

	/**
	 * Read a single PHP file if within limits and collect allowed hook names.
	 *
	 * @param string              $path           Absolute PHP file path.
	 * @param int                 $max_file_bytes Maximum file size in bytes.
	 * @param array<string, bool> $found          Collected hook map passed by reference.
	 * @param string[]            $call_names     Normalized function names to scan.
	 */
	private function collect_from_file( string $path, int $max_file_bytes, array &$found, array $call_names ): void {
		if ( ! is_readable( $path ) ) {
			return;
		}

		$size = filesize( $path );
		if ( false === $size || $size > $max_file_bytes ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local PHP source files for static analysis; WP_Filesystem adds unneeded overhead.
		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			return;
		}

		foreach ( $this->extract_hooks_from_source( $contents, $call_names ) as $hook ) {
			$found[ $hook ] = true;
		}
	}

	/**
	 * Check whether raw PHP source contains any of the target call names before tokenizing.
	 *
	 * @param string   $contents   Raw PHP file contents.
	 * @param string[] $call_names Normalized function names.
	 */
	private function contains_any_call_name( string $contents, array $call_names ): bool {
		foreach ( $call_names as $call_name ) {
			if ( false !== stripos( $contents, $call_name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Extract allowed literal action names from PHP source using a precomputed call list.
	 *
	 * @param string   $contents   Raw PHP file contents.
	 * @param string[] $call_names Normalized hook emitter function names.
	 * @return string[] Unique allowed hook names.
	 */
	private function extract_hooks_from_source( string $contents, array $call_names ): array {
		// Reject binary blobs (e.g. encoded files with NUL bytes) and files with no target call token.
		if ( false !== strpos( $contents, "\0" ) || ! $this->contains_any_call_name( $contents, $call_names ) ) {
			return [];
		}

		$tokens     = token_get_all( $contents );
		$count      = count( $tokens );
		$found      = [];
		$prev_token = null;

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( ! is_array( $token ) ) {
				$prev_token = $token;
				continue;
			}

			$token_id   = $token[0];
			$token_text = $token[1];

			if ( $this->is_ignorable_token( $token_id ) ) {
				continue;
			}

			$matched_call = $this->matched_hook_call_name( $token_id, $token_text, $prev_token, $call_names );
			if ( null !== $matched_call ) {
				$allow_array = ! in_array( $matched_call, [ 'do_action', 'do_action_ref_array' ], true );
				$hook        = $this->read_first_literal_argument( $tokens, $count, $i + 1, $allow_array );
				if ( null !== $hook && $this->is_action_allowed( $hook ) ) {
					$found[ $hook ] = true;
				}
			}

			$prev_token = $token;
		}

		return array_keys( $found );
	}

	/**
	 * Check whether a PHP token is whitespace or a comment.
	 *
	 * @param int $token_id PHP parser token ID.
	 */
	private function is_ignorable_token( int $token_id ): bool {
		return in_array( $token_id, [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true );
	}

	/**
	 * Match a global do_action/do_action_ref_array or integration wrapper call token.
	 *
	 * @param int                               $token_id   PHP parser token ID.
	 * @param string                            $token_text Token lexeme.
	 * @param array{int,string,int}|string|null $prev_token Previous significant token.
	 * @param string[]                          $call_names Normalized target function names.
	 * @return string|null Matched lowercase function name, or null.
	 */
	private function matched_hook_call_name( int $token_id, string $token_text, array|string|null $prev_token, array $call_names ): ?string {
		$lower = strtolower( $token_text );

		if ( T_NAME_FULLY_QUALIFIED === $token_id ) {
			$unqualified = ltrim( $lower, '\\' );
			return in_array( $unqualified, $call_names, true ) ? $unqualified : null;
		}

		if ( T_STRING !== $token_id || ! in_array( $lower, $call_names, true ) ) {
			return null;
		}

		if ( ! is_array( $prev_token ) ) {
			return $lower;
		}

		$disallowed_prev = [
			T_FUNCTION,
			T_OBJECT_OPERATOR,
			T_DOUBLE_COLON,
			T_NS_SEPARATOR,
			T_NEW,
			T_CLASS,
			T_INTERFACE,
			T_TRAIT,
			T_CONST,
		];
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$disallowed_prev[] = T_NULLSAFE_OBJECT_OPERATOR;
		}
		if ( defined( 'T_ENUM' ) ) {
			$disallowed_prev[] = T_ENUM;
		}

		return in_array( $prev_token[0], $disallowed_prev, true ) ? null : $lower;
	}

	/**
	 * Read the first argument of a function call if it is a single literal string (or array element 0 for wrappers).
	 *
	 * @param array<int, array{int,string,int}|string> $tokens      Token list from token_get_all().
	 * @param int                                      $count       Total token count.
	 * @param int                                      $index       Index immediately after the function name token.
	 * @param bool                                     $allow_array Also read the first element of array( 'hook', ... ) / [ 'hook', ... ].
	 * @return string|null Unquoted hook name or null when not a literal call.
	 */
	private function read_first_literal_argument( array $tokens, int $count, int $index, bool $allow_array = false ): ?string {
		$open = $this->next_significant_token( $tokens, $count, $index );
		if ( null === $open || '(' !== $open['token'] ) {
			return null;
		}

		$first_arg = $this->next_significant_token( $tokens, $count, $open['next_index'] );
		if ( null === $first_arg ) {
			return null;
		}

		if ( is_array( $first_arg['token'] ) && T_CONSTANT_ENCAPSED_STRING === $first_arg['token'][0] ) {
			$after_arg = $this->next_significant_token( $tokens, $count, $first_arg['next_index'] );
			if ( null === $after_arg || ! in_array( $after_arg['token'], [ ',', ')' ], true ) ) {
				return null;
			}
			return $this->unquote_string_token( $first_arg['token'][1] );
		}

		if ( ! $allow_array ) {
			return null;
		}

		return $this->read_first_array_literal_element( $tokens, $count, $first_arg );
	}

	/**
	 * Read the first literal string element of `[ 'hook', ... ]` or `array( 'hook', ... )`.
	 *
	 * @param array<int, array{int,string,int}|string>                    $tokens    Token list.
	 * @param int                                                         $count     Total token count.
	 * @param array{token: array{int,string,int}|string, next_index: int} $first_arg First token after call '('.
	 */
	private function read_first_array_literal_element( array $tokens, int $count, array $first_arg ): ?string {
		$after_open_index = null;
		$closing_token    = '';

		if ( '[' === $first_arg['token'] ) {
			$after_open_index = $first_arg['next_index'];
			$closing_token    = ']';
		} elseif ( is_array( $first_arg['token'] ) && T_ARRAY === $first_arg['token'][0] ) {
			$array_open = $this->next_significant_token( $tokens, $count, $first_arg['next_index'] );
			if ( null === $array_open || '(' !== $array_open['token'] ) {
				return null;
			}
			$after_open_index = $array_open['next_index'];
			$closing_token    = ')';
		} else {
			return null;
		}

		$first_elem = $this->next_significant_token( $tokens, $count, $after_open_index );
		if ( null === $first_elem || ! is_array( $first_elem['token'] ) || T_CONSTANT_ENCAPSED_STRING !== $first_elem['token'][0] ) {
			return null;
		}

		$after_elem = $this->next_significant_token( $tokens, $count, $first_elem['next_index'] );
		if ( null === $after_elem || ! in_array( $after_elem['token'], [ ',', $closing_token ], true ) ) {
			return null;
		}

		return $this->unquote_string_token( $first_elem['token'][1] );
	}

	/**
	 * Return the next non-whitespace, non-comment token starting at a given index.
	 *
	 * @param array<int, array{int,string,int}|string> $tokens Token list.
	 * @param int                                      $count  Token count.
	 * @param int                                      $index  Starting index.
	 * @return array{token: array{int,string,int}|string, next_index: int}|null Token entry or null at EOF.
	 */
	private function next_significant_token( array $tokens, int $count, int $index ): ?array {
		for ( $i = $index; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( is_array( $token ) && $this->is_ignorable_token( $token[0] ) ) {
				continue;
			}
			return [
				'token'      => $token,
				'next_index' => $i + 1,
			];
		}
		return null;
	}

	/**
	 * Unquote a PHP T_CONSTANT_ENCAPSED_STRING lexeme into its string value.
	 *
	 * @param string $lexeme Raw token text including quotes.
	 */
	private function unquote_string_token( string $lexeme ): ?string {
		$len = strlen( $lexeme );
		if ( $len < 2 ) {
			return null;
		}

		$quote = $lexeme[0];
		if ( $lexeme[ $len - 1 ] !== $quote ) {
			return null;
		}

		$inner = substr( $lexeme, 1, -1 );
		if ( "'" === $quote ) {
			return str_replace( [ '\\\\', "\\'" ], [ '\\', "'" ], $inner );
		}
		if ( '"' === $quote ) {
			return stripcslashes( $inner );
		}

		return null;
	}

	/**
	 * Validate the stored progress of unfinished entries.
	 *
	 * @param array<mixed> $raw Stored pending progress from the cached option, keyed by entry key.
	 * @return array<string, array{position: int, hooks: string[]}> Well-formed progress per entry key; malformed items are dropped.
	 */
	private function normalize_pending( array $raw ): array {
		$pending = [];
		foreach ( $raw as $key => $item ) {
			if ( ! is_string( $key ) || ! is_array( $item ) || ! is_int( $item['position'] ?? null ) || ! is_array( $item['hooks'] ?? null ) ) {
				continue;
			}
			$pending[ $key ] = [
				'position' => max( 0, $item['position'] ),
				'hooks'    => $this->normalize_hooks( $item['hooks'] ),
			];
		}
		return $pending;
	}

	/**
	 * Normalize a cached list of hook names into sorted unique allowed strings.
	 *
	 * @param mixed[] $raw_hooks Cached hook array entries.
	 * @return string[] Normalized sorted unique hook names.
	 */
	private function normalize_hooks( array $raw_hooks ): array {
		$normalized = [];
		foreach ( $raw_hooks as $hook ) {
			if ( is_string( $hook ) && '' !== $hook ) {
				$normalized[ $hook ] = true;
			}
		}
		$hooks = array_keys( $normalized );
		sort( $hooks );
		return $hooks;
	}
}
