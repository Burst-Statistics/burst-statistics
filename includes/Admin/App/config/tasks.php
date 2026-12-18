<?php

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;

defined( 'ABSPATH' ) || die();
/**
 * Tasks to show in the admin area.
 * Condition: [
 *          type: serverside, clientside, activation (if task should be added on activation)
 *          function: a function returning a boolean, or an array of them (all must pass).
 *          Prefix with '!' to invert. 'burst_option_{name}' checks a Burst setting,
 *          'wp_option_{name}' checks if a WordPress option exists. A closure is
 *          also accepted, for a check that needs arguments; invert it by
 *          negating inside the closure.
 * ]
 * status: open, completed, premium
 * mainwp: required. true when the task is relevant inside the MainWP dashboard
 *         (site health, settings the manager can change from there, statistics
 *         insights), false when it assumes the site's own wp-admin (community,
 *         feature announcements, pages the MainWP dashboard leaves out). Tasks
 *         with false are not served to MainWP requests.
 */

// The goal the not counting task is about, stored by its cron check.
$burst_goal_not_counting = Admin_Options::get( Admin_Option_Category::CORE, 'goal_not_counting', [] );

// The error of the last weekly AI suggestions run, stored by that run.
$burst_ai_opportunities_error = Admin_Options::get( Admin_Option_Category::CORE, 'ai_opportunities_error', [] );

// Suspicious browser/version traffic wave stored by its daily cron check.
$burst_spam_browser_spike = Admin_Options::get( Admin_Option_Category::CORE, 'spam_browser_spike', [] );

return [
	[
		'id'                  => 'bf_notice',
		'mainwp'              => true,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Admin::is_bf()',

		],
		'msg'                 => __( 'Black Friday', 'burst-statistics' ) . ': ' . __( 'Get 40% off Burst Pro.', 'burst-statistics' ) . ' ' . __( 'Limited time offer.', 'burst-statistics' ),
		'icon'                => 'sale',
		'url'                 => 'pricing/',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
	[
		'id'                  => 'cm_notice',
		'mainwp'              => true,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Admin::is_cm()',
		],
		'msg'                 => __( 'Cyber Monday', 'burst-statistics' ) . ': ' . __( 'Get 40% off Burst Pro.', 'burst-statistics' ) . ' ' . __( 'Last chance.', 'burst-statistics' ),
		'icon'                => 'sale',
		'url'                 => 'pricing/',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
	[
		'id'          => 'leave-feedback',
		'mainwp'      => false,
		'drip_order'  => 100,
		'condition'   => [
			'type' => 'activation',
		],
		// @phpstan-ignore-next-line
		'msg'         => $this->sprintf(
		// translators: 1: opening anchor tag to support thread, 2: closing anchor tag.
			__( 'If you have any suggestions to improve our plugin, feel free to %1$sopen a support thread%2$s.', 'burst-statistics' ),
			'<a href="https://wordpress.org/support/plugin/burst-statistics/" target="_blank">',
			'</a>'
		),
		'icon'        => 'completed',
		'dismissible' => true,
	],
	[
		'id'          => 'join-discord',
		'mainwp'      => false,
		'drip_order'  => 90,
		'condition'   => [
			'type' => 'activation',
		],
		'msg'         => __( 'Join the Burst community on Team Updraft Discord to discuss features, get help and shape the future of Burst.', 'burst-statistics' ),
		'url'         => 'https://discord.gg/jCC7GD59nS',
		'icon'        => 'completed',
		'dismissible' => true,
	],
	[
		'id'          => 'ecommerce_integration',
		'mainwp'      => true,
		'drip_order'  => 40,
		'msg'         => __( 'New in Burst Pro: dedicated sales dashboard for WooCommerce and Easy Digital Downloads.', 'burst-statistics' ),
		'icon'        => 'new',
		'url'         => 'new-feature-woocommerce-insights/',
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'                  => 'search_console_integration',
		'mainwp'              => false,
		'drip_order'          => 20,
		'condition'           => [
			'type'     => 'serverside',
			'function' => '!burst_option_enable_search_console',
		],
		'msg'                 => __( 'New: connect Google Search Console to Burst and see which search queries bring visitors to your site, right in your dashboard.', 'burst-statistics' ),
		'icon'                => 'new',
		'url'                 => '#/settings/integrations',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
	[
		// no condition on this task, as when this issue happens, cron is not working to add the task.
		'id'          => 'cron',
		'mainwp'      => true,
		'msg'         => __( 'Your WordPress cron hasn’t been triggered for over 24 hours. As a result, Burst can’t update first visit and bounce data until it runs again.', 'burst-statistics' ),
		'icon'        => 'warning',
		'url'         => 'how-to-fix-the-wordpress-cron-issue/',
		'dismissible' => false,
	],
	[
		'id'          => 'malicious_data_removal',
		'mainwp'      => true,
		'condition'   => [
			'type'     => 'serverside',
			'function' => 'wp_option_burst_cleanup_uid_visits',
		],
		// translators: %d is the number of visits detected from a single user in 24 hours.
		'msg'         => sprintf( __( 'Burst has detected an anomalous number of visits (%1$d in 24 hours) from one user with UID %2$s. You can consider removing these hits by using the "fix" button, but if you\'re sure these are valid visits, you can dismiss this notice.', 'burst-statistics' ), (int) get_option( 'burst_cleanup_uid_visits', 0 ), esc_html( (string) get_option( 'burst_cleanup_uid', '' ) ) ),
		'icon'        => 'warning',
		'url'         => 'why-burst-removes-anomalous-visits-and-how-you-can-customize-it/',
		'dismissible' => true,
		'fix'         => 'burst_clean_data',
	],
	[
		'id'          => 'missing_tables',
		'mainwp'      => true,
		'condition'   => [
			'type'     => 'serverside',
			'function' => static fn(): bool => Admin_Options::has( Admin_Option_Category::CORE, 'missing_tables' ),
		],
		// translators: %d: error count, %s time of error.
		'msg'         => sprintf( __( 'Burst has detecting missing database tables: %s.', 'burst-statistics' ), Admin_Options::get( Admin_Option_Category::CORE, 'missing_tables' ) ) . ' ' . __( 'Please deactivate Burst (keep the data), then activate again, to trigger a database upgrade.', 'burst-statistics' ),
		'icon'        => 'warning',
		'dismissible' => true,
	],
	[
		'id'          => 'upgrade_incomplete',
		'mainwp'      => true,
		'condition'   => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Upgrade::is_upgrade_incomplete()',
		],
		// translators: %s: comma separated list of table names.
		'msg'         => sprintf( __( 'Burst could not complete the database upgrade of these tables: %s.', 'burst-statistics' ), esc_html( \Burst\Admin\Upgrade::incomplete_upgrade_tables() ) ) . ' ' . __( 'Please deactivate Burst (keep the data), then activate again, to trigger a database upgrade.', 'burst-statistics' ),
		'icon'        => 'warning',
		'dismissible' => true,
	],
	[
		'id'          => 'pageviews_milestone',
		'mainwp'      => true,
		'condition'   => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Milestones::pageviews_milestone_reached()',
		],
		'msg'         => sprintf(
			// translators: %s is the milestone number (compact, e.g. 1k, 10k, 1M).
			__( 'You’ve hit %s pageviews this month!', 'burst-statistics' ),
			( new \Burst\Admin\Milestones() )->format_milestone( Admin_Options::get( Admin_Option_Category::CORE, 'current_pageviews_milestone', 0 ) )
		),
		'icon'        => 'milestone',
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'          => 'live_visitors',
		'mainwp'      => true,
		'condition'   => [
			'type' => 'clientside',
		],
		'icon'        => 'insight',
		'dismissible' => false,
		'plusone'     => false,
	],
	[
		'id'                  => 'multi_domain_setup_detected',
		'mainwp'              => true,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'wp_option_burst_is_multi_domain',
		],
		'msg'                 => __( 'Burst detected multiple domains being used to visit the website. If you want to be able to differentiate between domains, you can enable filtering by domain in the settings.', 'burst-statistics' ),
		'icon'                => 'warning',
		'dismissible'         => true,
		'plusone'             => false,
		'url'                 => 'filtering-by-domain/',
		'dismiss_permanently' => true,
	],
	[
		'id'          => 'filters_in_url',
		'mainwp'      => false,
		'drip_order'  => 70,
		'msg'         => __( 'New: save or share your filtered view by simply copying the URL or bookmarking it.', 'burst-statistics' ),
		'icon'        => 'new',
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'          => 'external_links_tracking',
		'mainwp'      => false,
		'drip_order'  => 60,
		'msg'         => __( 'New: external link click tracking is now enabled. You can manage this in Settings > Features.', 'burst-statistics' ),
		'icon'        => 'new',
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'                  => 'enable_ai_chat',
		'mainwp'              => true,
		'drip_order'          => 30,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Abilities_Api\Abilities_Api::should_show_enable_notice()',
		],
		'msg'                 => __( 'New: Burst AI chat can answer analytics questions and use Burst abilities for you. Enable the Abilities API to try it.', 'burst-statistics' ),
		'icon'                => 'new',
		'fix'                 => 'burst_option_enable_abilities_api',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
		'url'                 => 'guides/ask-burst-anything-setting-up-the-ai-chat-for-your-analytics',

	],
	[
		'id'          => 'opt-in-sharing',
		'mainwp'      => false,
		'drip_order'  => 80,
		'msg'         => __( 'See how your site compares to similar websites by sharing anonymous usage data with Burst. No URLs, IP addresses or personal data.', 'burst-statistics' ),
		'icon'        => 'new',
		'fix'         => 'burst_option_anonymous_usage_data',
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'          => 'turbo_mode_recommended',
		'mainwp'      => true,
		'msg'         => __( 'You have cookieless tracking enabled, but Turbo mode is not enabled on your site. For best performance results, we recommend to enable Turbo mode.', 'burst-statistics' ),
		'icon'        => 'warning',
		'dismissible' => true,
		'plusone'     => false,
		'url'         => 'definition/turbo-mode/',
		'fix'         => 'burst_option_enable_turbo_mode',
	],
	[
		'id'                  => 'mainwp_integration_disabled',
		'mainwp'              => false,
		'condition'           => [
			'type'     => 'serverside',
			'function' => [
				'Burst\\Admin\\Tasks::is_mainwp_child_active()',
				'!burst_option_enable_mainwp_integration',
			],
		],
		'msg'                 => __( 'MainWP Child is active on this site, but Burst MainWP integration is disabled. Enable it in settings to allow MainWP Dashboard statistics.', 'burst-statistics' ),
		'icon'                => 'warning',
		'url'                 => 'guides/manage-burst-statistics-across-all-your-sites-with-mainwp/',
		'fix'                 => 'burst_option_enable_mainwp_integration',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
	[
		'id'                  => 'high_traffic_mode_recommended',
		'mainwp'              => false,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Traffic_Peak::should_recommend_buffer_mode()',
		],
		'msg'                 => __( 'Your site gets a lot of traffic at peak times. Enable high-traffic buffer mode to reduce the load tracking puts on your server.', 'burst-statistics' ),
		'icon'                => 'warning',
		'dismissible'         => true,
		'plusone'             => false,
		'fix'                 => 'burst_option_high_traffic_mode',
		'dismiss_permanently' => true,
	],
	[
		'id'                  => 'persistent_object_cache_recommended',
		'mainwp'              => true,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Statistics\Statistics::should_recommend_object_cache()',
		],
		'msg'                 => __( 'Burst detected slow analytics queries. To reduce repeated heavy database load, we recommend enabling a persistent object cache (Redis or Memcached).', 'burst-statistics' ),
		'icon'                => 'warning',
		'dismissible'         => true,
		'plusone'             => false,
		'dismiss_permanently' => true,
	],
	[
		'id'                  => 'wp_consent_api_notice',
		'mainwp'              => true,
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Tasks::consent_banner_active()',
		],
		'msg'                 => __( 'If you have configured a cookiebanner to ask consent for statistics, this will cause Burst not to track any user who is not flagged by the cookie banner as having consent for statistics.', 'burst-statistics' ),
		'icon'                => 'warning',
		'url'                 => 'guides/wp-consent-api-integration/',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
	[
		'id'          => 'goal_not_counting',
		'mainwp'      => false,
		// Evaluated on the task validation cron only: the goal in the message
		// is the stored result of that check, so no health query runs here.
		'condition'   => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Statistics\Goal_Statistics::has_not_counting_goal()',
		],
		'msg'         => sprintf(
			// translators: 1: goal title, 2: date of the goal's last conversion.
			__( '%1$s stopped counting on %2$s', 'burst-statistics' ),
			esc_html( (string) ( $burst_goal_not_counting['title'] ?? '' ) ),
			date_i18n( get_option( 'date_format' ), (int) ( $burst_goal_not_counting['last_conversion'] ?? 0 ) )
		),
		'icon'        => 'warning',
		'url'         => '#/goals/' . (int) ( $burst_goal_not_counting['id'] ?? 0 ),
		'dismissible' => true,
	],
	[
		'id'          => 'ai_opportunities_failed',
		'mainwp'      => false,
		// Set and cleared by the weekly AI run; the message is the provider's stored reply.
		'condition'   => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Opportunities\Opportunities::has_generation_error()',
		],
		'msg'         => sprintf(
			// translators: %s: error message from the AI provider.
			__( 'Burst could not get this week\'s AI improvement suggestions. Your AI provider replied: %s', 'burst-statistics' ),
			// Tags are stripped when the error is stored, and the task list runs any markup through DOMPurify; esc_html() here would show &amp; literally.
			wp_html_excerpt( (string) ( $burst_ai_opportunities_error['message'] ?? '' ), 200, '…' )
		),
		'icon'        => 'warning',
		'url'         => '#/settings/integrations?group=ai',
		'url_label'   => __( 'Open AI settings', 'burst-statistics' ),
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'                  => 'enable_ai_opportunities',
		'mainwp'              => false,
		// Shown to every site that has not switched the suggestions on, with or without an AI provider: the provider task below follows once it is on.
		// dismiss_permanently: once the setting has been on, or the user dismissed this task, it does not return when the setting is switched off later.
		'condition'           => [
			'type'     => 'serverside',
			'function' => '!burst_option_ai_opportunities',
		],
		'msg'                 => __( 'Get weekly improvement suggestions for your site from your AI provider. Once a week, Burst then sends it your traffic totals, most visited public pages and referring domains.', 'burst-statistics' ),
		// An action, not an announcement: 'new' would make it a drip task that waits its turn.
		'icon'                => 'insight',
		'fix'                 => 'burst_option_ai_opportunities',
		'url'                 => '#/settings/integrations?group=ai',
		'url_label'           => __( 'Open AI settings', 'burst-statistics' ),
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
	[
		'id'          => 'ai_opportunities_no_provider',
		'mainwp'      => false,
		'condition'   => [
			'type'     => 'serverside',
			'function' => [
				'burst_option_ai_opportunities',
				'!Burst\Admin\Opportunities\Opportunities::is_ai_connected()',
			],
		],
		'msg'         => __( 'Weekly AI improvement suggestions are on, but no AI provider is connected, so Burst cannot get them. Connect a provider in WordPress to start.', 'burst-statistics' ),
		'icon'        => 'warning',
		'url'         => 'guides/ask-burst-anything-setting-up-the-ai-chat-for-your-analytics',
		'url_label'   => __( 'How to connect a provider', 'burst-statistics' ),
		'dismissible' => true,
		'plusone'     => true,
	],
	[
		'id'          => 'spam_browser_spike',
		'mainwp'      => false,
		// Evaluated on the daily cron / validation check only: reads stored spike summary.
		'condition'   => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Browser_Spike_Detector::has_active_spike()',
		],
		'msg'         => sprintf(
			// translators: 1: browser name and version, 2: percentage of recent sessions.
			__( 'Unusual traffic spike from %1$s (%2$s%% of recent sessions). Review blocking settings to exclude automated traffic.', 'burst-statistics' ),
			esc_html( trim( (string) ( $burst_spam_browser_spike['browser'] ?? '' ) . ' ' . (string) ( $burst_spam_browser_spike['browser_version'] ?? '' ) ) ),
			(int) round( (float) ( $burst_spam_browser_spike['share'] ?? 0 ) * 100 )
		),
		'icon'        => 'warning',
		'url'         => '#/settings/advanced?group=tracking',
		'url_label'   => __( 'Review blocking settings', 'burst-statistics' ),
		'dismissible' => true,
		'plusone'     => false,
	],
	[
		'id'                  => 'import_statistics_data',
		'mainwp'              => false,
		'drip_order'          => 50,
		// Shown while a known statistics tool is in use and no import has
		// completed; evaluated on cron only, the tool name below is a stored
		// result. Permanent: a completed import, a tool that is gone or a user
		// dismiss all end it for good.
		'condition'           => [
			'type'     => 'serverside',
			'function' => 'Burst\Admin\Import\Import_Manager::should_show_import_task()',
		],
		'msg'                 => sprintf(
			// translators: %s is the detected statistics tool name (e.g. Google Analytics).
			__( 'Import your statistics data from %s', 'burst-statistics' ),
			class_exists( '\Burst\Admin\Import\Import_Manager' )
				? \Burst\Admin\Import\Import_Manager::get_detected_statistics_tool_name()
				: __( 'other analytics tools', 'burst-statistics' )
		),
		'icon'                => 'new',
		'url'                 => '#/settings/data',
		'dismissible'         => true,
		'plusone'             => true,
		'dismiss_permanently' => true,
	],
];
