import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Check, Copy } from 'lucide-react';
import { formatNumber } from '@/utils/numberFormat';
import { getPresetDisplayLabel } from '@/components/CampaignBuilder/campaignUrl';
import type { CampaignLinkRecord } from '@/components/CampaignBuilder/useCampaignLinks';

interface CampaignLinksListProps {
	links: CampaignLinkRecord[];
	copiedLinkId: number | null;
	onCopyRow: ( link: CampaignLinkRecord ) => void;
}

/**
 * List of created campaign links with visitor counts and per-row copy actions.
 *
 * @param {CampaignLinksListProps} props - Component props.
 * @return {JSX.Element} Saved links card or onboarding empty-state message.
 */
export const CampaignLinksList: React.FC<CampaignLinksListProps> = ({
	links,
	copiedLinkId,
	onCopyRow
}) => {
	if ( 0 === links.length ) {
		return (
			<p className="m-0 text-sm leading-4 text-text-gray">
				{ __( 'Create tagged links to track visitors from newsletters or social posts.', 'burst-statistics' ) }
			</p>
		);
	}

	return (
		<div className="flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white">
			{ links.map( ( link, idx ) => {
				const presetLabel = getPresetDisplayLabel( link.preset, link.source );
				const sourceMedium = `${ link.source || '—' } / ${ link.medium || '—' }`;
				const rowBorder = idx < links.length - 1 ? 'border-b border-gray-100' : '';
				const isCopied = copiedLinkId === link.id;
				const copyLabel = sprintf(

					/* translators: %s is the channel preset or source label. */
					__( 'Copy %s link', 'burst-statistics' ),
					presetLabel
				);

				return (
					<div
						key={ link.id }
						className={ `flex items-center gap-2 py-2.5 pr-1.5 pl-3 ${ rowBorder }` }
					>
						<div className="min-w-0 flex-1">
							<div className="truncate text-base font-semibold text-text-black">
								{ presetLabel }
							</div>
							<div className="truncate text-sm text-text-gray">
								{ sourceMedium }
							</div>
						</div>
						<div className="shrink-0 text-right">
							<div className="text-base font-semibold text-text-black">
								{ formatNumber( link.visitors, 0, false ) }
							</div>
							<div className="text-[11px] text-text-gray">
								{ _n( 'visitor', 'visitors', link.visitors, 'burst-statistics' ) }
							</div>
						</div>
						<button
							type="button"
							aria-label={ copyLabel }
							onClick={ () => onCopyRow( link ) }
							className="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-text-gray transition-colors hover:bg-gray-100 hover:text-text-black"
						>
							{ isCopied ? (
								<Check size={ 16 } className="text-green-700" />
							) : (
								<Copy size={ 16 } />
							) }
						</button>
					</div>
				);
			}) }
		</div>
	);
};
