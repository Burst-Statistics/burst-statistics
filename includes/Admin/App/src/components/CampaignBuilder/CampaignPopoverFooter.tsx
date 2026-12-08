import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { ArrowRight, ChevronDown, ChevronRight } from 'lucide-react';
import { formatNumber } from '@/utils/numberFormat';
import { cleanUtmValue, getCampaignDashboardUrl } from './campaignUrl';
import type { CampaignLinkRecord } from './useCampaignLinks';
import { CampaignPopoverLinksList } from './CampaignPopoverLinksList';

interface CampaignFooterLinksConfig {
	links: CampaignLinkRecord[];
	linksExpanded: boolean;
	editingLinkId: number | null;
	copiedRowId: number | null;
	deletingId: number | null;
	onToggleLinks: () => void;
	onEditLink: ( link: CampaignLinkRecord ) => void;
	onCopyRow: ( link: CampaignLinkRecord ) => void;
	onDeleteLink: ( link: CampaignLinkRecord ) => Promise<boolean>;
}

interface CampaignPopoverFooterProps {
	postId: number;
	linksConfig: CampaignFooterLinksConfig;
	summaryCount: number;
	summaryVisitors: number;
	effectiveCampaign: string;
	showMetaFooter?: boolean;
	onViewCampaigns?: ( campaign: string ) => void;
}

/**
 * Format localized summary count label for earlier post links and distinct visitors.
 *
 * @param {number} linksCount    - Count of created campaign links.
 * @param {number} visitorsCount - Distinct visitors across those links.
 * @return {string} Formatted footer summary text.
 */
function formatSummaryLabel( linksCount: number, visitorsCount: number ): string {
	const linksPart = sprintf(

		/* translators: %d is the count of previously created campaign links for this post. */
		_n( '%d earlier link', '%d earlier links', linksCount, 'burst-statistics' ),
		linksCount
	);
	const visitorsPart = sprintf(

		/* translators: %s is the formatted visitor count across earlier links. */
		_n( '%s visitor', '%s visitors', visitorsCount, 'burst-statistics' ),
		formatNumber( visitorsCount, 0, false )
	);

	return `${ linksPart } · ${ visitorsPart }`;
}

/**
 * Render the left-hand footer summary or collapsible existing-links toggle.
 */
function renderSummaryLeft(
	postId: number,
	hasLinks: boolean,
	linksExpanded: boolean,
	summaryCount: number,
	summaryVisitors: number,
	onToggleLinks: () => void
): React.ReactNode {
	if ( hasLinks ) {
		return (
			<button
				type="button"
				aria-expanded={ linksExpanded }
				onClick={ onToggleLinks }
				className="flex cursor-pointer items-center gap-1.5 border-0 bg-transparent p-0 text-sm font-medium text-text-gray transition-colors hover:text-text-black"
			>
				{ linksExpanded ? (
					<ChevronDown size={ 14 } aria-hidden="true" />
				) : (
					<ChevronRight size={ 14 } aria-hidden="true" />
				) }
				<span>{ formatSummaryLabel( summaryCount, summaryVisitors ) }</span>
			</button>
		);
	}

	return (
		<span>
			{ 0 < postId ?
				formatSummaryLabel( summaryCount, summaryVisitors ) :
				__( 'Custom site URL', 'burst-statistics' ) }
		</span>
	);
}

/**
 * Render the "View in Campaigns" deep link as a dashboard callback button or external link.
 */
function renderViewInCampaignsAction(
	effectiveCampaign: string,
	onViewCampaigns?: ( campaign: string ) => void
): React.ReactNode {
	const cleanCampaign = cleanUtmValue( effectiveCampaign );
	if ( onViewCampaigns ) {
		return (
			<button
				type="button"
				onClick={ () => onViewCampaigns( cleanCampaign ) }
				className="flex cursor-pointer items-center gap-1 border-0 bg-transparent p-0 text-sm font-semibold text-green-700! hover:text-green-800!"
			>
				<span>{ __( 'View in Campaigns', 'burst-statistics' ) }</span>
				<ArrowRight size={ 13 } />
			</button>
		);
	}

	const base = window.burst_settings?.dashboard_url || 'admin.php?page=burst';
	const campaignsHref = getCampaignDashboardUrl( String( base ), cleanCampaign );
	return (
		<a
			href={ campaignsHref }
			target="_blank"
			rel="noopener noreferrer"
			className="flex items-center gap-1 text-sm font-semibold text-green-700! no-underline hover:text-green-800!"
		>
			<span>{ __( 'View in Campaigns', 'burst-statistics' ) }</span>
			<ArrowRight size={ 13 } />
		</a>
	);
}

/**
 * Render the expanded saved links drawer when links exist and the drawer is open.
 */
function renderExpandedLinksDrawer(
	hasLinks: boolean,
	linksConfig: CampaignFooterLinksConfig
): React.ReactNode {
	if ( ! hasLinks || ! linksConfig.linksExpanded ) {
		return null;
	}
	return (
		<CampaignPopoverLinksList
			links={ linksConfig.links }
			editingLinkId={ linksConfig.editingLinkId }
			copiedRowId={ linksConfig.copiedRowId }
			deletingId={ linksConfig.deletingId }
			onEditLink={ linksConfig.onEditLink }
			onCopyRow={ linksConfig.onCopyRow }
			onDeleteLink={ linksConfig.onDeleteLink }
		/>
	);
}

/**
 * Popover footer showing earlier link summary, collapsible saved links list, and "View in Campaigns" deep link.
 *
 * @param {CampaignPopoverFooterProps} props - Component props.
 * @return {JSX.Element|null} Popover footer strip or null when empty without meta footer.
 */
export const CampaignPopoverFooter: React.FC<CampaignPopoverFooterProps> = ({
	postId,
	linksConfig,
	summaryCount,
	summaryVisitors,
	effectiveCampaign,
	showMetaFooter = true,
	onViewCampaigns
}) => {
	const hasLinks = 0 < postId && 0 < linksConfig.links.length;
	if ( ! showMetaFooter && ! hasLinks ) {
		return null;
	}

	const rightAction = showMetaFooter ? renderViewInCampaignsAction( effectiveCampaign, onViewCampaigns ) : null;

	return (
		<div className="border-t border-gray-200 bg-gray-50">
			<div className="flex items-center justify-between gap-3 px-5 py-3 text-sm text-text-gray">
				{ renderSummaryLeft(
					postId,
					hasLinks,
					linksConfig.linksExpanded,
					summaryCount,
					summaryVisitors,
					linksConfig.onToggleLinks
				) }
				{ rightAction }
			</div>
			{ renderExpandedLinksDrawer( hasLinks, linksConfig ) }
		</div>
	);
};
