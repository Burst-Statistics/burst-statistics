import { __ } from '@wordpress/i18n';
import SiteTableHeader from './SiteTableHeader';
import SiteRow from './SiteRow';
import SiteCard from './SiteCard';
import PhoneRow from './PhoneRow';
import { getSiteListLayout } from './networkOverviewViewModel';
import type { SiteRow as Site, NetworkPrefs, SiteFilter } from './api';
import type { Layout } from './useLayout';

type Props = {
	sites: Site[];
	layout: Layout;
	display: NetworkPrefs['view'];
	view: SiteFilter;
	total: number;
	columns: NetworkPrefs['columns'];
	pinned: number[];
	openSiteId?: number;
	sort: { orderBy: string; order: string };
	pendingSiteIds: number[];
	onSort: ( key: string ) => void;
	onOpen: ( blogId: number, focus?: string ) => void;
	onActivate: ( blogId: number ) => void;
	onRetry: ( blogId: number ) => void;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * Render the list, cards or phone rows using one set of site actions.
 *
 * @param props The current rows, layout and presentation callbacks.
 * @return The selected site presentation.
 */
const SiteList = ({ sites, layout, display, view, total, columns, pinned, openSiteId, sort, pendingSiteIds, onSort, onOpen, onActivate, onRetry, onTogglePin }: Props ) => {
	const { isDesktop, isPhone, sparkWidth, gridCols } = getSiteListLayout( layout, columns );
	const showPageviews = isDesktop && !! columns.pageviews;
	const showSessions = isDesktop && !! columns.sessions;
	if ( 'grid' === display ) {
		return (
			<div className="burst-network-grid grid grid-cols-[repeat(auto-fill,minmax(min(268px,100%),1fr))] gap-4 p-5" role="list" aria-label={__( 'Sites in this network', 'burst-statistics' )}>
				{sites.map( ( site ) => (
					<SiteCard
						key={site.blog_id}
						site={site}
						pinned={pinned.includes( site.blog_id )}
						isOpen={openSiteId === site.blog_id}
						columns={columns}
						onOpen={onOpen}
						onTogglePin={onTogglePin}
					/>
				) )}
			</div>
		);
	}

	if ( isPhone ) {
		return (
			<div role="list" aria-label={__( 'Sites in this network', 'burst-statistics' )}>
				{sites.map( ( site ) => (
					<PhoneRow
						key={site.blog_id}
						site={site}
						pinned={pinned.includes( site.blog_id )}
						isPending={pendingSiteIds.includes( site.blog_id )}
						onOpen={onOpen}
						onRetry={onRetry}
						onTogglePin={onTogglePin}
					/>
				) )}
			</div>
		);
	}

	return (
		<div role="table" aria-label={__( 'Sites in this network', 'burst-statistics' )} aria-rowcount={total}>
			<SiteTableHeader gridCols={gridCols} showPageviews={showPageviews} showSessions={showSessions} orderBy={sort.orderBy} order={sort.order} onSort={onSort} />

			{sites.map( ( site ) => (
				<SiteRow
					key={site.blog_id}
					site={site}
					gridCols={gridCols}
					sparkWidth={sparkWidth}
					showIcons={isDesktop}
					showNextStep={'attention' === view}
					showPageviews={showPageviews}
					showSessions={showSessions}
					pinned={pinned.includes( site.blog_id )}
					isOpen={openSiteId === site.blog_id}
					isPending={pendingSiteIds.includes( site.blog_id )}
					onOpen={onOpen}
					onActivate={onActivate}
					onRetry={onRetry}
					onTogglePin={onTogglePin}
				/>
			) )}
		</div>
	);
};

export default SiteList;
