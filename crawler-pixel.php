<?php
/**
 * Serve a cache-independent crawler image without booting WordPress for humans.
 *
 * @package Burst
 */
namespace Burst;

use Burst\Pro\Frontend\AI_Crawler\Crawler_Pixel;
use Burst\Pro\Frontend\AI_Crawler\Crawler_Taxonomy;

define( 'BURST_CRAWLER_PIXEL', true );

// WordPress sanitizers are unavailable here; the raw header is only matched against fixed tokens.
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
$burst_pixel_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';
$burst_pixel_bot   = null;

// AI crawler detection is a Pro feature. The free plugin ships this endpoint without the Pro
// classes, so a request from markup cached before a downgrade only receives the image.
$burst_pixel_taxonomy = __DIR__ . '/includes/Pro/Frontend/AI_Crawler/class-crawler-taxonomy.php';
if ( file_exists( $burst_pixel_taxonomy ) && strlen( $burst_pixel_agent ) <= 2048 ) {
	require_once $burst_pixel_taxonomy;
	$burst_pixel_bot = Crawler_Taxonomy::match_user_agent( $burst_pixel_agent );
}

// Reject unexpected input before loading WordPress; these values are only validated, never executed.
// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
$burst_pixel_path      = isset( $_GET['path'] ) && is_string( $_GET['path'] ) ? $_GET['path'] : '';
$burst_pixel_signature = isset( $_GET['signature'] ) && is_string( $_GET['signature'] ) ? $_GET['signature'] : '';
$burst_pixel_is_valid  = isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD']
	&& 2 === count( $_GET )
	&& '' !== $burst_pixel_path && '/' === $burst_pixel_path[0] && strlen( $burst_pixel_path ) <= 191
	&& ! preg_match( '/[\x00-\x1f\x7f]/', $burst_pixel_path )
	&& 1 === preg_match( '/\A[a-f0-9]{32}\z/', $burst_pixel_signature )
	&& strlen( $burst_pixel_agent ) <= 2048;
// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

if ( $burst_pixel_is_valid && null !== $burst_pixel_bot && Crawler_Taxonomy::BUCKET_MIXED !== $burst_pixel_bot['bucket'] ) {
	require_once __DIR__ . '/includes/base-path.php';
	$burst_wordpress_path = \burst_find_wordpress_base_path();
	if ( file_exists( $burst_wordpress_path . '/wp-load.php' ) ) {
		// Collection must not dispatch normal plugin, theme, REST or AJAX handlers.
		define( 'SHORTINIT', true );
		require_once $burst_wordpress_path . '/wp-load.php';
		require_once ABSPATH . WPINC . '/l10n.php';
		require_once ABSPATH . WPINC . '/pluggable.php';

		// Stale cached markup remains harmless after this plugin is deactivated.
		$burst_pixel_plugin  = basename( __DIR__ ) . '/' . ( file_exists( __DIR__ . '/burst-pro.php' ) ? 'burst-pro.php' : 'burst.php' );
		$burst_pixel_plugins = (array) get_option( 'active_plugins', [] );
		if ( is_multisite() ) {
			$burst_pixel_plugins = array_merge( $burst_pixel_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
		}
		if ( in_array( $burst_pixel_plugin, $burst_pixel_plugins, true ) && hash_equals( wp_hash( 'burst_ai_crawler_pixel|' . $burst_pixel_path ), $burst_pixel_signature ) ) {
			define( 'BURST_PATH', __DIR__ . '/' );
			require_once __DIR__ . '/includes/autoload.php';
			// Match the normal WordPress input contract expected by the collector.
			wp_magic_quotes();
			( new Crawler_Pixel() )->maybe_record_request();
		}
	}
}

header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
header( 'Pragma: no-cache' );
header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );
header( 'Content-Type: image/gif' );
header( 'X-Content-Type-Options: nosniff' );

// The response is a fixed transparent image, never request-provided content.
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Fixed binary GIF response.
echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true );
