import React, { useState } from 'react';
import { useSelect } from '@wordpress/data';
import { ContentIdeasTab } from './ContentIdeasTab';
import { SidebarTab, SidebarTabNav } from './SidebarTabNav';
import { ThisPostTab } from './ThisPostTab';
import { usePostSearchTerms } from './usePostSearchTerms';

type EditorPostSelect = ( store: string ) => {
	getCurrentPostId?: () => number | undefined;
	getCurrentPostAttribute?: ( attribute: string ) => string | undefined;
} | undefined;

/**
 * Read the id of the post being edited, when visitors can open that post.
 *
 * @param select - The data store selector.
 * @return The post id, or 0 for a post that is not published: no search can have led to it.
 */
// fallow-ignore-next-line complexity
const selectLivePostId = ( select: EditorPostSelect ): number => {
	const editor = select( 'core/editor' );

	// The saved status: an unsaved status change does not affect the live page.
	const status = editor?.getCurrentPostAttribute?.( 'status' ) ?? '';

	return [ 'publish', 'private' ].includes( status ) ? Number( editor?.getCurrentPostId?.() ) || 0 : 0;
};

interface BurstEditorSidebarTabsProps {
	isPro: boolean;
}

/**
 * Tabs of the Burst editor sidebar. Rendered inside the sidebar's QueryClientProvider.
 *
 * The This post tab only exists when site searches led visitors to the post;
 * without it the tab navigation is left out.
 *
 * @param props       - Component properties.
 * @param props.isPro - Whether Burst Pro is active.
 * @return Tab navigation and the active tab.
 */
export const BurstEditorSidebarTabs: React.FC<BurstEditorSidebarTabsProps> = ({ isPro }) => {
	const livePostId = useSelect( selectLivePostId, []);
	const [ activeTab, setActiveTab ] = useState<SidebarTab>( 'content-ideas' );

	const postSearchTerms = usePostSearchTerms( livePostId, isPro );
	const hasPostTab = 0 < postSearchTerms.length;
	const shownTab: SidebarTab = hasPostTab ? activeTab : 'content-ideas';

	return (
		<>
			{ hasPostTab && <SidebarTabNav activeTab={ shownTab } onSelect={ setActiveTab } /> }

			<div className="flex-1 overflow-y-auto burst-tab-content" style={{ padding: '16px', boxSizing: 'border-box' }}>
				{ 'this-post' === shownTab ? <ThisPostTab terms={ postSearchTerms } /> : <ContentIdeasTab isPro={ isPro } /> }
			</div>
		</>
	);
};
