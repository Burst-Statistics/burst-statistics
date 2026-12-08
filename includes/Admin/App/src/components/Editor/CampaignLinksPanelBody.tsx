import React, { Suspense } from 'react';
import { __ } from '@wordpress/i18n';
import { ArrowRight, Plus } from 'lucide-react';
import type { CampaignLinkRecord } from '@/components/CampaignBuilder/useCampaignLinks';
import { LazyCampaignLinksUpsellCard } from '@/components/CampaignBuilder/lazyCampaignComponents';
import { CampaignLazyErrorBoundary } from '@/components/CampaignBuilder/CampaignLazyErrorBoundary';
import { CampaignLinksList } from './CampaignLinksList';

interface CampaignLinksPanelBodyProps {
	isLicensed: boolean;
	links: CampaignLinkRecord[];
	copiedLinkId: number | null;
	seeAllHref: string;
	onCopyRow: ( link: CampaignLinkRecord ) => void;
	onNewLinkClick: () => void;
}

/**
 * Interior panel body displaying Pro upsell card or saved campaign links list and actions.
 *
 * @param {CampaignLinksPanelBodyProps} props - Component props.
 * @return {JSX.Element} Panel body markup.
 */
export const CampaignLinksPanelBody: React.FC<CampaignLinksPanelBodyProps> = ({
	isLicensed,
	links,
	copiedLinkId,
	seeAllHref,
	onCopyRow,
	onNewLinkClick
}) => {
	if ( ! isLicensed ) {
		return (
			<CampaignLazyErrorBoundary fallback={ null }>
				<Suspense fallback={ null }>
					<LazyCampaignLinksUpsellCard compact />
				</Suspense>
			</CampaignLazyErrorBoundary>
		);
	}

	return (
		<div className="flex flex-col gap-3">
			<CampaignLinksList
				links={ links }
				copiedLinkId={ copiedLinkId }
				onCopyRow={ onCopyRow }
			/>

			<button
				type="button"
				onClick={ onNewLinkClick }
				className="burst-editor-new-campaign-btn flex h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-primary bg-white text-base font-semibold text-green-800 transition-colors hover:bg-green-50"
			>
				<Plus size={ 14 } strokeWidth={ 2.4 } />
				<span>{ __( 'New campaign link', 'burst-statistics' ) }</span>
			</button>

			<a
				href={ seeAllHref }
				target="_blank"
				rel="noopener noreferrer"
				className="flex items-center gap-1 text-sm font-semibold text-green-700! no-underline hover:text-green-800!"
			>
				<span>{ __( 'See all campaigns for this post', 'burst-statistics' ) }</span>
				<ArrowRight size={ 12 } />
			</a>
		</div>
	);
};
