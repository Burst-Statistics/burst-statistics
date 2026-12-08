<?php
/**
 * The request headers the high-traffic buffer stores with each hit.
 *
 * Used by buffer-endpoint.php, which stores them, and class-tracking.php, which
 * puts them back into $_SERVER when it ingests the buffer. These are the headers
 * Ip::get_ip_address() and the CDN country lookup read, plus the user agent.
 *
 * @package Burst
 */

if ( ! defined( 'BURST_BUFFER_REQUEST_HEADERS' ) ) {
	define(
		'BURST_BUFFER_REQUEST_HEADERS',
		[
			'HTTP_CF_CONNECTING_IP',
			'HTTP_TRUE_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_REAL_IP',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_CLIENT_IP',
			'HTTP_CF_IPCOUNTRY',
			'HTTP_X_VERCEL_IP_COUNTRY',
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_X_COUNTRY',
			'HTTP_X_REAL_IP_COUNTRY',
			'HTTP_USER_AGENT',
		]
	);
}
