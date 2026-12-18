import { RefObject, useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { BlockHeadingIconButton } from '@/components/Blocks/BlockHeadingIconButton';
import { useFeedbackStore } from '@/store/useFeedbackStore';

/**
 * Fade the icon in and out half a second after the pointer enters or leaves
 * the block, so sweeping the mouse across the dashboard doesn't flash an icon
 * in every block. Only the opacity waits: hover colors on the button itself
 * stay instant. Inline, because it replaces the transition of the shared
 * BlockHeadingIconButton style.
 */
const FADE_STYLE = {
	transitionProperty: 'opacity, color, background-color',
	transitionDuration: '200ms, 150ms, 150ms',
	transitionDelay: 'var(--burst-fade-delay, 500ms), 0s, 0s'
} as const;

interface BlockFeedbackButtonProps {

	/** The block's feedback id, which the Burst team groups feedback by. */
	blockId: string;

	/** The block's title element. Its text heads the panel; it is not sent. */
	titleRef: RefObject<HTMLElement | null>;
}

/**
 * Feedback action in a block heading, styled like Expand and shown on hover
 * of the block. Opens the feedback
 * panel beside this block, or closes it when it is already open here.
 *
 * @param {BlockFeedbackButtonProps} props - Component props.
 * @return {JSX.Element} The button.
 */
const BlockFeedbackButton = ({ blockId, titleRef }: BlockFeedbackButtonProps ) => {
	const buttonRef = useRef<HTMLButtonElement>( null );
	const openFeedback = useFeedbackStore( ( state ) => state.openFeedback );
	const closeFeedback = useFeedbackStore( ( state ) => state.closeFeedback );
	const isOpenHere = useFeedbackStore( ( state ) => Boolean( state.target?.anchor ) && state.target?.anchor === buttonRef.current?.closest( '[data-burst-block]' ) );

	const handleClick = () => {
		if ( isOpenHere ) {
			closeFeedback();
			return;
		}

		// Read at click time: titles are often conclusions that change with the data.
		openFeedback({
			type: 'block',
			blockId,
			title: titleRef.current?.textContent ?? '',
			anchor: buttonRef.current?.closest<HTMLElement>( '[data-burst-block]' ) ?? null
		});
	};

	return (
		<BlockHeadingIconButton
			ref={ buttonRef }
			icon="feedback"
			label={ __( 'Give feedback on this block', 'burst-statistics' ) }
			aria-expanded={ isOpenHere }
			className={

				// Shown on hover of the block, on keyboard focus, while open and always on touch screens.
				// Keyboard focus and an open panel show it at once; hover waits, see FADE_STYLE.
				'opacity-0 group-hover/block:opacity-100 focus-visible:opacity-100 focus-visible:[--burst-fade-delay:0s] aria-expanded:opacity-100 aria-expanded:[--burst-fade-delay:0s] aria-expanded:bg-gray-200 aria-expanded:text-gray-700 [@media(hover:none)]:opacity-100'
			}
			style={ FADE_STYLE }
			onClick={ handleClick }
		/>
	);
};

export default BlockFeedbackButton;
