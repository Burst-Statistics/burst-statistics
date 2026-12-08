<?php
namespace Burst\Traits;

defined( 'ABSPATH' ) || die();

/**
 * Resolves lookup table IDs (browser, device, …) to their names.
 *
 * Shared by the dashboard and the frontend, so it must not depend on admin code.
 * The using class also uses the Helper trait, for error_log().
 */
trait Lookup_Table_Names {
	/**
	 * Names resolved in this request, per site, item type and ID. An empty string marks an ID without a name.
	 *
	 * @var array<int, array<string, array<int, string>>>
	 */
	private array $look_up_table_names = [];

	/**
	 * Get the name for a lookup table ID.
	 *
	 * Only real names go into the object cache: an ID without a name is remembered
	 * for this request only, because its row can still be added. A failed query is
	 * logged and not remembered at all.
	 *
	 * @param string $item Item type: browser, browser_version, platform or device.
	 * @param int    $id   ID in the lookup table.
	 * @return string The name, or an empty string if not found.
	 */
	public function get_lookup_table_name_by_id( string $item, int $id ): string {
		if ( $id === 0 ) {
			return '';
		}

		$possible_items = [ 'browser', 'browser_version', 'platform', 'device' ];
		if ( ! in_array( $item, $possible_items, true ) ) {
			return '';
		}

		// Every site in a network has its own lookup tables.
		$blog_id = get_current_blog_id();
		if ( isset( $this->look_up_table_names[ $blog_id ][ $item ][ $id ] ) ) {
			return $this->look_up_table_names[ $blog_id ][ $item ][ $id ];
		}

		$cache_key = 'burst_' . $item . '_' . $id;
		$name      = (string) wp_cache_get( $cache_key, 'burst' );
		if ( $name === '' ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $item is from a trusted array.
			$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}burst_{$item}s WHERE ID = %s LIMIT 1", $id ) );

			if ( $wpdb->last_error ) {
				self::error_log( 'DB Error in get_lookup_table_name_by_id(): ' . $wpdb->last_error );
				return '';
			}

			if ( $name !== '' ) {
				wp_cache_set( $cache_key, $name, 'burst' );
			}
		}

		$this->look_up_table_names[ $blog_id ][ $item ][ $id ] = $name;
		return $name;
	}
}
