import React from 'react';
import { __ } from '@wordpress/i18n';
import { Link2, X } from 'lucide-react';
import { burst_get_website_url } from '@/utils/lib';

interface CampaignLinksUpsellCardProps {
	onClose?: () => void;
	compact?: boolean;
}

/**
 * Upsell card displayed inside unlicensed Pro installs for Campaign URL Builder entry points.
 *
 * @param {CampaignLinksUpsellCardProps} props - Component props.
 * @return {JSX.Element} Upsell card.
 */
export const CampaignLinksUpsellCard: React.FC<CampaignLinksUpsellCardProps> = ({
	onClose,
	compact = false
}) => {
	const activateUrl = `${ ( window.burst_settings?.dashboard_url || 'admin.php?page=burst' ).split( '#' )[0] }#/settings/license`;
	const pricingUrl = burst_get_website_url( 'pricing', {
		utm_source: 'plugin',
		utm_medium: 'campaign-builder'
	});

	if ( compact ) {
		return (
			<div className="flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3 text-left">
				<div className="flex items-center gap-2 text-xs font-semibold text-text-black">
					<Link2 size={ 14 } className="shrink-0 text-green-700" />
					<span>{ __( 'Create and track UTM links', 'burst-statistics' ) }</span>
				</div>
				<p className="m-0 text-xs leading-4 text-text-gray">
					{ __( 'Activate your Burst Pro license to build tagged campaign links and see every click in Campaigns.', 'burst-statistics' ) }
				</p>
				<a
					href={ activateUrl }
					target="_blank"
					rel="noopener noreferrer"
					className="inline-flex h-9 items-center justify-center rounded-lg bg-primary px-3 text-xs font-semibold text-white! no-underline transition-colors hover:bg-primary-700"
				>
					{ __( 'Activate license', 'burst-statistics' ) }
				</a>
			</div>
		);
	}

	return (
		<div
			role="dialog"
			aria-label={ __( 'Campaign link', 'burst-statistics' ) }
			className="w-[360px] max-w-[calc(100vw-24px)] overflow-hidden rounded-xl border border-gray-300 bg-white font-sans text-text-black shadow-xl"
		>
			<div className="flex items-start gap-3 px-5 pt-4 pb-2">
				<div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px] bg-green-50 text-green-700">
					<Link2 size={ 18 } />
				</div>
				<div className="min-w-0 flex-1 pt-0.5">
					<div className="text-[15px] leading-5 font-semibold text-text-black">
						{ __( 'Campaign link', 'burst-statistics' ) }
					</div>
					<div className="mt-0.5 text-xs leading-4 text-text-gray">
						{ __( 'Visits from this link show up in Burst under Campaigns.', 'burst-statistics' ) }
					</div>
				</div>
				{ onClose && (
					<button
						type="button"
						aria-label={ __( 'Close', 'burst-statistics' ) }
						onClick={ onClose }
						className="-mt-1.5 flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-text-gray transition-colors hover:bg-gray-100 hover:text-text-black"
					>
						<X size={ 16 } />
					</button>
				) }
			</div>

			<div className="flex flex-col gap-3 px-5 pt-2 pb-5">
				<p className="m-0 text-base leading-5 text-text-gray">
					{ __( 'Activate your Burst Pro license to create campaign links, copy tagged URLs and track campaign visitors.', 'burst-statistics' ) }
				</p>
				<div className="flex gap-2">
					<a
						href={ activateUrl }
						target="_blank"
						rel="noopener noreferrer"
						className="inline-flex h-10 flex-1 items-center justify-center rounded-lg bg-primary px-3 text-sm font-semibold text-white! no-underline transition-colors hover:bg-primary-700"
					>
						{ __( 'Activate license', 'burst-statistics' ) }
					</a>
					<a
						href={ pricingUrl }
						target="_blank"
						rel="noopener noreferrer"
						className="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-3 text-sm font-semibold text-text-black! no-underline transition-colors hover:bg-gray-50"
					>
						{ __( 'Upgrade', 'burst-statistics' ) }
					</a>
				</div>
			</div>
		</div>
	);
};
