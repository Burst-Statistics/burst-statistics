import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatNumber } from '@/utils/numberFormat';

interface CampaignsBlockFooterNoticeProps {
	createdCount: number;
	activeCampaignFilter?: string;
	onShowAllCampaigns?: () => void;
}

/**
 * Format summary text for created links in the Campaigns block footer.
 *
 * @param {number} createdCount         - Number of created campaign links.
 * @param {string} activeCampaignFilter - Active utm_campaign filter, if any.
 * @return {string} Localized summary label.
 */
function formatFooterSummary( createdCount: number, activeCampaignFilter: string ): string {
	if ( 0 >= createdCount ) {
		return __( 'Filtered to selected campaign', 'burst-statistics' );
	}

	const countText = formatNumber( createdCount, 0, false );
	if ( '' !== activeCampaignFilter ) {
		return sprintf(

			/* translators: %s is the formatted number of created links for the filtered campaign. */
			_n( '%s link created in Burst for this campaign', '%s links created in Burst for this campaign', createdCount, 'burst-statistics' ),
			countText
		);
	}

	return sprintf(

		/* translators: %s is the formatted total number of created campaign links. */
		_n( '%s link created in Burst', '%s links created in Burst', createdCount, 'burst-statistics' ),
		countText
	);
}

/**
 * Footer summary line for created campaign links with quick reset when filtered.
 *
 * @param {CampaignsBlockFooterNoticeProps} props - Component props.
 * @return {JSX.Element|null} Footer summary row.
 */
export const CampaignsBlockFooterNotice: React.FC<CampaignsBlockFooterNoticeProps> = ({
	createdCount,
	activeCampaignFilter = '',
	onShowAllCampaigns
}) => {
	if ( 0 >= createdCount && '' === activeCampaignFilter ) {
		return null;
	}

	const showReset = Boolean( '' !== activeCampaignFilter && onShowAllCampaigns );

	return (
		<div className="flex items-center justify-between gap-4 border-t border-gray-100 bg-gray-50/70 px-6 py-3 text-sm text-text-gray">
			<span>
				{ formatFooterSummary( createdCount, activeCampaignFilter ) }
			</span>
			{ showReset && (
				<button
					type="button"
					onClick={ onShowAllCampaigns }
					className="cursor-pointer border-0 bg-transparent p-0 text-sm font-semibold text-green-700 hover:text-green-800"
				>
					{ __( 'Show all campaigns', 'burst-statistics' ) }
				</button>
			) }
		</div>
	);
};
