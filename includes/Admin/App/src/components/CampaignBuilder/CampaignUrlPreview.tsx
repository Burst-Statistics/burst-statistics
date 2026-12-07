import React from 'react';
import { __ } from '@wordpress/i18n';
import type { CampaignQueryPart } from './campaignUrl';

interface CampaignUrlPreviewProps {
	cleanBase: string;
	fragment: string;
	queryParts: CampaignQueryPart[];
}

/**
 * Monospace syntax-highlighted live preview of the assembled campaign URL.
 *
 * @param {CampaignUrlPreviewProps} props - Component props.
 * @return {JSX.Element} URL preview box.
 */
export const CampaignUrlPreview: React.FC<CampaignUrlPreviewProps> = ({
	cleanBase,
	fragment,
	queryParts
}) => (
	<div className="flex flex-col gap-1.5">
		<div className="text-base font-semibold text-text-black">
			{ __( 'Your link', 'burst-statistics' ) }
		</div>
		<div className="break-all rounded-md border border-gray-200 bg-gray-50 px-3 py-2.5 font-mono text-sm leading-[18px] text-text-gray">
			<span className="text-text-black">{ cleanBase }</span>
			{ queryParts.map( ( part ) => (
				<React.Fragment key={ part.key }>
					<span>{ part.sep }</span>
					<span className="text-text-gray">{ `${ part.key }=` }</span>
					<span className="font-semibold text-green-800">{ part.val }</span>
				</React.Fragment>
			) ) }
			{ fragment && (
				<span className="text-text-gray">{ fragment }</span>
			) }
		</div>
	</div>
);
