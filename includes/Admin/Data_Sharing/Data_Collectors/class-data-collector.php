<?php

namespace Burst\Admin\Data_Sharing\Data_Collectors;

abstract class Data_Collector {

	/**
	 * Collect data
	 */
	abstract public function collect_data(): array;

	/**
	 * Whether a free-text or list setting holds a value.
	 *
	 * Mixed $value: a raw setting, which is a string for a textarea and can be an array for a list field.
	 *
	 * @param mixed $value The stored setting value.
	 * @return bool True when the setting is not empty.
	 */
	protected function is_filled( mixed $value ): bool {
		if ( is_array( $value ) ) {
			return [] !== $value;
		}

		return is_string( $value ) && '' !== trim( $value );
	}
}
