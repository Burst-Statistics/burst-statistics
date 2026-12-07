import { __ } from '@wordpress/i18n';
import clsx from 'clsx';

import type { Summary, SiteFilter } from './api';

/** The filter tabs, in the order the design shows them. */
const TABS = [
	{ key: 'all', label: __( 'All', 'burst-statistics' ) },
	{ key: 'attention', label: __( 'Needs attention', 'burst-statistics' ) },
	{ key: 'growing', label: __( 'Growing', 'burst-statistics' ) },
	{ key: 'dropping', label: __( 'Dropping', 'burst-statistics' ) }
] as const;

type Props = {
	value: SiteFilter;
	counts: Summary['counts'];
	isPhone?: boolean;
	onChange: ( view: SiteFilter ) => void;
};

/**
 * The list's filter tabs.
 *
 * Spaced like the rest of Burst rather than as the design's tight segmented
 * control: each tab is a button with its own padding, the group has a real gap
 * between them, and the count sits in its own pill so a label and its number
 * never run together.
 *
 * @param props          Component props.
 * @param props.value    The selected tab.
 * @param props.counts   How many sites each tab holds.
 * @param props.isPhone  Whether to lay the tabs out two by two, because four in a row do not fit.
 * @param props.onChange Called with the newly selected tab.
 */
const FilterTabs = ({ value, counts, isPhone = false, onChange }: Props ) => (

	<div className={isPhone ? 'basis-full' : 'max-w-full flex-none'}>
		<div
			className={clsx( 'rounded-lg bg-gray-50 p-1', isPhone ? 'grid grid-cols-2 gap-1' : 'flex items-center gap-1 overflow-x-auto' )}
			role="tablist"
			aria-label={__( 'Filter sites', 'burst-statistics' )}
		>
			{/* fallow-ignore-next-line complexity -- One button per tab; the branches only pick classes. */}
			{TABS.map( ( tab ) => {
				const isActive = value === tab.key;
				const count = counts?.[tab.key] ?? 0;
				const isAlert = 'attention' === tab.key && 0 < count;

				return (
					<button
						key={tab.key}
						type="button"
						role="tab"
						aria-selected={isActive}
						onClick={() => onChange( tab.key )}
						className={clsx(
							'flex items-center gap-2 whitespace-nowrap rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
							isPhone && 'justify-between',
							isActive ?
								'bg-white text-text-black shadow-sm' :
								'text-text-gray hover:text-text-black'
						)}
					>
						{tab.label}
						<span
							className={clsx(
								'inline-flex min-w-[20px] items-center justify-center rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums',
								isAlert ? 'bg-red-500 text-white' : 'bg-gray-100 text-text-gray'
							)}
						>
							{count}
						</span>
					</button>
				);
			})}
		</div>
	</div>
);

export default FilterTabs;
