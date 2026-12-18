<?php
/**
 * Shared dashboard features available across Burst statistics pages.
 *
 * @package Burst
 */

defined( 'ABSPATH' ) || die();

return [
	[
		'id'          => 'date_range_picker',
		'title'       => __( 'Date range picker', 'burst-statistics' ),
		'description' => __( 'Select predefined or custom date ranges (today, yesterday, last 7 days, last 30 days, month to date, year, or custom range) to filter all metrics across the dashboard.', 'burst-statistics' ),
	],
	[
		'id'          => 'filters',
		'title'       => __( 'Dashboard filters', 'burst-statistics' ),
		'description' => __( 'Filter analytics data across the dashboard by page URL, referrer, goal, device type, operating system, browser, country, and UTM campaign parameters.', 'burst-statistics' ),
	],
	[
		'id'          => 'csv_download',
		'title'       => __( 'CSV download', 'burst-statistics' ),
		'description' => __( 'Download the data of any table directly as a CSV export using the Download CSV button in the table header.', 'burst-statistics' ),
	],
	[
		'id'          => 'share_links',
		'title'       => __( 'Share links', 'burst-statistics' ),
		'description' => __( 'Create secure, passwordless, read-only share links with customizable date ranges and tab permissions to share dashboard metrics with clients or team members.', 'burst-statistics' ),
	],
	[
		'id'          => 'ai_crawlers',
		'title'       => __( 'AI crawler tracking', 'burst-statistics' ),
		'description' => __( 'Burst Pro feature, shown with sample data and an upgrade prompt in the free plugin. Track AI crawler requests through WordPress hooks and a tracking image, server access logs or Cloudflare. The image skips ordinary visitors with JavaScript enabled and supports crawlers with or without JavaScript. Daily totals combine the larger WordPress or image count for each crawler, day and page. Days with incomplete page detail keep their daily estimate. Page details are kept for 90 days; daily totals stay available. Unavailable queries show an error instead of zero activity.', 'burst-statistics' ),
	],
	[
		'id'          => 'opportunities',
		'title'       => __( 'Opportunities', 'burst-statistics' ),
		'description' => __( 'The Overview has an Opportunities tab, next to Activity and Live visitors, that lists improvement suggestions; the tab shows their count and an Activity task links to it. An Activity task switches the weekly AI suggestions on with one click, and another task says when they are on but no AI provider is connected. The suggestions are ordered critical, recommended, then opportunity. Burst Pro adds Sales quick wins for users who can view sales data. With "Weekly AI improvement suggestions" switched on in Settings > Integrations and an AI provider connected to WordPress, a weekly run sends traffic totals of the last 30 days and the 30 days before, the most visited public pages, the device breakdown per site and per page, and referring domains to that provider and shows its suggestions, each with the page title (linked to the page), device or referrer it is about. When that run fails, for example on the provider\'s usage limit, a task shows the provider\'s reply. Suggestions older than about two weeks are hidden; with no other cards left, the block says there are no new AI suggestions. Users who can manage Burst can dismiss a suggestion for good or snooze it for 30 days; the next weekly run asks the provider not to repeat dismissed or snoozed advice.', 'burst-statistics' ),
	],
	[
		'id'          => 'uptime_monitoring',
		'title'       => __( 'Uptime monitoring', 'burst-statistics' ),
		'description' => __( 'Burst checks your site from outside WordPress and emails configured addresses when it stops responding. Displays real-time status and 30-day uptime percentage in the Today dashboard block. With anonymous usage data sharing on, the icon next to the percentage compares it with similar websites.', 'burst-statistics' ),
	],
	[
		'id'          => 'year_in_review',
		'title'       => __( 'Year in review', 'burst-statistics' ),
		'description' => __( 'An animated story of the past year, counted from the site\'s own statistics in January: visitors, time spent, the busiest day and the top pages. Burst Pro adds sources, countries, rush hour, returning visitors, goals, the comparison with the year before and a site personality; Business and Agency add sales for users who may see them. During January a button on every Burst page, a task and a "Your {year}" item in the Burst admin menu point to it, once the year is counted; it needs at least 90 days and 100 visitors. The story stays available at the Year in review address (#/year-in-review) after January and can be downloaded as a share image without sales figures. Users who manage Burst can copy a link that shows the story to visitors who are not logged in for 30 days, without sales figures, and a Year in review report sends that link to email recipients once a year, when the story is ready.', 'burst-statistics' ),
	],
	[
		'id'          => 'feedback',
		'title'       => __( 'Feedback', 'burst-statistics' ),
		'description' => __( 'Users who manage Burst can send feedback to the Burst team about any block with the message icon next to the block title. A panel opens beside the block and dims the rest of the page. It asks whether the block is useful, an optional message and an optional reply email, and sends the answers, which block and page it is about, an anonymous site id and the Burst and WordPress versions, never statistics, the block title or the site address. Only blocks with a feedback id show the icon. Not shown on share links or during the tour.', 'burst-statistics' ),
	],
];
