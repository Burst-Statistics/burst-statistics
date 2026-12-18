import { lazy, Suspense, useEffect } from 'react';
import { useRouterState } from '@tanstack/react-router';
import { useFeedbackStore } from '@/store/useFeedbackStore';

// Loaded on first open only: most sessions never send feedback.
const BlockFeedbackPanel = lazy( () => import( './BlockFeedbackPanel' ) );

/**
 * Mounts the feedback panel while a block is selected, keyed per opening so
 * every opening starts with an empty form. Navigating away closes it.
 *
 * @return {JSX.Element|null} The panel, or null when feedback is closed.
 */
const FeedbackHost = () => {
	const target = useFeedbackStore( ( state ) => state.target );
	const openCount = useFeedbackStore( ( state ) => state.openCount );
	const closeFeedback = useFeedbackStore( ( state ) => state.closeFeedback );
	const pathname = useRouterState({ select: ( state ) => state.location.pathname });

	useEffect( () => {
		closeFeedback();
	}, [ pathname, closeFeedback ]);

	if ( ! target ) {
		return null;
	}

	return (
		<Suspense fallback={ null }>
			<BlockFeedbackPanel key={ openCount } />
		</Suspense>
	);
};

export default FeedbackHost;
