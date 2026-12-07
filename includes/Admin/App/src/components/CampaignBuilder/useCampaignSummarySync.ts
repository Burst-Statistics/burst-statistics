import { useEffect, useRef, useState } from 'react';
import {
	resolvePresetId,
	type CampaignPresetId
} from './campaignUrl';
import {
	fetchPostCampaignLinks,
	type CampaignLinkRecord,
	type CampaignLinksSummaryResponse
} from './useCampaignLinks';

interface UseCampaignSummarySyncResult {
	links: CampaignLinkRecord[];
	summaryCount: number;
	summaryVisitors: number;
	setLinks: React.Dispatch<React.SetStateAction<CampaignLinkRecord[]>>;
	setSummaryCount: React.Dispatch<React.SetStateAction<number>>;
	setSummaryVisitors: React.Dispatch<React.SetStateAction<number>>;
}

/**
 * Apply fetched post link summary payload into React state setters.
 */
function applySummaryResponse(
	res: CampaignLinksSummaryResponse,
	setLinks: React.Dispatch<React.SetStateAction<CampaignLinkRecord[]>>,
	setSummaryCount: React.Dispatch<React.SetStateAction<number>>,
	setSummaryVisitors: React.Dispatch<React.SetStateAction<number>>,
	onPresetLoaded: ( preset: CampaignPresetId ) => void
): void {
	setLinks( Array.isArray( res.links ) ? res.links : []);
	setSummaryCount( res.total_count ?? 0 );
	setSummaryVisitors( res.total_visitors ?? 0 );
	if ( res.last_preset ) {
		onPresetLoaded( resolvePresetId( res.last_preset ) );
	}
}

/**
 * Manage post link summary list, counts, and initial last-preset sync whenever target post changes.
 *
 * @param {number}                                  postId         - Active post ID.
 * @param {number}                                  initialCount   - Initial links count hint.
 * @param {( preset: CampaignPresetId ) => void}    onPresetLoaded - Preset loader callback when summary arrives.
 * @return {UseCampaignSummarySyncResult} Summary list, counts, and updaters.
 */
export function useCampaignSummarySync(
	postId: number,
	initialCount: number,
	onPresetLoaded: ( preset: CampaignPresetId ) => void
): UseCampaignSummarySyncResult {
	const [ links, setLinks ] = useState<CampaignLinkRecord[]>([]);
	const [ summaryCount, setSummaryCount ] = useState<number>( initialCount );
	const [ summaryVisitors, setSummaryVisitors ] = useState<number>( 0 );
	const onPresetRef = useRef( onPresetLoaded );
	onPresetRef.current = onPresetLoaded;

	useEffect( () => {
		if ( ! postId || 0 >= postId ) {
			setLinks([]);
			setSummaryCount( 0 );
			setSummaryVisitors( 0 );
			return;
		}
		let cancelled = false;
		fetchPostCampaignLinks( postId )
			.then( ( res ) => {
				if ( ! cancelled ) {
					applySummaryResponse( res, setLinks, setSummaryCount, setSummaryVisitors, onPresetRef.current );
				}
			})
			.catch( () => {

				// Keep existing fallback counts silently on transient error.
			});

		return () => {
			cancelled = true;
		};
	}, [ postId ]);

	return {
		links,
		summaryCount,
		summaryVisitors,
		setLinks,
		setSummaryCount,
		setSummaryVisitors
	};
}
