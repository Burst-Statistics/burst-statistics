import { useState } from 'react';
import { Link, useLocation } from '@tanstack/react-router';
import { __, sprintf } from '@wordpress/i18n';
import { getLocalStorage, setLocalStorage } from '@/utils/storage';
import useShareableLinkStore from '@/store/useShareableLinkStore';

/**
 * The invitation to the year in review: a pill in the bottom right corner of
 * every Burst page. The server only sets `show_entry` in January, once the
 * story is counted, so outside that month this renders nothing while the page
 * itself keeps working. A dismissed pill stays away for that year.
 */
// fallow-ignore-next-line complexity
const YearInReviewButton = () => {
	const entry = window.burst_settings?.year_in_review;
	const pathname = useLocation({ select: ( location ) => location.pathname });
	const isStoryView = useShareableLinkStore( ( state ) => state.isStoryView );
	const storageKey = `burst_year_in_review_dismissed_${entry?.year ?? 0}`;
	const [ isDismissed, setIsDismissed ] = useState( () => true === getLocalStorage<boolean>( storageKey, false ) );

	if ( ! entry?.show_entry || isDismissed || isStoryView || '/year-in-review' === pathname ) {
		return null;
	}

	const dismiss = () => {
		setLocalStorage( storageKey, true );
		setIsDismissed( true );
	};

	return (
		<div className="fixed bottom-6 right-6 z-dropdown animate-yir-pill-in motion-reduce:animate-none">
			<Link
				to="/year-in-review"
				className="relative flex items-center gap-3.5 overflow-hidden rounded-[18px] bg-linear-135 from-yir-green to-yir-forest py-3.5 pl-[18px] pr-12 text-yir-cream no-underline shadow-[0_14px_40px_rgba(13,43,26,.35)] transition hover:brightness-110 hover:text-yir-cream focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-yir-sun"
			>
				<span
					aria-hidden="true"
					className="pointer-events-none absolute -left-[70px] -top-[120px] size-[300px] animate-yir-pill-spin motion-reduce:animate-none bg-[repeating-conic-gradient(from_0deg,rgba(255,255,255,.1)_0_4deg,transparent_4deg_14deg)]"
				/>
				<span aria-hidden="true" className="relative text-2xl leading-none">✨</span>
				<span className="relative grid gap-px">
					<b className="text-[15px] font-extrabold tracking-[-.01em]">
						{/* translators: %d is the year, e.g. 2026. */}
						{sprintf( __( 'Your %d is ready', 'burst-statistics' ), entry.year )}
					</b>
					<span className="text-[12.5px] opacity-80">{__( 'See what your site did this year', 'burst-statistics' )}</span>
				</span>
				<span className="relative rounded-full bg-yir-sun px-3.5 py-2 text-[13px] font-extrabold text-yir-ink">
					{__( 'Play', 'burst-statistics' )}
				</span>
			</Link>
			<button
				type="button"
				onClick={dismiss}
				aria-label={__( 'Dismiss', 'burst-statistics' )}
				className="absolute right-3 top-1/2 grid -translate-y-1/2 cursor-pointer appearance-none place-items-center rounded-full border-0 bg-transparent p-1.5 text-yir-cream opacity-70 hover:bg-yir-cream/15 hover:opacity-100 focus-visible:opacity-100"
			>

				{/* A fixed story colour: the dark theme turns white into a dark grey. */}
				<svg viewBox="0 0 12 12" className="size-3" aria-hidden="true">
					<path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" fill="none" />
				</svg>
			</button>
		</div>
	);
};

export default YearInReviewButton;
