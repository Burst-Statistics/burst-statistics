import { __, sprintf } from '@wordpress/i18n';

/**
 * Preview of the year in review email: a title, one line and a Play button
 * to the story.
 *
 * @param props           Component props.
 * @param props.className Classes of the preview area.
 */
export const LivePreviewYearInReview = ({ className }: { className?: string }) => {
	const year = window.burst_settings?.year_in_review?.year ?? new Date().getFullYear() - 1;
	return (
		<div className={className}>
			<div className="mx-auto max-w-md rounded-lg bg-white p-8 text-center shadow-layered-low-b">
				<h3 className="text-xl font-bold text-text-black">
					{/* translators: %d is the year, e.g. 2026. */}
					{sprintf( __( 'The %d of your site in review', 'burst-statistics' ), year )}
				</h3>
				<p className="mt-3 text-md text-text-gray">
					{/* translators: %d is the year, e.g. 2026. */}
					{sprintf( __( 'See what your site did in %d: its visitors, busiest day and top pages, in one short story.', 'burst-statistics' ), year )}
				</p>
				<span className="mt-6 inline-block rounded-full bg-primary px-6 py-2 text-md font-semibold text-white">
					{__( 'Play', 'burst-statistics' )}
				</span>
			</div>
		</div>
	);
};
