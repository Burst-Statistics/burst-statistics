import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { __, sprintf } from '@wordpress/i18n';
import Rays from './Visuals/Rays';
import YearInReviewCard from './YearInReviewCard';
import { buildCards, stepCard } from './buildCards';
import { isDarkTheme, themeStyle } from './yirThemes';
import type { YirCardId, YirStory } from './types';

interface YearInReviewPlayerProps {
	story: YirStory;

	/** Absent in a shared story: there is no dashboard to go back to. */
	onClose?: () => void;
}

/** Where the rays sit behind each card, in % of the screen. */
const RAY_SPOTS: Record<YirCardId, [ number, number ]> = {
	intro: [ 50, 46 ], visitors: [ 84, 22 ], attention: [ 50, 120 ], peak: [ 20, 80 ], pages: [ 88, 84 ],
	sources: [ 14, 18 ], revenue: [ 82, 16 ], sales_day: [ 50, -10 ], products: [ 10, 90 ], converts: [ 86, 78 ],
	goals: [ 50, 110 ], world: [ 16, 24 ], rhythm: [ 90, 50 ], loyalty: [ 30, 10 ], yoy: [ 70, 90 ],
	persona: [ 50, 8 ], upgrade: [ 80, 30 ], outro: [ 70, 40 ]
};

const ICON_BUTTON = 'grid size-10 place-items-center rounded-full text-(--yir-fg) opacity-80 transition hover:bg-(--yir-line) hover:opacity-100 focus-visible:bg-(--yir-line) focus-visible:opacity-100 focus-visible:outline-none';

const prefersReducedMotion = (): boolean =>
	'undefined' !== typeof window && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

/**
 * Whether a progress segment fills while its card plays: the current card,
 * unless it waits for the reader.
 */
const isFilling = ( position: number, index: number, hold?: boolean ): boolean => position === index && ! hold;

/**
 * Whether a progress segment is full: a card already seen, or the current one
 * when it waits for the reader.
 */
const isFilled = ( position: number, index: number, hold?: boolean ): boolean => position < index || ( position === index && Boolean( hold ) );

/**
 * The full-screen story: one card at a time, with a progress bar, autoplay,
 * keyboard and click navigation, and a coloured wipe between cards.
 */
const YearInReviewPlayer = ({ story, onClose }: YearInReviewPlayerProps ) => {
	const cards = useMemo( () => buildCards( story.sections, story.isPro ), [ story ]);
	const [ index, setIndex ] = useState( 0 );

	// Autoplay waits for the reader when motion is reduced.
	const [ isPaused, setIsPaused ] = useState( prefersReducedMotion );
	const [ round, setRound ] = useState( 0 );
	const dialogRef = useRef<HTMLDivElement>( null );
	const card = cards[index];

	const go = useCallback( ( step: number ) => setIndex( ( current ) => stepCard( current, step, cards.length ) ), [ cards.length ]);
	const replay = useCallback( () => {
		setIndex( 0 );
		setRound( ( current ) => current + 1 );
	}, []);

	// Autoplay: move on when the card's reading time is up.
	useEffect( () => {
		if ( isPaused || card.hold ) {
			return;
		}
		const timer = window.setTimeout( () => go( 1 ), card.duration );
		return () => window.clearTimeout( timer );
	}, [ card, isPaused, go ]);

	useEffect( () => {
		const onKey = ( event: KeyboardEvent ) => {
			const actions: Record<string, () => void> = {
				ArrowRight: () => go( 1 ),
				ArrowLeft: () => go( -1 ),
				Home: () => setIndex( 0 ),
				End: () => setIndex( cards.length - 1 ),
				' ': () => setIsPaused( ( paused ) => ! paused ),
				...( onClose ? { Escape: onClose } : {})
			};
			const action = actions[event.key];

			// Space on a focused button presses that button.
			if ( ! action || ( ' ' === event.key && event.target instanceof HTMLButtonElement ) ) {
				return;
			}
			event.preventDefault();
			action();
		};
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ go, onClose, cards.length ]);

	// The page behind does not scroll while the story is open, and focus starts in the story.
	useEffect( () => {
		const previous = document.body.style.overflow;
		const opener = document.activeElement as HTMLElement | null;
		document.body.style.overflow = 'hidden';
		dialogRef.current?.focus();
		return () => {
			document.body.style.overflow = previous;
			opener?.focus?.();
		};
	}, []);

	return createPortal(
		<div id="burst-statistics" className="burst">
			<div
				ref={dialogRef}
				role="dialog"
				aria-modal="true"

				// translators: %d is the year.
				aria-label={sprintf( __( 'Your %d in review', 'burst-statistics' ), story.year )}
				tabIndex={-1}
				className="fixed inset-0 z-overlay overflow-hidden bg-(--yir-bg) font-sans text-(--yir-fg) outline-none transition-colors duration-500"
				style={themeStyle( card.theme )}
			>
				<Rays dark={isDarkTheme( card.theme )} at={RAY_SPOTS[card.id]} />

				{/* Clicks fall through to the previous and next zones behind, except on links and buttons. */}
				<div key={`${round}-${index}`} className="pointer-events-none absolute inset-0 z-[2] overflow-y-auto [&_a]:pointer-events-auto [&_button]:pointer-events-auto" aria-live="polite">
					<YearInReviewCard id={card.id} story={story} onReplay={replay} onClose={onClose} />
				</div>

				{/* The wipe between cards: a panel in the new card's colour sweeps up. */}
				{0 < index && (
					<div key={`curtain-${round}-${index}`} className="pointer-events-none absolute inset-0 z-[3] bg-(--yir-bg) animate-yir-curtain motion-reduce:hidden" aria-hidden="true">
						<div className="h-[16vh] bg-(--yir-accent)" />
					</div>
				)}

				<button type="button" className="absolute inset-y-0 left-0 z-[1] w-1/3 cursor-w-resize bg-transparent" onClick={() => go( -1 )} aria-label={__( 'Previous', 'burst-statistics' )} tabIndex={-1} />
				<button type="button" className="absolute inset-y-0 right-0 z-[1] w-2/3 cursor-e-resize bg-transparent" onClick={() => go( 1 )} aria-label={__( 'Next', 'burst-statistics' )} tabIndex={-1} />

				<div className="absolute inset-x-0 top-0 z-[4] px-[clamp(18px,4vw,56px)] pt-[18px]">
					<div className="flex gap-1.5" aria-hidden="true">
						{cards.map( ( item, position ) => (
							<i key={`${round}-${item.id}`} className="block h-1 flex-1 overflow-hidden rounded-full bg-(--yir-line)">
								<b
									className={`block h-full w-full origin-left bg-(--yir-fg) ${isFilling( position, index, item.hold ) ? 'animate-yir-fill' : ''}`}
									style={{
										transform: isFilled( position, index, item.hold ) ? 'scaleX(1)' : 'scaleX(0)',
										animationDuration: `${item.duration}ms`,
										animationPlayState: isPaused ? 'paused' : 'running'
									}}
								/>
							</i>
						) )}
					</div>
					<div className="mt-3.5 flex items-center justify-between">
						<span className="text-sm font-bold">
							{/* translators: %d is the year. */}
							{sprintf( __( 'Your %d in review', 'burst-statistics' ), story.year )}
						</span>
						<div className="flex gap-1">
							<button type="button" className={ICON_BUTTON} onClick={() => setIsPaused( ( paused ) => ! paused )} aria-label={isPaused ? __( 'Play', 'burst-statistics' ) : __( 'Pause', 'burst-statistics' )}>
								{isPaused ?
									<svg viewBox="0 0 20 20" className="size-5 fill-current" aria-hidden="true"><path d="M6 3.6v12.8a1 1 0 0 0 1.5.86l10.4-6.4a1 1 0 0 0 0-1.72L7.5 2.74A1 1 0 0 0 6 3.6z" /></svg> :
									<svg viewBox="0 0 20 20" className="size-5 fill-current" aria-hidden="true"><rect x="4" y="3" width="4.4" height="14" rx="1.2" /><rect x="11.6" y="3" width="4.4" height="14" rx="1.2" /></svg>}
							</button>
							{onClose && (
								<button type="button" className={ICON_BUTTON} onClick={onClose} aria-label={__( 'Close', 'burst-statistics' )}>
									<svg viewBox="0 0 20 20" className="size-5 fill-current" aria-hidden="true"><path d="M4.3 4.3a1 1 0 0 1 1.4 0L10 8.6l4.3-4.3a1 1 0 1 1 1.4 1.4L11.4 10l4.3 4.3a1 1 0 0 1-1.4 1.4L10 11.4l-4.3 4.3a1 1 0 0 1-1.4-1.4L8.6 10 4.3 5.7a1 1 0 0 1 0-1.4z" /></svg>
								</button>
							)}
						</div>
					</div>
				</div>

				<div className="absolute bottom-[22px] left-[clamp(18px,4vw,56px)] z-[4] text-[13px] tabular-nums text-(--yir-soft)" aria-hidden="true">
					{`${index + 1} / ${cards.length}`}
				</div>
			</div>
		</div>,
		document.body
	);
};

export default YearInReviewPlayer;
