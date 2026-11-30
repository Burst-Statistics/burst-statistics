import React, { useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import { PluginSidebar } from '@wordpress/editor';
import { dispatch } from '@wordpress/data';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { BurstEditorSidebarTabs } from './BurstEditorSidebarTabs';
import { EditorIcon } from './EditorIcon';

const SIDEBAR_NAME = 'burst-statistics-editor/burst-sidebar';

const sidebarQueryClient = new QueryClient({
	defaultOptions: {
		queries: {
			refetchOnWindowFocus: false,
			staleTime: 60 * 1000,
			retry: 1
		}
	}
});

/**
 * Burst sidebar in the block editor, with the content ideas and post search tabs.
 *
 * Opens itself when the editor is reached through a Content ideas link
 * (`burst_open_content_ideas` in the url).
 *
 * @return The plugin sidebar.
 */
export const BurstEditorSidebar: React.FC = () => {
	useEffect( () => {
		if ( new URLSearchParams( window.location.search ).has( 'burst_open_content_ideas' ) ) {
			// eslint-disable-next-line @typescript-eslint/no-explicit-any
			const editPost: any = dispatch( 'core/edit-post' );
			editPost?.openGeneralSidebar?.( SIDEBAR_NAME );
		}
	}, []);

	return (
		<PluginSidebar
			name="burst-sidebar"
			title={ __( 'Burst', 'burst-statistics' ) }
			icon={
				<EditorIcon
					size={ 18 }
					style={{ color: '#16a34a' }}
					className="text-green-600"
				/>
			}
			className="burst-editor-sidebar"
		>
			<QueryClientProvider client={ sidebarQueryClient }>
				<div
					className="burst font-sans text-text-black min-h-full flex flex-col bg-white m-0! ml-0!"
					style={{ margin: 0, marginLeft: 0 }}
				>
					<BurstEditorSidebarTabs isPro={ Boolean( window.burst_settings?.is_pro ) } />
				</div>
			</QueryClientProvider>
		</PluginSidebar>
	);
};
