import React from 'react';
import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import type { PostSearchTerm } from '@/api/getContentRecommendationsData';

interface PostTermSuggestionsProps {
	terms: PostSearchTerm[];
}

type EditorContentSelect = ( store: string ) => {
	getEditedPostContent?: () => string | undefined;
	getEditedPostAttribute?: ( attribute: string ) => string | undefined;
} | undefined;

/**
 * Read the title and text of the post as it is in the editor right now, lowercased.
 *
 * @param select - The data store selector.
 * @return Plain text of the post being edited.
 */
const selectPostText = ( select: EditorContentSelect ): string => {
	const editor = select( 'core/editor' );
	const title = editor?.getEditedPostAttribute?.( 'title' ) ?? '';
	const content = ( editor?.getEditedPostContent?.() ?? '' ).replace( /<[^>]+>/g, ' ' );

	return `${ title } ${ content }`.toLowerCase();
};

/**
 * Search terms to add to the post.
 *
 * Lists the terms for which the regular WordPress search found nothing while
 * SmartMatch sent visitors to this post, and that the text does not contain
 * yet. The list follows the editor: a term disappears once it is typed.
 *
 * @param props       - Component properties.
 * @param props.terms - Searches that led to this post.
 * @return The suggestions, or null when there is nothing to add.
 */
export const PostTermSuggestions: React.FC<PostTermSuggestionsProps> = ({ terms }) => {
	const postText = useSelect( selectPostText, []);

	const missingTerms = terms.filter(
		( item ) => 0 < item.suggested_without_results && ! postText.includes( item.term.toLowerCase() )
	);

	if ( 0 === missingTerms.length ) {
		return null;
	}

	return (
		<div className="flex flex-col gap-2 border-t border-gray-200 pt-5" style={{ gap: '8px' }}>
			<h4 className="text-xs font-semibold text-text-black uppercase tracking-wider">
				{ __( 'Terms to use in this post', 'burst-statistics' ) }
			</h4>
			<p className="text-xs text-text-gray leading-relaxed">
				{ __(
					'Visitors searched for these terms and SmartMatch sent them here, but the regular search found nothing. Use the terms in your text so this post is found for them.',
					'burst-statistics'
				) }
			</p>
			<ul className="flex flex-wrap gap-1.5 m-0 p-0 list-none">
				{ missingTerms.map( ( item ) => (
					<li
						key={ item.term }
						className="m-0 inline-flex items-center gap-1.5 rounded bg-blue-50 border border-blue-200 px-2 py-1 text-xs font-medium text-blue-800"
					>
						{ item.term }
						<span className="font-mono text-[10px] text-blue-600">{ item.suggested_without_results }</span>
					</li>
				) ) }
			</ul>
		</div>
	);
};
