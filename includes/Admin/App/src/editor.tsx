// Must stay the first import: translations have to be registered before other modules run __() at load time.
import './utils/loadChunkTranslations';
import React, { lazy, Suspense } from 'react';
import { registerPlugin } from '@wordpress/plugins';
import { useSelect } from '@wordpress/data';
import { PostStatisticsPanel } from '@/components/Editor/PostStatisticsPanel';
import { CampaignLazyErrorBoundary } from '@/components/CampaignBuilder/CampaignLazyErrorBoundary';

const BurstEditorSidebar = lazy( () =>
	import( '@/components/Editor/BurstEditorSidebar' ).then( ( m ) => ({ default: m.BurstEditorSidebar }) )
);
const EditorCanvasNotice = lazy( () =>
	import( '@/components/Editor/EditorCanvasNotice' ).then( ( m ) => ({ default: m.EditorCanvasNotice }) )
);

/**
 * Root Gutenberg editor plugin component for Burst.
 *
 * Renders:
 * - PostStatisticsPanel: document settings panel (KPIs, scroll depth, pageviews trend)
 * - BurstEditorSidebar: dedicated sidebar for Content Recommendations and Post Insights
 * - EditorCanvasNotice: contextual banner for draft posts with unanswered site searches
 */
const BurstEditorPlugin: React.FC = () => {
	const isDraft = useSelect( ( select ) => {
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		const editor: any = select( 'core/editor' );
		const status = editor?.getCurrentPostAttribute?.( 'status' );
		return ! status || 'draft' === status || 'auto-draft' === status;
	}, []);

	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	const isPro = Boolean( ( window as any ).burst_settings?.is_pro );

	return (
		<>
			<PostStatisticsPanel />
			<Suspense fallback={ null }>
				<BurstEditorSidebar />
				<EditorCanvasNotice isDraft={ isDraft } isPro={ isPro } />
			</Suspense>
		</>
	);
};

// Register plugin with Gutenberg
registerPlugin( 'burst-statistics-editor', {
	render: BurstEditorPlugin
});

if ( '1' === window.burst_settings?.is_pro ) {
	const LazyCampaignLinksPanel = lazy( () =>
		import( '@/components/Editor/CampaignLinksPanel' ).then( ( module ) => ({
			default: module.CampaignLinksPanel
		}) )
	);

	registerPlugin( 'burst-campaign-links-editor', {
		render: () => (
			<CampaignLazyErrorBoundary fallback={ null }>
				<Suspense fallback={ null }>
					<LazyCampaignLinksPanel />
				</Suspense>
			</CampaignLazyErrorBoundary>
		)
	});
}
