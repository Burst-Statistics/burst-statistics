import React from 'react';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { QueryClientProvider } from '@tanstack/react-query';

import BurstLogo from '@/components/Common/BurstLogo';
import { editorQueryClient } from './editorQueryClient';
import { PostStatisticsPanelContent } from './PostStatisticsPanelContent';

/**
 * Main per-page statistics panel embedded into the Gutenberg block editor Document/Post sidebar.
 *
 * Registered via PluginDocumentSettingPanel.
 *
 * @return Document setting panel component.
 */
export const PostStatisticsPanel: React.FC = () => {
	const panelTitle = (
		<span
			className="burst-panel-header-title"
			style={{
				display: 'inline-flex',
				alignItems: 'center',
				gap: '8px',
				verticalAlign: 'middle',
				lineHeight: '1.4'
			}}
		>
			<BurstLogo
				uFillColor="currentColor"
				style={{
					display: 'block',
					height: '16px',
					width: 'auto',
					flexShrink: 0
				}}
			/>
		</span>
	);

	return (
		<PluginDocumentSettingPanel
			name="burst-statistics-panel"
			title={ panelTitle }
			className="burst-editor-setting-panel"
		>
			<QueryClientProvider client={ editorQueryClient }>
				<div
					className="burst font-sans text-text-black m-0! ml-0!"
					style={{ containerType: 'inline-size', margin: 0, marginLeft: 0 }}
				>
					<PostStatisticsPanelContent />
				</div>
			</QueryClientProvider>
		</PluginDocumentSettingPanel>
	);
};
