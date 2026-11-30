import React from 'react';
import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import type { ContentRecommendationIdea } from '@/api/getContentRecommendationsData';

interface IdeaCardProps {
	idea: ContentRecommendationIdea;
	onDismiss: ( idea: ContentRecommendationIdea ) => void;
	onCreateDraft: ( idea: ContentRecommendationIdea ) => void;
}

/**
 * One AI content idea with its search evidence and the button to draft it.
 *
 * The search count is the sum of the term volumes Burst measured; it is left
 * out when the idea has no known term.
 *
 * @param props                 - Component properties.
 * @param props.idea            - The idea to show.
 * @param props.onDismiss       - Called when the idea is dismissed.
 * @param props.onCreateDraft - Called to open the create draft modal.
 * @return The idea card.
 */
export const IdeaCard: React.FC<IdeaCardProps> = ({ idea, onDismiss, onCreateDraft }) => (
	<div
		className="group relative rounded-xl border border-gray-300 bg-white p-4 shadow-xs hover:border-gray-400 transition-all flex flex-col gap-3"
		style={{ gap: '12px' }}
	>
		<div className="flex items-start justify-between gap-2">
			<h4 className="text-xs font-semibold text-text-black leading-snug">{ idea.title }</h4>
			<button
				type="button"
				onClick={ () => onDismiss( idea ) }
				className="rounded-md p-1 text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors cursor-pointer"
				title={ __( 'Dismiss idea', 'burst-statistics' ) }
				aria-label={ __( 'Dismiss idea', 'burst-statistics' ) }
			>
				<Icon name="times" size={ 13 } />
			</button>
		</div>

		{ 0 < idea.searches && (
			<span className="inline-flex items-center gap-1 text-[11px] font-medium text-amber-700">
				<Icon name="search" size={ 11 } color="gray" />
				{ sprintf(

					/* translators: %d: number of searches. */
					_n( '%d search without results', '%d searches without results', idea.searches, 'burst-statistics' ),
					idea.searches
				) }
			</span>
		) }

		{ 0 < idea.terms.length && (
			<div className="flex flex-wrap gap-1">
				{ idea.terms.map( ( item ) => (
					<span
						key={ item.term }
						className="inline-block rounded bg-gray-100 border border-gray-200 px-1.5 py-0.5 text-[10px] text-text-gray font-medium"
					>
						{ item.term } · { item.count }
					</span>
				) ) }
			</div>
		) }

		{ idea.closest_post && (
			<div className="rounded-lg bg-amber-50 border border-amber-200 p-2.5 text-[11px] text-amber-900 flex flex-col gap-1" style={{ gap: '4px' }}>
				<div className="flex items-center gap-1 font-semibold text-amber-800">
					<Icon name="link-2" size={ 11 } color="#92400e" />
					<span>{ __( 'Closest existing post', 'burst-statistics' ) }</span>
				</div>
				<p className="leading-snug text-amber-950">{ idea.closest_post.recommendation }</p>
			</div>
		) }

		<div className="flex items-center justify-end border-t border-gray-100 pt-2.5">
			<button
				type="button"
				onClick={ () => onCreateDraft( idea ) }
				className="inline-flex items-center gap-1.5 rounded-md bg-primary hover:bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors shadow-xs cursor-pointer"
			>
				{ __( 'Create draft', 'burst-statistics' ) }
			</button>
		</div>
	</div>
);
