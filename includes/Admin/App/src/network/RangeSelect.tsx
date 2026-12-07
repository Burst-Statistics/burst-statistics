import { useState, useRef, useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';

/**
 * How each stored range reads.
 *
 * The overview offers these five and nothing else: a snapshot row exists per
 * range, and a custom range has none, because unique visitors cannot be added
 * up from the ranges that are stored.
 */
const RANGE_LABELS: Record<string, string> = {
	'7d': __( 'Last 7 days', 'burst-statistics' ),
	'30d': __( 'Last 30 days', 'burst-statistics' ),
	'90d': __( 'Last 90 days', 'burst-statistics' ),
	this_month: __( 'This month', 'burst-statistics' ),
	last_month: __( 'Last month', 'burst-statistics' )
};

type Props = {
	ranges: string[];
	value: string;
	onChange: ( range: string ) => void;
};

/**
 * The overview's range picker.
 *
 * Built to the same shape as the dashboard's date button — bordered white
 * pill, calendar icon, a quiet label over the value, chevron — so the two
 * pages read as one product. The dashboard's own DateRange cannot be reused
 * as it stands: it models an arbitrary start and end date, while this page has
 * five fixed ranges.
 *
 * @param props          Component props.
 * @param props.ranges   The range keys the page offers.
 * @param props.value    The selected range key.
 * @param props.onChange Called with the newly selected key.
 */
// fallow-ignore-next-line complexity -- Popover with its outside-click and key handling.
const RangeSelect = ({ ranges, value, onChange }: Props ) => {
	const [ isOpen, setIsOpen ] = useState( false );
	const wrapper = useRef<HTMLDivElement>( null );

	// Close on a click elsewhere or on Escape, as every other Burst popover does.
	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}

		const onClick = ( event: MouseEvent ) => {
			if ( ! wrapper.current?.contains( event.target as Node ) ) {
				setIsOpen( false );
			}
		};
		const onKey = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				setIsOpen( false );
			}
		};

		document.addEventListener( 'mousedown', onClick );
		document.addEventListener( 'keydown', onKey );

		return () => {
			document.removeEventListener( 'mousedown', onClick );
			document.removeEventListener( 'keydown', onKey );
		};
	}, [ isOpen ]);

	return (
		<div className="relative" ref={wrapper}>
			<button
				type="button"
				className={clsx(
					'burst-date-button flex min-w-[200px] items-center gap-2 rounded-md border px-3 py-1 shadow-sm transition-all duration-200',
					isOpen ?
						'border-green-300 bg-white shadow-md ring-1 ring-green-300' :
						'border-gray-300 bg-white hover:bg-gray-50'
				)}
				onClick={() => setIsOpen( ! isOpen )}
				aria-haspopup="listbox"
				aria-expanded={isOpen}
			>
				<Icon name="calendar" size={20} className="text-text-gray-light" />

				<span className="flex flex-col px-2">
					<span className="w-full text-left text-xs text-text-gray">
						{__( 'Date range', 'burst-statistics' )}
					</span>
					<span className="w-full text-left text-sm font-medium text-text-gray">
						{RANGE_LABELS[value] ?? value}
					</span>
				</span>

				<span className="ml-auto flex shrink-0 text-text-gray" aria-hidden="true">
					<Icon name="chevron-down" color="currentColor" />
				</span>
			</button>

			{isOpen && (
				<div
					className="absolute top-full left-0 z-50 mt-2 w-full min-w-[200px] rounded-md border border-gray-200 bg-white p-1 shadow-lg"
					role="listbox"
				>
					{ranges.map( ( range ) => (
						<button
							key={range}
							type="button"
							role="option"
							aria-selected={range === value}
							className={clsx(
								'flex w-full items-center justify-between gap-3 rounded px-3 py-2 text-left text-sm',
								range === value ?
									'bg-gray-50 font-semibold text-text-black' :
									'text-text-gray hover:bg-gray-50 hover:text-text-black'
							)}
							onClick={() => {
								onChange( range );
								setIsOpen( false );
							}}
						>
							<span>{RANGE_LABELS[range] ?? range}</span>
							{range === value && <Icon name="check" size={14} color="green" />}
						</button>
					) )}

					<p className="border-t border-gray-100 px-3 pb-1 pt-2 text-xs text-text-gray-light">
						{__( 'Compared with the previous period of the same length', 'burst-statistics' )}
					</p>
				</div>
			)}
		</div>
	);
};

export { RANGE_LABELS };
export default RangeSelect;
