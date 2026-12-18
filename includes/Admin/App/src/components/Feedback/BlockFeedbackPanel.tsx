import { useMemo } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { __, sprintf } from '@wordpress/i18n';
import { BlockHeadingIconButton } from '@/components/Blocks/BlockHeadingIconButton';
import getPortalContainer from '@/utils/getPortalContainer';
import { useFeedbackStore } from '@/store/useFeedbackStore';
import BlockSpotlight from './BlockSpotlight';
import FeedbackForm from './FeedbackForm';

/**
 * The panel heading, naming the block when it has a title.
 *
 * @param blockTitle The block's visible title.
 * @return The heading text.
 */
const getPanelTitle = ( blockTitle: string ): string => {
	if ( '' === blockTitle.trim() ) {
		return __( 'Feedback on this block', 'burst-statistics' );
	}

	// translators: %s is the title of the dashboard block the feedback is about.
	return sprintf( __( 'Feedback on %s', 'burst-statistics' ), blockTitle.trim() );
};

/**
 * Start in the message field rather than on the close button.
 *
 * @param e The open auto-focus event.
 */
const focusMessageField = ( e: Event ): void => {
	e.preventDefault();
	document.getElementById( 'burst-feedback-message' )?.focus();
};

/**
 * Keep the panel open on clicks elsewhere: reading the chart while typing must not lose the text.
 *
 * @param e The outside interaction event.
 */
const keepOpen = ( e: Event ): void => e.preventDefault();

/**
 * Floating feedback panel beside a block, so the block stays readable while
 * the user writes about it. It opens to the right of the block, or to the
 * left when the right has no room, and dims the rest of the page.
 *
 * It closes on Cancel, Escape, the close button or after sending, never on a
 * click elsewhere.
 *
 * @return {JSX.Element|null} The panel, or null without a block target.
 */
const BlockFeedbackPanel = () => {
	const target = useFeedbackStore( ( state ) => state.target );
	const closeFeedback = useFeedbackStore( ( state ) => state.closeFeedback );
	const anchor = target?.anchor ?? null;
	const anchorRef = useMemo( () => ({ current: anchor }), [ anchor ]);

	if ( ! target || ! anchor ) {
		return null;
	}

	const title = getPanelTitle( target.title );

	return (
		<>
			<BlockSpotlight anchor={ anchor } />
		<Popover.Root open={ true } modal={ false } onOpenChange={ closeFeedback }>
			<Popover.Anchor virtualRef={ anchorRef as React.RefObject<HTMLElement> } />
			<Popover.Portal container={ getPortalContainer() }>
				<Popover.Content
					className="burst z-modal"
					side="right"
					align="start"
					sideOffset={ 12 }
					collisionPadding={ 16 }
					onInteractOutside={ keepOpen }
					onOpenAutoFocus={ focusMessageField }
					aria-label={ title }
				>
					<div className="w-80 max-w-[calc(100vw-32px)] max-h-[var(--radix-popover-content-available-height)] overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
						<div className="flex items-start justify-between gap-2 border-b border-gray-100 px-4 py-3">
							<div>
								<h3 className="m-0 text-base font-semibold text-text-black">{ title }</h3>
								<p className="m-0 text-sm text-text-gray">
									{ __( 'The Burst team reads every message.', 'burst-statistics' ) }
								</p>
							</div>
							<BlockHeadingIconButton icon="x" label={ __( 'Close', 'burst-statistics' ) } onClick={ closeFeedback } />
						</div>
						<div className="px-4 py-3">
							<FeedbackForm target={ target } onClose={ closeFeedback } />
						</div>
					</div>
				</Popover.Content>
			</Popover.Portal>
		</Popover.Root>
		</>
	);
};

export default BlockFeedbackPanel;
