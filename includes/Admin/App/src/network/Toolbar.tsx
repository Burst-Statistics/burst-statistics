import { useState, useEffect, useRef, type RefObject } from 'react';
import { __ } from '@wordpress/i18n';
import CheckboxGroupInput from '@/components/Inputs/CheckboxGroupInput';

import Icon from '@/utils/Icon';
import FilterTabs from './FilterTabs';
import type { Summary, NetworkPrefs, SiteFilter } from './api';

/**
 * The optional columns the popover offers, with their labels.
 *
 * Sales is not offered yet: each site records revenue in its own currency, and
 * the network page does not know which one, so a figure here could not say
 * what it is in.
 */
const COLUMN_LABELS: Record<string, string> = {
	pageviews: __( 'Pageviews', 'burst-statistics' ),
	sessions: __( 'Sessions', 'burst-statistics' )
};

type Props = {
	view: SiteFilter;
	counts: Summary['counts'];
	search: string;
	searchRef: RefObject<HTMLInputElement>;
	density: NetworkPrefs['density'];
	display: NetworkPrefs['view'];
	columns: Record<string, boolean>;
	showDeskTools: boolean;
	isExporting: boolean;
	onView: ( view: SiteFilter ) => void;
	onSearch: ( search: string ) => void;
	onPrefs: ( changes: Partial<NetworkPrefs> ) => void;
	onExport: () => void;
};

/**
 * The bar above the list: filter tabs, search, and the view controls.
 *
 * @param props               Component props.
 * @param props.view          The selected filter tab.
 * @param props.counts        How many sites each tab holds.
 * @param props.search        The search term.
 * @param props.searchRef     The search field, so "/" can focus it.
 * @param props.density       The row density.
 * @param props.display       List or grid.
 * @param props.columns       Which optional columns are on.
 * @param props.showDeskTools Whether there is room for the view controls.
 * @param props.isExporting   Whether a CSV download is being prepared.
 * @param props.onView        Select a filter tab.
 * @param props.onSearch      Change the search term.
 * @param props.onPrefs       Store a preference.
 * @param props.onExport      Download the current view as CSV.
 */
// fallow-ignore-next-line complexity -- The bar of controls; the branches hide the desktop-only ones.
const Toolbar = ({
	view,
	counts,
	search,
	searchRef,
	density,
	display,
	columns,
	showDeskTools,
	isExporting,
	onView,
	onSearch,
	onPrefs,
	onExport
}: Props ) => {
	const [ columnsOpen, setColumnsOpen ] = useState( false );
	const popover = useRef<HTMLDivElement>( null );

	// Close the columns popover on a click elsewhere, as every Burst popover does.
	useEffect( () => {
		if ( ! columnsOpen ) {
			return;
		}

		const onClick = ( event: MouseEvent ) => {
			if ( ! popover.current?.contains( event.target as Node ) ) {
				setColumnsOpen( false );
			}
		};

		document.addEventListener( 'mousedown', onClick );
		return () => document.removeEventListener( 'mousedown', onClick );
	}, [ columnsOpen ]);

	return (
		<div className="burst-network-toolbar flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-3.5 pr-4 pl-5 network-phone:p-3">
			<FilterTabs value={view} counts={counts} isPhone={! showDeskTools} onChange={onView} />

			<div className="burst-network-tools flex min-w-0 flex-auto flex-wrap items-center justify-end gap-2 network-phone:w-full">
				<label className="burst-network-search relative flex min-w-30 flex-[0_1_240px] items-center network-phone:flex-1">
					<span className="sr-only">{__( 'Search sites', 'burst-statistics' )}</span>
					<span className="pointer-events-none absolute left-2.5 text-text-gray-light" aria-hidden="true">
						<Icon name="search" size={16} color="currentColor" />
					</span>
					<input
						className="h-8.5 w-full rounded-lg border border-gray-200 bg-white pr-8 pl-8 text-sm text-text-black placeholder:text-text-gray-light focus:border-blue focus:ring-2 focus:ring-blue-100 focus:outline-none"
						ref={searchRef}
						type="search"
						placeholder={__( 'Search sites', 'burst-statistics' )}
						value={search}
						onChange={( event ) => onSearch( event.target.value )}
					/>
					{'' === search && <span className="burst-network-kbd pointer-events-none absolute right-2 rounded border border-gray-200 bg-gray-100 px-1.5 text-[11px] leading-4 font-semibold text-text-gray-light network-phone:hidden" aria-hidden="true">/</span>}
				</label>

				{showDeskTools && (
					<>
						<div className="flex rounded-lg border border-gray-200 bg-white" role="group" aria-label={__( 'View', 'burst-statistics' )}>
							<button
								type="button"
								className="grid h-8 w-8.5 place-items-center text-text-gray-light first:rounded-l-lg last:rounded-r-lg hover:text-text-black aria-pressed:bg-gray-100 aria-pressed:text-text-black [&+button]:border-l [&+button]:border-gray-200"
								aria-label={__( 'List view', 'burst-statistics' )}
								onClick={() => onPrefs({ view: 'list' })}
								title={__( 'List', 'burst-statistics' )}
								aria-pressed={'grid' !== display}
							>
								<svg className="block size-4 shrink-0 fill-none stroke-current [stroke-width:1.75] [stroke-linecap:round] [stroke-linejoin:round]" viewBox="0 0 24 24" aria-hidden="true">
									<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />
								</svg>
							</button>
							<button
								type="button"
								className="grid h-8 w-8.5 place-items-center text-text-gray-light first:rounded-l-lg last:rounded-r-lg hover:text-text-black aria-pressed:bg-gray-100 aria-pressed:text-text-black [&+button]:border-l [&+button]:border-gray-200"
								aria-label={__( 'Grid view', 'burst-statistics' )}
								onClick={() => onPrefs({ view: 'grid' })}
								title={__( 'Grid', 'burst-statistics' )}
								aria-pressed={'grid' === display}
							>
								<svg className="block size-4 shrink-0 fill-none stroke-current [stroke-width:1.75] [stroke-linecap:round] [stroke-linejoin:round]" viewBox="0 0 24 24" aria-hidden="true">
									<rect x="3" y="3" width="7" height="7" rx="1" /><rect x="14" y="3" width="7" height="7" rx="1" /><rect x="3" y="14" width="7" height="7" rx="1" /><rect x="14" y="14" width="7" height="7" rx="1" />
								</svg>
							</button>
						</div>

						{'grid' !== display && (
							<div className="flex rounded-lg border border-gray-200 bg-white" role="group" aria-label={__( 'Row density', 'burst-statistics' )}>
								<button
									type="button"
									className="grid h-8 w-8.5 place-items-center text-text-gray-light first:rounded-l-lg last:rounded-r-lg hover:text-text-black aria-pressed:bg-gray-100 aria-pressed:text-text-black [&+button]:border-l [&+button]:border-gray-200"
									aria-label={__( 'Comfortable rows', 'burst-statistics' )}
									onClick={() => onPrefs({ density: 'comfortable' })}
									title={__( 'Comfortable', 'burst-statistics' )}
									aria-pressed={'compact' !== density}
								>
									<svg className="block size-4 shrink-0 fill-none stroke-current [stroke-width:1.75] [stroke-linecap:round] [stroke-linejoin:round]" viewBox="0 0 24 24" aria-hidden="true">
										<rect x="3" y="4" width="18" height="7" rx="1.5" /><rect x="3" y="13" width="18" height="7" rx="1.5" />
									</svg>
								</button>
								<button
									type="button"
									className="grid h-8 w-8.5 place-items-center text-text-gray-light first:rounded-l-lg last:rounded-r-lg hover:text-text-black aria-pressed:bg-gray-100 aria-pressed:text-text-black [&+button]:border-l [&+button]:border-gray-200"
									aria-label={__( 'Compact rows', 'burst-statistics' )}
									onClick={() => onPrefs({ density: 'compact' })}
									title={__( 'Compact', 'burst-statistics' )}
									aria-pressed={'compact' === density}
								>
									<svg className="block size-4 shrink-0 fill-none stroke-current [stroke-width:1.75] [stroke-linecap:round] [stroke-linejoin:round]" viewBox="0 0 24 24" aria-hidden="true">
										<path d="M3 5h18M3 10h18M3 15h18M3 20h18" />
									</svg>
								</button>
							</div>
						)}

						<div className="burst-network-relpop relative" ref={popover}>
							<button
								type="button"
								className="grid size-8.5 place-items-center rounded-lg border border-gray-200 bg-white text-text-gray hover:border-gray-400 hover:text-text-black disabled:cursor-not-allowed disabled:opacity-50 aria-expanded:bg-gray-100"
								aria-label={__( 'Choose columns', 'burst-statistics' )}
								onClick={() => setColumnsOpen( ! columnsOpen )}
								title={__( 'Columns', 'burst-statistics' )}
								aria-expanded={columnsOpen}
							>
								<svg className="block size-4 shrink-0 fill-none stroke-current [stroke-width:1.75] [stroke-linecap:round] [stroke-linejoin:round]" viewBox="0 0 24 24" aria-hidden="true">
									<rect x="3" y="3" width="18" height="18" rx="2" /><path d="M9 3v18M15 3v18" />
								</svg>
							</button>

							{columnsOpen && (
								<div className="burst-network-pop absolute top-full right-0 z-30 mt-1.5 min-w-55 rounded-lg border border-gray-200 bg-white p-1.5 shadow-lg">
									<div className="burst-network-pop-label px-2.5 pt-2 pb-1 text-xs text-text-gray-light">{__( 'Optional columns', 'burst-statistics' )}</div>
									{Object.entries( COLUMN_LABELS ).map( ([ key, label ]) => (
										<div key={key} className="burst-network-pop-check rounded-md px-2.5 py-2 text-sm hover:bg-gray-100">
											<CheckboxGroupInput
												id={`burst-network-column-${key}`}
												label={label}
												options={{ true: label }}
												value={!! columns[key]}
												onChange={( checked: boolean ) => onPrefs({ columns: { ...columns, [key]: checked } })}
											/>
										</div>
									) )}
									<div className="burst-network-pop-note mt-1 border-t border-gray-100 px-2.5 pt-1.5 pb-1 text-xs text-text-gray-light">{__( 'Saved for your account', 'burst-statistics' )}</div>
								</div>
							)}
						</div>

						<button
							type="button"
							className="grid size-8.5 place-items-center rounded-lg border border-gray-200 bg-white text-text-gray hover:border-gray-400 hover:text-text-black disabled:cursor-not-allowed disabled:opacity-50"
							aria-label={__( 'Export this list as CSV', 'burst-statistics' )}
							onClick={onExport}
							disabled={isExporting}
							title={__( 'Export this list as CSV', 'burst-statistics' )}
						>
							<svg className="block size-4 shrink-0 fill-none stroke-current [stroke-width:1.75] [stroke-linecap:round] [stroke-linejoin:round]" viewBox="0 0 24 24" aria-hidden="true">
								<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M12 15V3" /><polyline points="7 10 12 15 17 10" />
							</svg>
						</button>
					</>
				)}
			</div>
		</div>
	);
};

export default Toolbar;
