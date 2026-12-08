<?php
/**
 * Burst Statistics endpoint for collecting hits
 */
namespace Burst;

use Burst\Frontend\Tracking\Tracking;
use Burst\Pro\Frontend\Tracking\Tracking_Pro;

// Only allow POST (for tracking hits) and OPTIONS (for CORS pre-flight). Checked before
// WordPress loads: the check needs no WordPress function, so a rejected request costs no
// database connection or bootstrap.
if ( isset( $_SERVER['REQUEST_METHOD'] ) && ! in_array( $_SERVER['REQUEST_METHOD'], [ 'POST', 'OPTIONS' ], true ) ) {
	// nocache_headers() is not available yet, and a 405 is cacheable by default.
	http_response_code( 405 );
	header( 'Allow: POST, OPTIONS' );
	header( 'Cache-Control: no-store' );
	exit;
}

// disable loading of most WP core files.
define( 'SHORTINIT', true );

require_once __DIR__ . '/includes/base-path.php';

// Find the base path.
// phpcs:ignore
define( 'BASE_PATH', rtrim( burst_find_wordpress_base_path(), '/' ) . '/' );
// Load WordPress Core.
if ( ! file_exists( BASE_PATH . 'wp-load.php' ) ) {
	// Respond with an error status: a plain die() returns 200, which makes the
	// reachability test select the beacon transport while every hit is lost,
	// instead of falling back to the REST API.
	http_response_code( 500 );
	die( 'WordPress not installed here' );
}
require_once BASE_PATH . 'wp-load.php';

nocache_headers();

if ( defined( 'BURST_ALLOWED_ORIGINS' ) || defined( 'BURST_HEADLESS_DOMAIN' ) ) {
	$burst_allowed_origins = defined( 'BURST_ALLOWED_ORIGINS' ) ? explode( ',', BURST_ALLOWED_ORIGINS ) : [];

	if ( defined( 'BURST_HEADLESS_DOMAIN' ) ) {
		$burst_allowed_origins[] = BURST_HEADLESS_DOMAIN;
	}

	// Strip protocol from all entries, so both 'https://example.com' and 'example.com' are accepted.
	$burst_allowed_origins = array_map(
        // phpcs:ignore
        fn( $origin ) => parse_url( trim( $origin ), PHP_URL_HOST ) ?: trim( $origin ),
		$burst_allowed_origins
	);

	$burst_origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
    // phpcs:ignore
	$burst_origin_host     = parse_url( $burst_origin, PHP_URL_HOST );
	if ( in_array( $burst_origin_host, $burst_allowed_origins, true ) ) {
		header( 'Access-Control-Allow-Origin: ' . $burst_origin );
		header( 'Access-Control-Allow-Credentials: true' );
		header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type' );

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS' ) {
			header( 'Access-Control-Max-Age: 3600' );
			http_response_code( 204 );
			exit;
		}
	} else {
		// Strict mode: constant is defined, but origin not allowed → reject.
		http_response_code( 403 );
		exit;
	}
}

if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
	http_response_code( 204 );
	exit;
}

define( 'BURST_PATH', plugin_dir_path( __FILE__ ) );

// Check if Burst is active, in case the plugin was deactivated in the meantime but javascript is still loading.
$burst_plugins = [
	'burst-pro'        => 'burst-pro/burst-pro.php',
	'burst-statistics' => 'burst-statistics/burst.php',
];

$burst_dir            = basename( BURST_PATH );
$burst_active_plugins = (array) get_option( 'active_plugins', [] );
if ( is_multisite() ) {
	$burst_network_active_plugins = array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) );
	$burst_active_plugins         = array_merge( $burst_active_plugins, $burst_network_active_plugins );
}

if ( isset( $burst_plugins[ $burst_dir ] ) && ! in_array( $burst_plugins[ $burst_dir ], $burst_active_plugins, true ) ) {
	return;
}

require_once __DIR__ . '/includes/autoload.php';
// Pro adds the City reader (via the burst_geoip_handler filter), external link
// clicks and campaign parameters. The Tracking_Pro class only exists in the Pro
// build, so guard on its file before autoloading it (Pro::init() handles the
// normal load path). The core Country enrichment is registered by the Tracking
// constructor below.
if ( file_exists( __DIR__ . '/includes/Pro/Frontend/Tracking/class-tracking-pro.php' ) ) {
	( new Tracking_Pro() )->init();
}

// Constructing Tracking registers the GeoIP enrichment on burst_before_track_hit,
// even on this SHORTINIT path where init() is never called.
( new Tracking() )->beacon_track_hit();
