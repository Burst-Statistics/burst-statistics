<?php
defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );
/**
 * Add a script to the blocked list.
 *
 * @param array<int, array<string, mixed>> $tags Existing script tags.
 * @return array<int, array<string, mixed>> Updated list of script tags.
 */
function burst_cmplz_script( array $tags ): array {
	// if wp consent api is active, let it handle the integration.
	if ( function_exists( 'wp_has_consent' ) ) {
		return $tags;
	}

	// if cookieless tracking enabled, do not block.
	if ( burst_get_option( 'privacy_level', 'cookie' ) !== 'cookie' ) {
		return $tags;
	}

	// if added  by complianz, remove it.
	foreach ( $tags as $index => $tag ) {
		if ( isset( $tag['name'] ) && $tag['name'] === 'burst' ) {
			unset( $tags[ $index ] );
			break;
		}
	}

	$tags[] = [
		'name'               => 'burst',
		'category'           => 'statistics',
		// The tracker is usually served as the combined file from uploads, not from the plugin build directory.
		'urls'               => \Burst\burst_loader()->frontend->get_tracking_script_src_fragments(),
		'enable_placeholder' => '0',
		'enable_dependency'  => '0',
	];

	return $tags;
}
add_filter( 'cmplz_known_script_tags', 'burst_cmplz_script', 20 );

/**
 * No need for complianz integration anymore
 */
function burst_remove_complianz_integration(): void {
	remove_action( 'wp_enqueue_scripts', 'cmplz_burst_statistics_activate_burst', PHP_INT_MAX );
}
add_action( 'init', 'burst_remove_complianz_integration' );
