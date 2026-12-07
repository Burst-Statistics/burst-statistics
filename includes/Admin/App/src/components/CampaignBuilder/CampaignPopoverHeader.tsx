import React from 'react';
import { __ } from '@wordpress/i18n';
import { Link2, X } from 'lucide-react';

interface CampaignPopoverHeaderProps {
	onClose: () => void;
}

/**
 * Popover header displaying Campaign link icon, title, subtitle, and Close action.
 *
 * @param {CampaignPopoverHeaderProps} props - Component props.
 * @return {JSX.Element} Popover header element.
 */
export const CampaignPopoverHeader: React.FC<CampaignPopoverHeaderProps> = ({ onClose }) => (
	<div className="flex items-start gap-3 px-5 pt-4 pb-2 pr-2.5">
		<div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px] bg-green-50 text-green-700">
			<Link2 size={ 18 } />
		</div>
		<div className="min-w-0 flex-1 pt-0.5">
			<div className="text-[15px] leading-5 font-semibold text-text-black">
				{ __( 'Campaign link', 'burst-statistics' ) }
			</div>
			<div className="mt-0.5 text-sm leading-4 text-text-gray">
				{ __( 'Visits from this link show up in Burst under Campaigns.', 'burst-statistics' ) }
			</div>
		</div>
		<button
			type="button"
			aria-label={ __( 'Close', 'burst-statistics' ) }
			onClick={ onClose }
			className="-mt-1.5 flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-text-gray transition-colors hover:bg-gray-100 hover:text-text-black"
		>
			<X size={ 18 } />
		</button>
	</div>
);
