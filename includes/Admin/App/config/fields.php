<?php

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;

defined( 'ABSPATH' ) || die();
/**
 * Burst Statistics Settings Configuration
 *
 * This file defines all available settings for the Burst Statistics plugin.
 * Each setting is represented as an array with various configuration options.
 *
 * Available Field Properties:
 * ---------------------------
 *
 * @property string $id                 Unique identifier for the setting
 * @property string $menu_id            Menu/tab where the setting appears (e.g., 'general', 'features', 'advanced', 'data')
 * @property string $group_id           Group within the menu where the setting belongs
 * @property string $type               Input type: 'checkbox', 'radio', 'select', 'number', 'text', 'button', 'hidden',
 *                                      'email_reports', 'image_picker', 'ip_blocklist', 'restore_archives', 'checkbox_group',
 *                                      'alert_channels', 'email_list'
 * @property string $label              Display label for the setting
 * @property string|array $context      Help text or contextual information
 *                                      - string: Simple help text
 *                                      - array: ['text' => '...', 'url' => '...'] for text with documentation link
 * @property bool|array $disabled       Whether the field is disabled
 *                                      - bool: true/false
 *                                      - array: Disabled for specific option values (used with select/radio)
 * @property mixed $default             Default value for the setting
 * @property bool|null $visible         Static visibility, resolved server-side from the saved option (unlike the live
 *                                      react_conditions), so it only changes after a save + refetch. Defaults to true
 *                                      (wp_parse_args in Fields/class-fields.php); the UI hides the field only when it
 *                                      is exactly false. The field stays registered in the form, so hiding it never
 *                                      marks unsaved changes. Used by Search Console 'gsc_connect' to reveal the
 *                                      connect UI only once the enable toggle is saved on.
 * @property array|null $options        Available options for select/radio/checkbox_group types
 *                                      - array: key-value pairs or nested arrays with 'label', 'context', 'recommended' properties
 *                                      - string: Function name to call (e.g., 'get_user_roles()')
 * @property array|null $pro            Pro feature configuration
 *                                      - 'url': Link to upgrade/pricing page
 *                                      - 'disabled': Whether pro features are disabled
 *                                      - 'feature': On a radio option, the license feature its Pro badge
 *                                        checks (see isLicenseValidFor() in useLicenseData.ts), e.g. 'slack'
 * @property array|null $notice         Notice/help box displayed with the setting
 *                                      - 'label': Notice type (e.g., 'default')
 *                                      - 'title': Notice title
 *                                      - 'description': Notice description
 *                                      - 'url': Documentation link
 * @property array|null $react_conditions Conditional visibility/state rules based on other field values
 *                                      - Key-value pairs where key is the field ID to watch
 *                                      - Value can be:
 *                                        * bool: true/false for checkbox fields
 *                                        * string: Specific value to match
 *                                        * array: Multiple acceptable values
 *                                      - Special 'action' key determines behavior:
 *                                        * 'action' => 'disable': Field becomes disabled when conditions are NOT met
 *                                        * No action or other value: Field is hidden when conditions are NOT met (default)
 * @property array|null $recommended_conditions Conditions under which the field is marked as recommended.
 *                                      Evaluated reactively in the UI — the RecommendBadge appears as soon as
 *                                      the watched field changes, before saving.
 *                                      - Key-value pairs where key is the field ID to watch
 *                                      - Value can be:
 *                                        * bool: true/false for checkbox fields
 *                                        * string: Specific value to match
 *                                        * array: Multiple acceptable values
 *                                      - When ALL conditions are met, recommended is set to true
 * @property bool|null $recommended     Whether this option is recommended (used in radio/select options)
 * @property string|null $action        Action identifier for button types (e.g., 'send_email_report', 'reset')
 * @property string|null $button_text   Text displayed on button elements
 * @property string|null $warnTitle     Warning dialog title (for dangerous actions)
 * @property string|null $warnContent   Warning dialog content
 * @property string|null $warnType      Warning type: 'info', 'warning', 'danger'
 * @property int|null $min              Minimum value for number inputs
 * @property array|null $context_empty  Context shown instead of 'context' while the field is empty (slack_webhook)
 *                                      - array: ['text' => '...', 'url' => '...', 'link_text' => '...']
 * @property array|null $required_when  For 'email_list': require at least one address while a channel is switched on
 *                                      in an 'alert_channels' field
 *                                      - 'field': ID of the alert_channels field to watch
 *                                      - 'channel': Channel that needs the addresses (e.g. 'email')
 *                                      - 'rows': The alert rows of that field, to skip Pro rows without a license
 *                                      - 'message': Error shown when the list is empty
 * @property array|null $validation_deps Field IDs to validate again when this field changes
 *
 * React Conditions Examples:
 * --------------------------
 *
 * 1. Hide field when checkbox is not checked:
 *    'react_conditions' => [
 *        'combine_vars_and_script' => true,
 *    ]
 *
 * 2. Disable field when checkbox is not checked (field remains visible but inactive):
 *    'react_conditions' => [
 *        'combine_vars_and_script' => true,
 *        'action' => 'disable',
 *    ]
 *
 * 3. Show field only when select has specific values:
 *    'react_conditions' => [
 *        'archive_data' => ['archive', 'delete'],
 *    ]
 *
 * 4. Multiple conditions (all must be met):
 *    'react_conditions' => [
 *        'enable_feature' => true,
 *        'mode' => 'advanced',
 *        'action' => 'disable',
 *    ]
 *
 * Note: When 'action' => 'disable' is set, the field will be visible but disabled when conditions are NOT met.
 *       Without the action property, the field will be completely hidden when conditions are NOT met.
 *
 * Recommended Conditions Examples:
 * ---------------------------------
 *
 * 1. Show recommended badge when a related checkbox is enabled:
 *    'recommended_conditions' => [
 *        'enable_cookieless_tracking' => true,
 *    ]
 *
 * 2. Show recommended badge when a select has a specific value:
 *    'recommended_conditions' => [
 *        'archive_data' => 'archive',
 *    ]
 *
 * Note: All conditions must be met simultaneously for the badge to appear.
 *       The badge is reactive and appears before the user saves the settings.
 */

// Alert rows for Settings › Notifications › Alerts. The notification type each row
// controls is mapped in Admin\Notifications\Alert_Preferences::ROWS.
$burst_alert_rows = [
	'tracking_health' => [
		'label'   => __( 'Tracking stopped working', 'burst-statistics' ),
		'context' => __( 'Yesterday recorded far fewer hits than usual. Sent at most once a week.', 'burst-statistics' ),
		'pro'     => false,
	],
	'traffic_spike'   => [
		'label'   => __( 'Traffic spike', 'burst-statistics' ),
		'context' => __( 'At least twice as many visitors as usual for that weekday.', 'burst-statistics' ),
		'pro'     => true,
	],
	'traffic_drop'    => [
		'label'   => __( 'Traffic drop', 'burst-statistics' ),
		// translators: %d is a percentage, e.g. 40. The %% after it is a literal percent sign.
		'context' => sprintf( __( 'Fewer than %d%% of your usual visitors for that weekday.', 'burst-statistics' ), 40 ),
		'pro'     => true,
	],
];

return [
	[
		'id'                     => 'enable_turbo_mode',
		'menu_id'                => 'general',
		'group_id'               => 'general',
		'type'                   => 'checkbox',
		'label'                  => __( 'Enable Turbo mode', 'burst-statistics' ),
		'context'                => [
			'text' => __( 'Load the tracking script later for better pagespeed, could cause visitors who leave quickly to be missed.', 'burst-statistics' ),
			'url'  => 'definition/turbo-mode/',
		],
		'disabled'               => false,
		'default'                => false,
		'recommended_conditions' => [
			'privacy_level' => [ 'private_mode', 'fingerprint' ],
		],
	],
	[
		'id'       => 'essentials_mode',
		'menu_id'  => 'general',
		'group_id' => 'general',
		'type'     => 'checkbox',
		'label'    => __( 'Essentials mode', 'burst-statistics' ),
		'context'  => __( 'Load a minimal tracking script without scroll depth, goals and CO₂ measurement, and hide the Goals page. Smallest possible footprint.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'privacy_level',
		'menu_id'  => 'general',
		'group_id' => 'privacy',
		'type'     => 'radio',
		'label'    => __( 'How Burst recognizes visitors', 'burst-statistics' ),
		'context'  => __( 'Stronger privacy means less accurate returning-visitor data', 'burst-statistics' ),
		'disabled' => false,
		'default'  => 'cookie',
		'options'  => [
			'private_mode' => [
				'label'       => __( 'Cookieless', 'burst-statistics' ),
				'icon'        => 'shield',
				'returning'   => __( 'Not recognized across days or sessions', 'burst-statistics' ),
				'description' => __( 'Anonymous daily hash. No cookie, no fingerprint.', 'burst-statistics' ),
				'meter'       => 3,
				'level'       => __( 'Strongest', 'burst-statistics' ),
			],
			'fingerprint'  => [
				'label'       => __( 'Cookieless fingerprint', 'burst-statistics' ),
				'icon'        => 'fingerprint',
				'returning'   => __( 'Recognized across days, no cookie stored', 'burst-statistics' ),
				'description' => __( 'Recognizes devices from browser and device info.', 'burst-statistics' ),
				'meter'       => 2,
				'level'       => __( 'Strong', 'burst-statistics' ),
			],
			'cookie'       => [
				'label'       => __( 'Cookie', 'burst-statistics' ),
				'icon'        => 'cookie',
				'returning'   => __( 'Recognized across days', 'burst-statistics' ),
				'description' => __( 'First-party cookie stores an anonymous ID.', 'burst-statistics' ),
				'meter'       => 2,
				'level'       => __( 'Strong', 'burst-statistics' ),
			],
		],
	],
	[
		'id'       => 'enable_do_not_track',
		'menu_id'  => 'general',
		'group_id' => 'privacy',
		'type'     => 'checkbox',
		// The id keeps its old name so existing settings carry over. The setting
		// also honors the older Do Not Track signal, which browsers no longer send
		// by default, so the label names Global Privacy Control only.
		'label'    => __( 'Honor Global Privacy Control', 'burst-statistics' ),
		'context'  => __( 'Stop tracking visitors whose browser sends a Global Privacy Control or Do Not Track signal.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'track_external_links',
		'menu_id'  => 'features',
		'group_id' => 'features',
		'type'     => 'checkbox',
		'label'    => __( 'Track external link clicks', 'burst-statistics' ),
		'context'  => __( 'Record outgoing link clicks so you can analyze which external destinations are most used.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => false,
		'pro'      => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
	],
	[
		'id'       => 'enable_custom_events',
		'menu_id'  => 'features',
		'group_id' => 'features',
		'type'     => 'checkbox',
		'label'    => __( 'Track custom events', 'burst-statistics' ),
		'context'  => __( 'Record events your site sends with burst.event() or the burst_event action.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'               => 'track_gtag_events',
		'menu_id'          => 'features',
		'group_id'         => 'features',
		'type'             => 'checkbox',
		'label'            => __( 'Track Google Analytics / Google Tag Manager events', 'burst-statistics' ),
		'context'          => __( 'Automatically capture events already sent to dataLayer/gtag (e.g. by other plugins) as Burst custom events.', 'burst-statistics' ),
		'disabled'         => false,
		'default'          => false,
		'pro'              => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
		'react_conditions' => [
			'enable_custom_events' => true,
		],
	],
	[
		'id'               => 'track_gtag_custom_parameters',
		'menu_id'          => 'features',
		'group_id'         => 'features',
		'type'             => 'checkbox',
		'label'            => __( 'Store your own Google Analytics / Tag Manager parameters', 'burst-statistics' ),
		'context'          => __( 'By default only standard Google Analytics parameters are stored as event properties. Enable this to also store custom parameters your site or plugins send.', 'burst-statistics' ),
		'disabled'         => false,
		'default'          => false,
		'pro'              => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
		'react_conditions' => [
			'enable_custom_events' => true,
			'track_gtag_events'    => true,
		],
	],
	[
		'id'               => 'track_downloads',
		'menu_id'          => 'features',
		'group_id'         => 'features',
		'type'             => 'checkbox',
		'label'            => __( 'Track file downloads', 'burst-statistics' ),
		'context'          => __( 'Automatically capture clicks on files as file_download custom events.', 'burst-statistics' ),
		'disabled'         => false,
		'default'          => false,
		'pro'              => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
		'react_conditions' => [
			'enable_custom_events' => true,
		],
	],
	[
		'id'       => 'enable_shortcodes',
		'menu_id'  => 'features',
		'group_id' => 'features',
		'type'     => 'checkbox',
		'label'    => __( 'Enable shortcodes', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Enable statistics shortcodes for use on your website.', 'burst-statistics' ),
			'url'  => 'burst-statistics-shortcodes/',
		],
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'plugin_update_suggestions',
		'menu_id'  => 'features',
		'group_id' => 'smart_update_timing',
		'type'     => 'checkbox',
		'label'    => __( 'Show recommended update time in plugin overview', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Shows the quietest moment to update plugins on the Plugins page, based on your traffic.', 'burst-statistics' ),
			'url'  => 'update-plugins-when-traffic-is-low/',
		],
		'disabled' => false,
		'default'  => true,
	],
	[
		'id'       => 'plugin_update_scheduling',
		'menu_id'  => 'features',
		'group_id' => 'smart_update_timing',
		'type'     => 'checkbox',
		'label'    => __( 'Schedule auto-updates during quiet traffic periods', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Only reschedules plugin updates that already have WordPress auto-updates enabled, to run during your quietest traffic period.', 'burst-statistics' ),
			'url'  => 'update-plugins-when-traffic-is-low/',
		],
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'user_role_blocklist',
		'menu_id'  => 'advanced',
		'group_id' => 'tracking',
		'type'     => 'checkbox_group',
		'label'    => __( 'Exclude user roles from being tracked', 'burst-statistics' ),
		'notice'   => [
			'label'       => 'default',
			'title'       => __( 'Excluding visitors', 'burst-statistics' ),
			'description' => __( 'You can exclude visitors by user role and IP address. This will affect new data only.', 'burst-statistics' ),
			'url'         => 'exclude-ip-addresses-from-burst-statistics/',
		],
		'disabled' => false,
		'default'  => false,
		'options'  => 'get_user_roles()',
	],
	[
		'id'          => 'ip_blocklist',
		'menu_id'     => 'advanced',
		'group_id'    => 'tracking',
		'type'        => 'ip_blocklist',
		'label'       => __( 'Exclude IP addresses from being tracked', 'burst-statistics' ),
		'context'     => __( 'Enter one IP address per line', 'burst-statistics' ),
		'recommended' => true,
		'disabled'    => false,
		'default'     => '',
	],
	[
		'id'                  => 'spam_blocking_presets',
		'menu_id'             => 'advanced',
		'group_id'            => 'tracking',
		'type'                => 'checkbox_group',
		'label'               => __( 'Browser and bot blocking presets', 'burst-statistics' ),
		'context'             => __( 'Presets stay off by default so legitimate visitors are never excluded automatically. Only affects new hits.', 'burst-statistics' ),
		'disabled'            => false,
		'default'             => [],
		'options'             => \Burst\Frontend\Tracking\Spam_Block_Presets::get_field_options(),
		'option_descriptions' => \Burst\Frontend\Tracking\Spam_Block_Presets::get_option_descriptions(),
	],
	[
		'id'       => 'custom_block_rules',
		'menu_id'  => 'advanced',
		'group_id' => 'tracking',
		'type'     => 'textarea',
		'label'    => __( 'Exclude requests with specific text in the URL, referrer or user agent', 'burst-statistics' ),
		'context'  => __( 'Enter one rule or regex pattern per line.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => '',
		'notice'   => [
			'label'       => 'default',
			'title'       => __( 'Using custom block rules', 'burst-statistics' ),
			'description' => __( 'The hit will be blocked if this string is found in the referrer, user agent, or URL. You can also use regex patterns, e.g. /facebook(externalhit|bot|crawler|preview)/i', 'burst-statistics' ),
		],
	],
	[
		'id'       => 'update_to_city_geo_database_time',
		'menu_id'  => 'advanced',
		'group_id' => 'data_collection',
		'type'     => 'hidden',
		'label'    => '',
		'disabled' => false,
		'default'  => 1751328000,
	],
	[
		// Timestamp from which country data is available, shown in the world map
		// notice. Set only on upgrade from an existing install (default 0 hides the
		// notice on fresh installs).
		'id'       => 'country_geo_database_available_time',
		'menu_id'  => 'advanced',
		'group_id' => 'data_collection',
		'type'     => 'hidden',
		'label'    => '',
		'disabled' => false,
		'default'  => 0,
	],
	[
		'id'       => 'filtering_by_domain',
		'menu_id'  => 'advanced',
		'group_id' => 'data_collection',
		'type'     => (bool) get_option( 'burst_is_multi_domain' ) ? 'checkbox' : 'hidden',
		'label'    => __( 'Enable filtering by domain', 'burst-statistics' ),
		'context'  => __( 'If you use multiple domains on your website, you can enable this to start storing the domain, so you can filter your data by domain.', 'burst-statistics' ),
		'disabled' => true,
		'default'  => false,
		'pro'      => [
			'url'      => 'filtering-by-domain',
			'tier'     => 'all',
			'disabled' => false,
		],
	],
	[
		'id'       => 'track_url_change',
		'menu_id'  => 'advanced',
		'group_id' => 'data_collection',
		'type'     => 'checkbox',
		'label'    => __( 'Track URL changes as separate pageviews', 'burst-statistics' ),
		'context'  => __( 'URL changes such as parameters or fragments will be tracked as separate pageviews. Useful for single-page applications or dynamic websites.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'track_search',
		'menu_id'  => 'advanced',
		'group_id' => 'data_collection',
		'type'     => 'checkbox',
		'label'    => __( 'Track WordPress search', 'burst-statistics' ),
		'context'  => __( 'Stores the search term and number of results with the pageview.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => true,
	],
	[
		'id'       => 'block_editor_goal_panel',
		'menu_id'  => 'advanced',
		'group_id' => 'data_collection',
		'type'     => 'radio',
		'label'    => __( 'Show the goal panel in the block editor', 'burst-statistics' ),
		'context'  => __( 'Blocks that already have a goal always keep the panel.', 'burst-statistics' ),
		'help'     => __( 'Click goals only work on buttons, images and links. View goals work on any block, such as a heading or a paragraph.', 'burst-statistics' ),
		'options'  => [
			'clickable' => [
				'label'       => __( 'Clickable blocks', 'burst-statistics' ),
				'icon'        => 'mouse-pointer-click',
				'description' => __( 'Show the panel on buttons, images and links to track clicks.', 'burst-statistics' ),
			],
			'all'       => [
				'label'       => __( 'All blocks', 'burst-statistics' ),
				'icon'        => 'layout-grid',
				'description' => __( 'Show the panel on every block, so you can also track views.', 'burst-statistics' ),
			],
		],
		'disabled' => false,
		'default'  => 'all',
	],
	[
		'id'       => 'high_traffic_mode',
		'menu_id'  => 'advanced',
		'group_id' => 'scripts',
		'type'     => 'checkbox',
		'label'    => __( 'High-traffic buffer mode', 'burst-statistics' ),
		'context'  => \Burst\Frontend\Tracking\High_Traffic_Buffer::get_settings_context(),
		'disabled' => \Burst\Frontend\Tracking\High_Traffic_Buffer::is_settings_disabled(),
		'default'  => false,
	],
	[
		'id'       => 'combine_vars_and_script',
		'menu_id'  => 'advanced',
		'group_id' => 'scripts',
		'type'     => 'checkbox',
		'label'    => __( 'Merge tracking settings and script', 'burst-statistics' ),
		'context'  => __( 'Boost site speed by merging the Burst settings into the Burst script.', 'burst-statistics' ) .
			' ' . ( (bool) Admin_Options::get( Admin_Option_Category::CORE, 'js_write_error', false ) ? __( 'This option is only available when the WordPress can write to the uploads directory. Please ensure that the WordPress installation has write permissions to "wp-content/uploads/burst/".', 'burst-statistics' ) : '' ),
		'disabled' => Admin_Options::get( Admin_Option_Category::CORE, 'js_write_error', false ),
		'default'  => false,
	],
	[
		'id'               => 'ghost_mode',
		'menu_id'          => 'advanced',
		'group_id'         => 'scripts',
		'type'             => 'checkbox',
		'label'            => __( 'Enable ghost mode', 'burst-statistics' ),
		'context'          => [
			'text' => __( 'Available when "Merge tracking settings and script" is activated. If you enable this, the javascript filename does not include "burst", making it less obvious.', 'burst-statistics' ),
		],
		'react_conditions' => [
			'combine_vars_and_script' => true,
			'action'                  => 'disable',
		],
		'disabled'         => false,
		'default'          => false,
	],
	[
		'id'       => 'enable_abilities_api',
		'menu_id'  => 'integrations',
		'group_id' => 'ai',
		'type'     => function_exists( 'wp_register_ability' ) ? 'checkbox' : 'hidden',
		'label'    => __( 'Enable Abilities API (for AI agents and automation)', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Allow trusted AI agents and automation tools to read Burst statistics via WordPress abilities.', 'burst-statistics' ),
			'url'  => 'abilities-api',
		],
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'ai_opportunities',
		'menu_id'  => 'integrations',
		'group_id' => 'ai',
		// Always shown: a task offers this setting on every site, and the no-provider task asks for a provider, so the user must be able to switch it off here.
		'type'     => 'checkbox',
		'label'    => __( 'Weekly AI improvement suggestions', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Once a week, send traffic totals, your most visited public pages and referring domains from the last 30 days to your connected AI provider, and show its suggestions under Opportunities on the Overview.', 'burst-statistics' ),
		],
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'enable_mainwp_integration',
		'menu_id'  => 'advanced',
		'group_id' => 'scripts',
		'type'     => file_exists( WP_PLUGIN_DIR . '/mainwp-child/mainwp-child.php' ) ? 'checkbox' : 'hidden',
		'label'    => __( 'Enable MainWP dashboard integration', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Allow the MainWP dashboard to display Burst statistics from child sites. Disable this to completely prevent MainWP integration.', 'burst-statistics' ),
			'url'  => 'guides/manage-burst-statistics-across-all-your-sites-with-mainwp/',
		],
		'disabled' => false,
		'default'  => false,
	],

	[
		'id'          => 'export_settings',
		'menu_id'     => 'data',
		'group_id'    => 'import_export_settings',
		'type'        => 'export_settings',
		'button_text' => __( 'Download settings file', 'burst-statistics' ),
		'label'       => __( 'Export settings', 'burst-statistics' ),
		'context'     => __( 'Download a file containing your current settings. Use this for migrating or copying settings to another website.', 'burst-statistics' ),
		'disabled'    => false,
		'default'     => false,
	],
	[
		'id'       => 'import_settings',
		'menu_id'  => 'data',
		'group_id' => 'import_export_settings',
		'type'     => 'upload',
		'label'    => __( 'Import settings', 'burst-statistics' ),
		'context'  => __( 'Upload a previously exported settings file to overwrite your current settings.', 'burst-statistics' ),
		'disabled' => true,
		'default'  => false,
		'pro'      => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
	],
	[
		'id'       => 'archive_data',
		'menu_id'  => 'data',
		'group_id' => 'data_archiving',
		'options'  => [

			'none'    => __( 'Don\'t manage', 'burst-statistics' ),
			'archive' => __( 'Automatically Archive', 'burst-statistics' ),
			'delete'  => __( 'Automatically Delete', 'burst-statistics' ),
		],
		'pro'      => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
		'notice'   => [
			'label'       => 'default',
			'title'       => __( 'Why should I manage old data?', 'burst-statistics' ),
			'description' => __( 'Managing old data can optimize storage and improve site performance. Choose to archive or delete based on your needs.', 'burst-statistics' ),
			'url'         => 'do-I-need-to-archive-my-data/',
		],
		'disabled' => [ 'archive' ],
		'type'     => 'select',
		'label'    => __( 'Choose how to manage old statistics', 'burst-statistics' ),
		// translators: %s is the current size of the database used by Burst, e.g. "10 MB".
		'context'  => strlen( (string) Admin_Options::get( Admin_Option_Category::CORE, 'archive_table_size', '' ) ) > 1 ? sprintf( _x( 'Burst currently uses %s of your database.', 'e.g. Burst currently uses 10 MB of your database.', 'burst-statistics' ), Admin_Options::get( Admin_Option_Category::CORE, 'archive_table_size', '' ) ) : '',
		'default'  => false,
	],
	[
		'id'               => 'archive_after_months',
		'menu_id'          => 'data',
		'group_id'         => 'data_archiving',
		'min'              => apply_filters( 'burst_minimum_archive_months', 12 ),
		'type'             => 'number',
		'label'            => __( 'Retain data for how many months?', 'burst-statistics' ),
		'disabled'         => false,
		'default'          => 24,
		'react_conditions' => [
			'archive_data' => [ 'archive', 'delete' ],
		],
	],
	[
		'id'               => 'confirm_delete_data',
		'menu_id'          => 'data',
		'group_id'         => 'data_archiving',
		'type'             => 'checkbox',
		'label'            => __( 'Please confirm the deletion, without the possibility to restore.', 'burst-statistics' ),
		'disabled'         => false,
		'default'          => false,
		'react_conditions' => [
			'archive_data' => [ 'delete' ],
		],
	],
	[
		'id'          => 'reset',
		'menu_id'     => 'data',
		'group_id'    => 'data_archiving',
		'type'        => 'button',
		'warnTitle'   => __( 'Are you sure?', 'burst-statistics' ),
		'warnContent' => __( 'This will permanently delete all statistics, goals and goal statistics.', 'burst-statistics' ) . ' ' . __( 'This action can not be undone.', 'burst-statistics' ),
		// 'info', 'warning', 'danger.
		'warnType'    => 'danger',
		'action'      => 'reset',
		'button_text' => __( 'Reset statistics', 'burst-statistics' ),
		'label'       => __( 'Reset statistics', 'burst-statistics' ),
		'context'     => __( 'This will permanently delete all statistics, goals and goal statistics.', 'burst-statistics' ),
		'disabled'    => false,
		'default'     => false,
	],
	[
		'id'               => 'restore_archives',
		'menu_id'          => 'data',
		'group_id'         => 'restore_archives',
		'type'             => 'restore_archives',
		'disabled'         => false,
		'default'          => false,
		'react_conditions' => [
			'archive_data' => [ 'archive' ],
		],
	],
	[
		'id'       => 'import_data',
		'menu_id'  => 'data',
		'group_id' => 'import_data',
		'type'     => 'import_data',
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'       => 'export_data',
		'menu_id'  => 'data',
		'group_id' => 'export_data',
		'type'     => 'export_data',
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'          => 'anonymous_usage_data',
		'menu_id'     => 'general',
		'group_id'    => 'anonymous_usage_data',
		'type'        => 'anonymous_usage_data',
		'label'       => ' ',
		'disabled'    => false,
		'default'     => false,
		'sync_status' => ( new \Burst\Admin\Data_Sharing\Data_Sharing() )->get_sync_status(),
	],
	[
		'id'       => 'beta',
		'menu_id'  => 'advanced',
		'group_id' => 'beta',
		'type'     => 'checkbox',
		'label'    => __( 'Get early access to the latest features by enabling beta features', 'burst-statistics' ),
		'context'  => [
			'text' => __( 'Beta features are tested in the automated testing queue, but contain major new features that may not yet be stable. Not recommended on production.', 'burst-statistics' ),
		],
		'disabled' => false,
		'default'  => false,
	],
	[
		'id'              => 'uptime_monitoring',
		'menu_id'         => 'notifications',
		'group_id'        => 'uptime',
		'type'            => 'uptime_monitoring',
		'label'           => __( 'Monitor this site', 'burst-statistics' ),
		'context'         => __( 'Burst checks your site from outside WordPress and emails configured addresses when it stops responding.', 'burst-statistics' ),
		'disabled'        => false,
		'default'         => false,
		'validation_deps' => [ 'uptime_email_recipients' ],
	],
	[
		'id'            => 'uptime_email_recipients',
		'menu_id'       => 'notifications',
		'group_id'      => 'uptime',
		'type'          => 'email_list',
		'label'         => __( 'Send alerts to', 'burst-statistics' ),
		'context'       => __( 'Each new address gets an email to confirm it. Alerts only go to confirmed addresses.', 'burst-statistics' ),
		'disabled'      => false,
		'visible'       => false,
		'default'       => [ \Burst\Admin\Uptime\Uptime::default_recipient() ],
		'required_when' => [
			'field'   => 'uptime_monitoring',
			'message' => __( 'Add at least one address, or turn off uptime monitoring.', 'burst-statistics' ),
		],
	],
	[
		'id'              => 'alerts',
		'menu_id'         => 'notifications',
		'group_id'        => 'alerts',
		'type'            => 'alert_channels',
		'label'           => __( 'Alerts', 'burst-statistics' ),
		'disabled'        => false,
		'default'         => \Burst\Admin\Notifications\Alert_Preferences::get_defaults(),
		'options'         => $burst_alert_rows,
		'validation_deps' => [ 'alert_email_recipients' ],
	],
	[
		'id'            => 'alert_email_recipients',
		'menu_id'       => 'notifications',
		'group_id'      => 'email',
		'type'          => 'email_list',
		'label'         => __( 'Send alert emails to', 'burst-statistics' ),
		'context'       => __( 'Press Enter after each address. Reports have their own recipients.', 'burst-statistics' ),
		'disabled'      => false,
		'default'       => [ get_option( 'admin_email' ) ],
		'required_when' => [
			'field'    => 'alerts',
			'channel'  => 'email',
			'rows'     => $burst_alert_rows,
			'defaults' => \Burst\Admin\Notifications\Alert_Preferences::get_defaults(),
			'message'  => __( 'Add at least one address, or turn off email alerts.', 'burst-statistics' ),
		],
	],
	[
		'id'            => 'slack_webhook_url',
		'menu_id'       => 'notifications',
		'group_id'      => 'slack',
		'type'          => 'slack_webhook',
		'label'         => __( 'Slack webhook URL', 'burst-statistics' ),
		'context'       => [
			'text' => __( 'Posts the alerts you switched on above, and reports you deliver to Slack.', 'burst-statistics' ),
			'url'  => 'guides/how-to-set-up-slack-notifications/',
		],
		'context_empty' => [
			'text'      => __( 'Create an incoming webhook in Slack and paste its URL here.', 'burst-statistics' ),
			'url'       => 'guides/how-to-set-up-slack-notifications/',
			'link_text' => __( 'How to set up Slack', 'burst-statistics' ),
		],
		'help'          => __( 'Anyone with access to the Slack channel will be able to open story links shared in notifications.', 'burst-statistics' ),
		'pro'           => [
			'url'      => 'pricing/',
			'tier'     => 'all',
			'disabled' => false,
		],
		'disabled'      => false,
		'default'       => '',
		// The webhook validation is added by Pro (Slack_Channel::add_webhook_validation()).
	],
	[
		'id'       => 'default_report_channels',
		'menu_id'  => 'notifications',
		'group_id' => 'slack',
		'type'     => 'radio',
		'label'    => __( 'Default delivery channel for new reports', 'burst-statistics' ),
		'context'  => __( 'You can still change the delivery for each report.', 'burst-statistics' ),
		'disabled' => false,
		// No stored choice: Report::get_default_channels() decides, and the
		// field shows that value (Reports::show_default_report_channels()).
		'default'  => '',
		'options'  => [
			'email' => [
				'label'       => __( 'Email', 'burst-statistics' ),
				'icon'        => 'mail',
				'description' => __( 'Send reports to configured email addresses.', 'burst-statistics' ),
			],
			'both'  => [
				'label'       => __( 'Email and Slack', 'burst-statistics' ),
				'icon'        => 'webhook',
				'description' => __( 'Send reports to configured email addresses and your Slack channel.', 'burst-statistics' ),
				'pro'         => [
					'url'      => 'pricing/',
					'tier'     => 'all',
					'feature'  => 'slack',
					'disabled' => false,
				],
			],
		],
	],
	[
		'id'       => 'dismiss_non_error_notices',
		'menu_id'  => 'notifications',
		'group_id' => 'dashboard_notices',
		'type'     => 'checkbox',
		'label'    => __( 'Only show critical notices', 'burst-statistics' ),
		'context'  => __( 'Hides tips, announcements, offers and warnings in your dashboard. Errors always show.', 'burst-statistics' ),
		'disabled' => false,
		'default'  => false,
	],
];
