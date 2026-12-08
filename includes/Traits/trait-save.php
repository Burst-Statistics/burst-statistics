<?php

namespace Burst\Traits;

use Burst\Admin\App\App;
use Burst\Admin\App\Fields\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait admin helper
 *
 * @since   3.0
 */
trait Save {
	use Admin_Helper;
	use Sanitize;

    // phpcs:disable
	/**
	 * Update a burst option.
	 *
	 * Writes burst_options_settings and fires burst_after_save_field.
	 *
	 * @param string $name  Field id.
	 * @param mixed  $value Value to sanitize and store.
	 * @return bool True when the value was stored; false when the user may not
	 *              manage Burst, the field is unknown, or sanitize_field() refused
	 *              the value (the stored value is then kept).
	 */
	protected function update_option( string $name, $value ): bool {

		if ( ! $this->user_can_manage() ) {
			return false;
		}
        $fields = new Fields();
		$config_fields      = $fields->get( false );
		$config_ids         = array_column( $config_fields, 'id' );
		$config_field_index = array_search( $name, $config_ids, true );
		if ( $config_field_index === false ) {
			return false;
		}

		$config_field = $config_fields[ $config_field_index ];
		$type         = $config_field['type'] ?? false;
		if ( ! $type ) {
			return false;
		}
		$options = get_option( 'burst_options_settings', [] );
		if ( ! is_array( $options ) ) {
			$options = [];
		}
		$prev_value       = $options[ $name ] ?? false;
		$name             = sanitize_text_field( $name );
		$type             = $this->sanitize_field_type( $config_field['type'] );
		$value            = $this->sanitize_field( $value, $type, $config_field );
		if ( null === $value ) {
			// Refused: a wrong type or a value outside the field's options keeps the stored value.
			return false;
		}
		$value            = apply_filters( 'burst_fieldvalue', $value, sanitize_text_field( $name ), $type );
		$options[ $name ] = $value;
		// autoload as this is important for front end as well.
		update_option( 'burst_options_settings', $options, true );
		do_action( 'burst_after_save_field', $name, $value, $prev_value, $type );
		return true;
	}
    // phpcs:enable
}
