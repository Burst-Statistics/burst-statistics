import { useEffect, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import Rise from '../Visuals/Rise';
import OutroIcon from '../OutroIcon';
import ShareLinkButton from '../ShareLinkButton';
import { downloadShareCard, drawShareCard } from '../shareCard';
import type { YirStory } from '../types';

interface OutroCardProps {
	story: YirStory;
	onReplay: () => void;

	/** Absent in a shared story, which has no dashboard to go back to. */
	onClose?: () => void;
}

const FOCUS = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--yir-accent)';
const BUTTON = `rounded-full px-5 py-2.5 font-bold ${FOCUS}`;

/** A round icon button; its name comes from aria-label and shows as a tooltip. */
const ICON_BUTTON = `inline-flex size-11 items-center justify-center rounded-full border border-(--yir-line) bg-transparent text-(--yir-fg) hover:bg-(--yir-fg)/10 ${FOCUS}`;

/**
 * The closing card, with the share image and the way out.
 */
// fallow-ignore-next-line complexity
const OutroCard = ({ story, onReplay, onClose }: OutroCardProps ) => {
	const canShare = Boolean( window.burst_settings?.manage_burst_statistics ) && Boolean( onClose );
	const previewRef = useRef<HTMLDivElement>( null );

	useEffect( () => {
		const preview = previewRef.current;
		if ( ! preview ) {
			return;
		}
		const canvas = drawShareCard( story );
		canvas.className = 'block h-auto w-full rounded-2xl shadow-2xl';
		canvas.setAttribute( 'aria-hidden', 'true' );
		preview.replaceChildren( canvas );
	}, [ story ]);

	return (
		<CardLayout
			copy={
				<>

					{/* translators: %d is the year. */}
					<Eyebrow step={0} text={sprintf( __( 'That was your %d', 'burst-statistics' ), story.year )} />
					<Headline size="sm" step={1} lines={[ __( 'Counted in your own database.', 'burst-statistics' ) ]} />
					<Line step={2}>{__( 'Every number in this story came from your own WordPress database.', 'burst-statistics' )}</Line>
					<Rise step={3} className="mt-8 flex flex-wrap items-center gap-3">
						<button type="button" className={`${BUTTON} bg-(--yir-fg) text-(--yir-bg)`} onClick={() => downloadShareCard( story )}>
							{__( 'Download share image', 'burst-statistics' )}
						</button>
						{canShare && <ShareLinkButton className={ICON_BUTTON} />}
						<button type="button" className={ICON_BUTTON} onClick={onReplay} aria-label={__( 'Watch again', 'burst-statistics' )} title={__( 'Watch again', 'burst-statistics' )}>
							<OutroIcon name="replay" />
						</button>
						{onClose && (
							<button type="button" className={ICON_BUTTON} onClick={onClose} aria-label={__( 'Back to the dashboard', 'burst-statistics' )} title={__( 'Back to the dashboard', 'burst-statistics' )}>
								<OutroIcon name="close" />
							</button>
						)}
					</Rise>
				</>
			}
			visual={<Rise step={4} className="mx-auto max-w-[420px]"><div ref={previewRef} /></Rise>}
		/>
	);
};

export default OutroCard;
