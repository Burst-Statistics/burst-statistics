import { lazy } from 'react';

/**
 * Shared lazy-loaded Campaign Builder components so all entrypoints share async chunks without duplicating React.lazy wiring.
 */
export const LazyCampaignLinkPopover = lazy( () =>
	import( './CampaignLinkPopover' ).then( ( module ) => ({
		default: module.CampaignLinkPopover
	}) )
);

export const LazyCampaignLinksUpsellCard = lazy( () =>
	import( './CampaignLinksUpsellCard' ).then( ( module ) => ({
		default: module.CampaignLinksUpsellCard
	}) )
);
