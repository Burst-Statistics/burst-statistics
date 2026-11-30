import React from 'react';
import { __ } from '@wordpress/i18n';
import { isSmartMatchActive } from '@/components/SearchTerms/isSmartMatchActive';
import type { PostSearchTerm } from '@/api/getContentRecommendationsData';
import { PostTermSuggestions } from './PostTermSuggestions';

interface ThisPostTabProps {

	/** Searches that led to this post; the tab is only shown when there are any. */
	terms: PostSearchTerm[];
}

/**
 * This post tab of the Burst editor sidebar.
 *
 * Shows the site searches after which visitors opened this post. With
 * SmartMatch active it also lists the terms the post does not contain yet.
 *
 * @param props       - Component properties.
 * @param props.terms - Searches that led to this post.
 * @return The tab content.
 */
export const ThisPostTab: React.FC<ThisPostTabProps> = ({ terms }) => (
	<div className="flex flex-col gap-5" style={{ gap: '20px' }}>
		<div className="flex flex-col gap-2" style={{ gap: '8px' }}>
			<h4 className="text-xs font-semibold text-text-black uppercase tracking-wider">
				{ __( 'Searches that led to this post', 'burst-statistics' ) }
			</h4>
			<p className="text-xs text-text-gray leading-relaxed">
				{ __( 'Site searches in the last 30 days after which the visitor opened this post.', 'burst-statistics' ) }
			</p>
			<div className="rounded-xl border border-gray-300 bg-white overflow-hidden shadow-2xs">
				<table className="w-full text-left text-xs">
					<thead>
						<tr className="border-b border-gray-200 bg-gray-50 text-[11px] font-semibold text-text-gray">
							<th className="px-3 py-2">{ __( 'Search term', 'burst-statistics' ) }</th>
							<th className="px-3 py-2 text-right">{ __( 'Searches', 'burst-statistics' ) }</th>
						</tr>
					</thead>
					<tbody className="divide-y divide-gray-100">
						{ terms.map( ( item ) => (
							<tr key={ item.term } className="hover:bg-gray-50/50">
								<td className="px-3 py-2 font-medium text-text-black truncate max-w-[150px]">{ item.term }</td>
								<td className="px-3 py-2 text-right text-text-gray font-mono">{ item.searches }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
		</div>

		{ isSmartMatchActive() && <PostTermSuggestions terms={ terms } /> }
	</div>
);
