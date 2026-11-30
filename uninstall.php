<?php
/**
 * Burst Uninstall
 *
 * Runs for both Burst and Burst Pro: WordPress includes this file instead of
 * any register_uninstall_hook() callback, without loading the plugin itself,
 * so only the autoloader and WordPress core are available here.
 *
 * @package Burst
 * @since 2.0.1
 */

// If uninstall is not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

// Free and Pro share all of this: transients, the mu-plugin, the buffer config and the uptime
// registration. Pro deletes the free plugin after it is installed, which runs this file, so
// nothing is cleaned up while the other edition is still installed. The other edition is found
// by its main file name and text domain, not its folder, because a zip can unpack to another
// folder name. delete_plugins() does not refresh the plugin list between plugins, so a bulk delete
// of both editions would otherwise still see the first one after its folder was removed.
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
wp_clean_plugins_cache( false );
foreach ( get_plugins() as $burst_plugin_file => $burst_plugin_data ) {
	$burst_is_edition = in_array( basename( $burst_plugin_file ), [ 'burst.php', 'burst-pro.php' ], true )
		&& 'burst-statistics' === ( $burst_plugin_data['TextDomain'] ?? '' );
	if ( $burst_is_edition && WP_UNINSTALL_PLUGIN !== $burst_plugin_file ) {
		return;
	}
}

global $wpdb;

// get all burst transients.
$burst_results = $wpdb->get_results(
	"SELECT `option_name` AS `name`, `option_value` AS `value`
                                FROM  $wpdb->options
                                WHERE `option_name` LIKE '%transient_burst%'
                                ORDER BY `option_name`",
	'ARRAY_A'
);
// loop through all burst transients and delete.
foreach ( $burst_results as $burst_key => $burst_value ) {
	$burst_transient_name = substr( $burst_value['name'], 11 );
	delete_transient( $burst_transient_name );
}

$burst_mu_plugin = trailingslashit( WPMU_PLUGIN_DIR ) . 'burst_rest_api_optimizer.php';
if ( file_exists( $burst_mu_plugin ) ) {
	wp_delete_file( $burst_mu_plugin );
}

require_once __DIR__ . '/includes/autoload.php';

// The buffer config lives in the WordPress root, outside the plugin folder, so deleting the plugin leaves it behind.
\Burst\Frontend\Tracking\High_Traffic_Buffer::delete_config_file();

// Stop the external uptime checks and alert emails for this site.
\Burst\Admin\Uptime\Uptime::deactivate_on_uninstall();
