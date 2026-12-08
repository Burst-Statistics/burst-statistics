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
		'id'          => 'uptime_monitoring',
		'title'       => __( 'Uptime monitoring', 'burst-statistics' ),
		'description' => __( 'Burst checks your site from outside WordPress and emails configured addresses when it stops responding. Displays real-time status and 30-day uptime percentage in the Today dashboard block. With anonymous usage data sharing on, the icon next to the percentage compares it with similar websites.', 'burst-statistics' ),
	],
];
