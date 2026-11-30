import React from 'react';
import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { burst_get_website_url } from '@/utils/lib';

/**
 * Locked state of the Content ideas tab in the free plugin.
 *
 * Explains the feature and links to the upgrade page. It never calls an AI
 * provider and shows no site data.
 *
 * @return Upgrade message with placeholder cards.
 */
export const ContentIdeasLocked: React.FC = () => {
	const upgradeUrl = burst_get_website_url( 'pricing', {
		utm_source: 'plugin',
		utm_medium: 'content-recommendations'
	});

	return (
		<div className="flex flex-col gap-4" style={{ gap: '16px' }}>
			<div className="rounded-xl border border-amber-200 bg-amber-50/60 p-4 text-center flex flex-col gap-2" style={{ gap: '8px' }}>
				<div className="mx-auto mb-1 flex h-10 w-10 items-center justify-center rounded-full bg-amber-100 text-amber-700">
					<Icon name="sparkles" size={ 20 } />
				</div>
				<h3 className="text-sm font-semibold text-text-black">
					{ __( 'Unlock content ideas', 'burst-statistics' ) }
				</h3>
				<p className="text-xs text-text-gray">
					{ __(
						'Burst finds what your visitors search for without getting an answer, and turns those searches into article ideas and outlines.',
						'burst-statistics'
					) }
				</p>
				<a
					href={ upgradeUrl }
					target="_blank"
					rel="noopener noreferrer"
					className="mt-2 inline-flex w-full items-center justify-center rounded-md bg-primary px-4 py-2 text-xs font-semibold text-white transition-colors hover:opacity-90"
				>
					{ __( 'Upgrade to Pro', 'burst-statistics' ) }
				</a>
			</div>

			<div aria-hidden="true" className="opacity-50 pointer-events-none filter blur-xs flex flex-col gap-3" style={{ gap: '12px' }}>
				<div className="rounded-lg border border-gray-200 bg-white p-3 shadow-2xs">
					<div className="h-4 w-3/4 rounded bg-gray-200 mb-2"></div>
					<div className="h-3 w-1/2 rounded bg-gray-100"></div>
				</div>
				<div className="rounded-lg border border-gray-200 bg-white p-3 shadow-2xs">
					<div className="h-4 w-2/3 rounded bg-gray-200 mb-2"></div>
					<div className="h-3 w-1/3 rounded bg-gray-100"></div>
				</div>
			</div>
		</div>
	);
};
