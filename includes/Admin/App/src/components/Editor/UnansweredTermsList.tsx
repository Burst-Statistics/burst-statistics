import React from 'react';
import { __, sprintf, _n } from '@wordpress/i18n';
import { useQuery } from '@tanstack/react-query';
import Icon from '@/utils/Icon';
import { newPostUrl } from '@/utils/adminUrl';
import { getUnansweredSearchTerms } from '@/api/getContentRecommendationsData';
import { CardListSkeleton } from './CardListSkeleton';
import { resolvePeriodRange } from './contentIdeasPeriod';
import { EditorErrorNotice } from './EditorErrorNotice';

/** Number of terms shown; the full list lives in the Website searches block. */
const MAX_TERMS = 10;

interface UnansweredTermsListProps {

	/** Period in days, as a string. */
	period: string;
}

/**
 * Search terms without a page, shown as writing suggestions when no AI provider is connected.
 *
 * Reads the search-terms datatable, so it makes no AI call.
 *
 * @param props        - Component properties.
 * @param props.period - Period in days, as a string.
 * @return List of terms with a Write link each.
 */
export const UnansweredTermsList: React.FC<UnansweredTermsListProps> = ({ period }) => {
	const { rangeKey, startDate, endDate } = resolvePeriodRange( period );

	const { data: terms, isLoading, error } = useQuery({
		queryKey: [ 'content-recommendations-unanswered-terms', startDate, endDate, rangeKey ],
		queryFn: () => getUnansweredSearchTerms( startDate, endDate, rangeKey )
	});

	if ( isLoading ) {
		return <CardListSkeleton />;
	}

	if ( error ) {
		return <EditorErrorNotice error={ error } />;
	}

	if ( ! terms || 0 === terms.length ) {
		return (
			<div className="rounded-xl border border-dashed border-gray-200 p-6 text-center text-xs text-text-gray">
				<p>{ __( 'No searches without results in this period.', 'burst-statistics' ) }</p>
			</div>
		);
	}

	return (
		<ul className="flex flex-col gap-2 m-0 p-0 list-none" style={{ gap: '8px' }}>
			{ terms.slice( 0, MAX_TERMS ).map( ( item ) => (
				<li
					key={ item.term }
					className="flex items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 m-0"
				>
					<div className="min-w-0">
						<span className="block truncate text-xs font-semibold text-text-black">{ item.term }</span>
						<span className="text-[11px] text-text-gray">
							{ sprintf(

								/* translators: %d: number of searches. */
								_n( '%d search without results', '%d searches without results', item.volume, 'burst-statistics' ),
								item.volume
							) }
						</span>
					</div>
					<a
						href={ newPostUrl( item.term ) }
						className="inline-flex shrink-0 items-center gap-1 rounded bg-blue-50 border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-100 transition-colors"
					>
						<Icon name="plus" size={ 11 } color="blue" strokeWidth={ 2.5 } />
						{ __( 'Write', 'burst-statistics' ) }
					</a>
				</li>
			) ) }
		</ul>
	);
};
