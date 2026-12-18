import { lazy, Suspense } from 'react';
import { createFileRoute } from '@tanstack/react-router';

/**
 * The story is opened at most a few times a year, so its code loads only
 * when this route is opened, not with the dashboard.
 */
const YearInReview = lazy( () => import( '@/components/YearInReview/YearInReview' ) );

/**
 * The year in review. It has no menu entry: the dashboard links to it in
 * January, and the address keeps working after that.
 */
export const Route = createFileRoute( '/year-in-review' )({
	component: () => (
		<Suspense fallback={null}>
			<YearInReview />
		</Suspense>
	)
});
