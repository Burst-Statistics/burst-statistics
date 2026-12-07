<?php
/**
 * Burst Statistics standalone high-traffic buffer endpoint.
 *
 * Appends hits to a local disk buffer without bootstrapping WordPress or connecting to MySQL.
 *
 * @package Burst
 */

// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
// phpcs:disable WordPress.WP.AlternativeFunctions
// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

namespace Burst;

// Define marker constant so burst-buffer-config.php allows inclusion without direct web disclosure.
if ( ! defined( 'BURST_BUFFER_ENDPOINT' ) ) {
	define( 'BURST_BUFFER_ENDPOINT', true );
}

require_once __DIR__ . '/includes/base-path.php';
require_once __DIR__ . '/includes/bot-regex.php';

$burst_wp_path     = burst_find_wordpress_base_path();
$burst_config_file = $burst_wp_path . 'burst-buffer-config.php';

// 1. Fallback: Missing config file or invalid configuration structure.
clearstatcache( true, $burst_config_file );
if ( ! file_exists( $burst_config_file ) ) {
	require __DIR__ . '/endpoint.php';
	return;
}

$burst_config = include $burst_config_file;
if (
	! is_array( $burst_config )
	|| 1 !== ( $burst_config['format'] ?? 0 )
	|| empty( $burst_config['enabled'] )
	|| empty( $burst_config['buffer_dir'] )
) {
	require __DIR__ . '/endpoint.php';
	return;
}

$burst_buffer_dir     = rtrim( (string) $burst_config['buffer_dir'], '/' ) . '/';
$burst_heartbeat_file = $burst_buffer_dir . 'heartbeat';

// 2. Fallback: Missing or stale heartbeat (more than 600s old).
clearstatcache( true, $burst_heartbeat_file );
if ( ! file_exists( $burst_heartbeat_file ) || ( time() - (int) @filemtime( $burst_heartbeat_file ) ) > 600 ) {
	require __DIR__ . '/endpoint.php';
	return;
}

// 3. Fallback: Buffer directory is not writable.
clearstatcache( true, $burst_buffer_dir );
if ( ! is_dir( $burst_buffer_dir ) || ! is_writable( $burst_buffer_dir ) ) {
	require __DIR__ . '/endpoint.php';
	return;
}

// 4. Fallback: Buffer directory files total more than 100 MB.
$burst_files       = @scandir( $burst_buffer_dir );
$burst_total_bytes = 0;
if ( is_array( $burst_files ) ) {
	foreach ( $burst_files as $burst_file ) {
		if ( '.' === $burst_file || '..' === $burst_file ) {
			continue;
		}
		$burst_file_path = $burst_buffer_dir . $burst_file;
		if ( is_file( $burst_file_path ) ) {
			$burst_total_bytes += (int) @filesize( $burst_file_path );
		}
	}
}
if ( $burst_total_bytes > 104857600 ) { // 100 MB.
	require __DIR__ . '/endpoint.php';
	return;
}

// Handle CORS preflight if requested.
if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
	header( 'Access-Control-Allow-Origin: *' );
	header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
	header( 'Access-Control-Allow-Headers: Content-Type' );
	header( 'Access-Control-Max-Age: 3600' );
	http_response_code( 204 );
	exit;
}

$burst_raw_input = file_get_contents( 'php://input' );
if ( ( false === $burst_raw_input || '' === $burst_raw_input ) && 'cli' === PHP_SAPI ) {
	$burst_raw_input = file_get_contents( 'php://stdin' );
}

// The admin endpoint test (Endpoint_Test::endpoint_test_request()) posts this
// form-encoded probe to the beacon URL. Answer it like endpoint.php does;
// a 400 would switch the site to REST tracking and bypass the buffer.
if ( 'request=test' === $burst_raw_input ) {
	http_response_code( 200 );
	echo 'success';
	exit;
}

// Check 1: Request body is at most 16 KB (16384 bytes).
if ( false === $burst_raw_input || strlen( $burst_raw_input ) > 16384 ) {
	http_response_code( 400 );
	exit;
}

// Check 2: It is valid JSON.
$burst_payload = json_decode( $burst_raw_input, true );
if ( ! is_array( $burst_payload ) ) {
	http_response_code( 400 );
	exit;
}

// Check 3: It contains a non-empty uid or fingerprint.
$burst_uid         = is_string( $burst_payload['uid'] ?? null ) || is_int( $burst_payload['uid'] ?? null ) ? trim( (string) $burst_payload['uid'] ) : '';
$burst_fingerprint = is_string( $burst_payload['fingerprint'] ?? null ) || is_int( $burst_payload['fingerprint'] ?? null ) ? trim( (string) $burst_payload['fingerprint'] ) : '';
if ( '' === $burst_uid && '' === $burst_fingerprint ) {
	http_response_code( 400 );
	exit;
}

// Check 4: User-Agent is present and not an automated bot / CLI script.
$burst_ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? getenv( 'HTTP_USER_AGENT' ) );
if ( burst_is_bot_user_agent( $burst_ua ) ) {
	http_response_code( 400 );
	exit;
}

// Preserve attribution in the visitor's request, before cron ingests the hit.
// This endpoint loads neither wp-config.php nor plugins, so it applies the
// session settings the site uses, as captured in the generated config.
// Shared with Tracking, so both store the same value in the same session storage.
require_once __DIR__ . '/includes/session-path.php';
$burst_session_fingerprint = '' === $burst_uid ? burst_sanitize_fingerprint( $burst_fingerprint ) : '';
if (
	'' !== $burst_session_fingerprint
	// Only the site decides whether the session is needed, never the request.
	&& ( ! empty( $burst_config['has_ecommerce'] ) || ! empty( $burst_config['has_visit_goals'] ) )
	&& 'no' !== ( $_COOKIE['burst_consent'] ?? '' )
	// A save handler a plugin registers in PHP ('user') cannot run without WordPress.
	&& 'user' !== ( $burst_config['session_save_handler'] ?? '' )
) {
	$burst_session_active = PHP_SESSION_ACTIVE === session_status();
	if ( ! $burst_session_active ) {
		// Passed to session_start(), which applies them to this session only.
		$burst_session_options = [];
		if ( ! empty( $burst_config['session_save_handler'] ) ) {
			$burst_session_options['save_handler'] = (string) $burst_config['session_save_handler'];
		}
		if ( isset( $burst_config['session_save_path'] ) ) {
			session_save_path( (string) $burst_config['session_save_path'] );
		}
		if ( ! empty( $burst_config['session_name'] ) ) {
			session_name( (string) $burst_config['session_name'] );
		}
		// Decode the session as the site does, or PHP destroys data other plugins stored in it.
		if ( ! empty( $burst_config['session_serialize_handler'] ) ) {
			$burst_session_options['serialize_handler'] = (string) $burst_config['session_serialize_handler'];
		}
		// The same cookie, or the browser ends up with a second session cookie WordPress never reads.
		if ( ! empty( $burst_config['session_cookie_params'] ) && is_array( $burst_config['session_cookie_params'] ) ) {
			session_set_cookie_params( $burst_config['session_cookie_params'] );
		}

		if ( ! burst_session_save_path_is_usable( $burst_session_options['save_handler'] ?? '' ) && ! empty( $burst_config['session_fallback_path'] ) ) {
			burst_use_session_fallback_path( (string) $burst_config['session_fallback_path'] );
		}
		$burst_session_active = @session_start( $burst_session_options );
	}
	if ( $burst_session_active ) {
		$_SESSION['burst_fingerprint'] = $burst_session_fingerprint;
		session_write_close();
	}
}

// Extract the raw $_SERVER headers that Ip::get_ip_address() and GeoIP/CDN country lookups read.
require_once __DIR__ . '/includes/buffer-request-headers.php';
$burst_header_keys = BURST_BUFFER_REQUEST_HEADERS;

$burst_headers = [];
foreach ( $burst_header_keys as $burst_key ) {
	if ( isset( $_SERVER[ $burst_key ] ) ) {
		$burst_headers[ $burst_key ] = (string) $_SERVER[ $burst_key ];
	}
}

$burst_entry = [
	'v'           => 1,
	'time'        => time(),
	'remote_addr' => (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ),
	'headers'     => $burst_headers,
	'payload'     => $burst_payload,
];

$burst_line = json_encode( $burst_entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
if ( false === $burst_line ) {
	http_response_code( 500 );
	exit;
}

$burst_active_file = $burst_buffer_dir . 'burst-buffer.log';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$burst_written = @file_put_contents( $burst_active_file, $burst_line . "\n", FILE_APPEND | LOCK_EX );
if ( false === $burst_written ) {
	http_response_code( 500 );
	exit;
}

header( 'Content-Type: application/json; charset=UTF-8' );
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
http_response_code( 200 );
echo '{"success":"hit_buffered"}';
exit;
