import { useCallback } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from '@tanstack/react-router';
import { __, sprintf } from '@wordpress/i18n';
import YearInReviewPlayer from './YearInReviewPlayer';
import { getYearInReview } from '@/api/getYearInReview';
import useShareableLinkStore from '@/store/useShareableLinkStore';
import type { YirStatus } from './types';

/**
 * The year the server announced, or last year.
 */
const expectedYear = (): number =>
	window.burst_settings?.year_in_review?.year ?? new Date().getFullYear() - 1;

/**
 * Why there is no story, in words.
 *
 * @param status The server's status.
 * @param year   The story year.
 */
const statusMessage = ( status: YirStatus, year: number ): string => {
	switch ( status ) {
		case 'counting':

			// translators: %d is the year.
			return sprintf( __( 'Your %d in review is being counted. Come back in a few minutes.', 'burst-statistics' ), year );
		case 'not_enough_data':

			// translators: %d is the year.
			return sprintf( __( 'Burst did not count enough of %d for a year in review. It needs at least 90 days and 100 visitors.', 'burst-statistics' ), year );
		default:
			return __( 'Your year in review is counted each January, for the year that just ended.', 'burst-statistics' );
	}
};

/**
 * The year in review page: the story when it is ready, a short message when not.
 */
// fallow-ignore-next-line complexity
const YearInReview = () => {
	const navigate = useNavigate();
	const isSharedView = useShareableLinkStore( ( state ) => state.isShareableLinkViewer );
	const year = expectedYear();
	const { data, isLoading, isError } = useQuery({
		queryKey: [ 'year-in-review', year ],
		queryFn: () => getYearInReview( year ),
		staleTime: Infinity,
		refetchOnWindowFocus: false
	});
	const close = useCallback( () => navigate({ to: '/' }), [ navigate ]);

	if ( isLoading ) {
		return <div className="p-8 text-text-gray">{__( 'Loading your year…', 'burst-statistics' )}</div>;
	}
	if ( isError || ! data ) {
		return <div className="p-8 text-text-gray">{__( 'Your year in review could not be loaded. Reload the page to try again.', 'burst-statistics' )}</div>;
	}
	if ( 'ready' !== data.status ) {
		return <div className="p-8 text-text-gray">{statusMessage( data.status, data.year )}</div>;
	}

	// A shared story never shows the upgrade card: its visitor cannot upgrade this site.
	const isPro = isSharedView || ( Boolean( window.burst_settings?.is_pro ) && '0' !== window.burst_settings?.is_pro );
	return (
		<YearInReviewPlayer
			story={{ year: data.year, site: data.site ?? '', sections: data.sections ?? {}, isPro }}
			onClose={isSharedView ? undefined : close}
		/>
	);
};

export default YearInReview;
