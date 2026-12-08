import { useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';
import { Block } from '@/components/Blocks/Block';
import useLayout from './useLayout';
import useNetworkSites from './useNetworkSites';
import useSiteDrawer from './useSiteDrawer';
import useNetworkShortcuts from './useNetworkShortcuts';
import { getNetworkHeading, getSiteListFooter, SITES_PER_PAGE } from './networkOverviewViewModel';
import { RANGE_LABELS } from './RangeSelect';
import NetworkOverviewHeader from './NetworkOverviewHeader';
import NetworkSummary from './NetworkSummary';
import SiteListFeedback from './SiteListFeedback';
import Toolbar from './Toolbar';
import SiteList from './SiteList';
import Pager from './Pager';
import SiteDrawer from './SiteDrawer';

/** Compose network data, navigation and presentation without owning their effects. */
// fallow-ignore-next-line complexity -- Page composition; request state and policy decisions live in dedicated hooks and view-model helpers.
const NetworkOverview = () => {
	const root = useRef<HTMLDivElement>( null );
	const searchRef = useRef<HTMLInputElement>( null );
	const layout = useLayout( root );
	const {
		config, query, data, isLoading, isError, isFetching, isPlaceholderData,
		view, page, search, debouncedSearch, columns, pinned, density, display, isExporting, sortOrder, pendingSiteIds,
		selectView, resetFilters, setPage, setSearch, savePrefs, rowAction, togglePin, sortBy, exportCsv
	} = useNetworkSites();
	const sites = data?.data ?? [];
	const summary = data?.summary;
	const total = summary?.total ?? 0;
	const pageCount = Math.max( 1, Math.ceil( total / SITES_PER_PAGE ) );
	const rangeLabel = RANGE_LABELS[query.range_key] ?? query.range_key;
	const { title, subtitle, isFirstRun, attention } = getNetworkHeading( summary );
	const footText = getSiteListFooter( total, page, pageCount );
	const isPhone = 'phone' === layout;
	const { openSite, isOpen, focus, open, close } = useSiteDrawer( sites, query, isPlaceholderData );
	useNetworkShortcuts( searchRef, isOpen, close, setSearch );

	return (
		<div
			ref={root}
			className={clsx( 'burst-network relative min-h-screen bg-gray-50 text-sm leading-normal text-text-black antialiased motion-reduce:[&_*]:animate-none motion-reduce:[&_*]:transition-none', `is-${layout}`, 'compact' === density && 'is-compact' )}
		>
			<div className="burst-network-wrap mx-auto flex max-w-[1240px] flex-col gap-6 px-8 pt-8 pb-18 network-tablet:gap-5 network-tablet:px-4 network-tablet:pt-6 network-phone:gap-4 network-phone:px-4 network-phone:pt-5">
				<NetworkOverviewHeader networkName={config.network_name} siteCount={config.site_count} title={title} subtitle={subtitle} ranges={config.ranges} rangeKey={query.range_key} onRangeChange={( range ) => {
					savePrefs({ range_key: range });
					setPage( 0 );
				}} />

				<NetworkSummary summary={summary} isFirstRun={isFirstRun} attention={attention} rangeLabel={rangeLabel} onOpen={open} />

				<Block className="burst-network-card burst-network-list overflow-visible" aria-label={__( 'Sites', 'burst-statistics' )} aria-busy={isFetching || search !== debouncedSearch}>
					<Toolbar
						view={view}
						counts={summary?.counts ?? { all: 0, attention: 0, growing: 0, dropping: 0 }}
						search={search}
						searchRef={searchRef}
						density={density}
						display={display}
						columns={columns}
						showDeskTools={! isPhone}
						isExporting={isExporting}
						onView={selectView}
						onSearch={setSearch}
						onPrefs={savePrefs}
						onExport={exportCsv}
					/>

					<SiteListFeedback isLoading={isLoading} isError={isError} hasSites={0 < sites.length} search={debouncedSearch} view={view} onReset={resetFilters} />

					{0 < sites.length && (
						<SiteList
							sites={sites}
							layout={layout}
							display={display}
							view={view}
							total={total}
							columns={columns}
							pinned={pinned}
							openSiteId={openSite?.blog_id}
							sort={{ orderBy: query.order_by, order: sortOrder }}
							pendingSiteIds={pendingSiteIds}
							onSort={sortBy}
							onOpen={open}
							onActivate={( blogId ) => rowAction( 'network_activate_site', blogId )}
							onRetry={( blogId ) => rowAction( 'network_refresh_site', blogId )}
							onTogglePin={togglePin}
						/>
					)}

					<div className="burst-network-foot flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-xs text-text-gray-light">
						<span className="num tabular-nums">{footText}</span>
						{1 < pageCount && <Pager page={page} pageCount={pageCount} onChange={setPage} />}
						<span>
							{sprintf(

								/* translators: %s: the date range, e.g. "last 30 days". */
								__( 'Visitors per site over the %s', 'burst-statistics' ),
								rangeLabel.toLowerCase()
							)}
						</span>
					</div>
				</Block>
			</div>

			<SiteDrawer
				site={openSite}
				rangeKey={query.range_key}
				rangeLabel={rangeLabel}
				focus={focus}
				pinned={null !== openSite && pinned.includes( openSite.blog_id )}
				isPending={null !== openSite && pendingSiteIds.includes( openSite.blog_id )}
				onClose={close}
				onActivate={( blogId ) => rowAction( 'network_activate_site', blogId )}
				onTogglePin={togglePin}
			/>
		</div>
	);
};

export default NetworkOverview;
