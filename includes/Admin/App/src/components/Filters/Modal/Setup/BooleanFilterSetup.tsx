import React, { useState, useEffect } from 'react';
import { __, _x } from '@wordpress/i18n';
import RadioButtonsInput from '@/components/Inputs/RadioButtonsInput';
import { type FilterConfig } from '@/config/filterConfig';

interface BooleanFilterSetupProps {
	filterKey: string;
	config: FilterConfig;
	initialValue?: string;
	onChange: ( value: string ) => void;
}

interface RadioOption {
	type: string;
	icon: string;
	label: string;
	description?: string;
}

interface RadioOptions {
	[key: string]: RadioOption;
}

/**
 * Radio options per boolean filter key, built on call so translations are loaded.
 *
 * @return Options keyed by filter key.
 */
const getBooleanFilterOptions = (): Record<string, RadioOptions> => ({
	bounces: {
		'': {
			type: '',
			icon: 'user',
			label: __( 'All visitors (default)', 'burst-statistics' )
		},
		include: {
			type: 'include',
			icon: 'bounce',
			label: __( 'Bounced', 'burst-statistics' )
		},
		exclude: {
			type: 'exclude',
			icon: 'user-check',
			label: _x( 'Active', 'visitors who did not bounce', 'burst-statistics' )
		}
	},
	new_visitor: {
		'': {
			type: '',
			icon: 'user',
			label: __( 'All visitors (default)', 'burst-statistics' )
		},
		include: {
			type: 'include',
			icon: 'user-plus',
			label: __( 'New', 'burst-statistics' )
		},
		exclude: {
			type: 'exclude',
			icon: 'user-check',
			label: __( 'Returning', 'burst-statistics' )
		}
	},
	sales: {
		'': {
			type: '',
			icon: 'user',
			label: __( 'All visits (default)', 'burst-statistics' )
		},
		include: {
			type: 'include',
			icon: 'shopping-cart',
			label: __( 'Visits with an order', 'burst-statistics' )
		},
		exclude: {
			type: 'exclude',
			icon: 'user',
			label: __( 'Visits without an order', 'burst-statistics' )
		}
	},
	entry_exit_pages: {
		'': {
			type: '',
			icon: 'user',
			label: __( 'All pages', 'burst-statistics' )
		},
		entry: {
			type: 'entry',
			icon: 'user-plus',
			label: __( 'Entry', 'burst-statistics' )
		},
		exit: {
			type: 'exit',
			icon: 'user-check',
			label: __( 'Exit', 'burst-statistics' )
		}
	},
	status: {
		all: {
			type: 'all',
			icon: 'total',
			label: __( 'All statuses', 'burst-statistics' )
		},
		'200': {
			type: '200',
			icon: 'circle-check',
			label: __( 'OK', 'burst-statistics' )
		},
		'404': {
			type: '404',
			icon: 'file-disabled',
			label: __( 'Not Found', 'burst-statistics' )
		}
	},

	// Fallback for any other boolean filters.
	fallback: {
		'': {
			type: '',
			icon: 'user',
			label: __( 'All visitors (default)', 'burst-statistics' ),
			description: __(
				'Show all visitors without filtering',
				'burst-statistics'
			)
		},
		include: {
			type: 'include',
			icon: 'check',
			label: __( 'Include', 'burst-statistics' ),
			description: __(
				'Include visitors matching this criteria',
				'burst-statistics'
			)
		},
		exclude: {
			type: 'exclude',
			icon: 'times',
			label: __( 'Exclude', 'burst-statistics' ),
			description: __(
				'Exclude visitors matching this criteria',
				'burst-statistics'
			)
		}
	}
});

const BooleanFilterSetup: React.FC<BooleanFilterSetupProps> = ({
	filterKey,
	initialValue = '',
	onChange
}) => {
	const [ value, setValue ] = useState<string>( initialValue );

	useEffect( () => {
		setValue( initialValue );
	}, [ initialValue ]);

	const handleChange = ( newValue: string ) => {
		setValue( newValue );
		onChange( newValue );
	};

	const filterOptions = getBooleanFilterOptions();
	const radioOptions = filterOptions[filterKey] ?? filterOptions.fallback;

	return (
		<div className="flex flex-col gap-6">
			{/* Radio Options */}
			<div className="flex flex-col gap-3">
				<label className="block text-sm font-medium text-text-gray">
					{__( 'Filter option', 'burst-statistics' )}
				</label>
				<RadioButtonsInput
					inputId={`${filterKey}-boolean`}
					options={radioOptions}
					value={value}
					onChange={handleChange}
					columns={1}
				/>
			</div>
		</div>
	);
};

export default BooleanFilterSetup;
