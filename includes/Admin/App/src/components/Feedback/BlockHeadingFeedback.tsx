import { RefObject } from 'react';
import BlockFeedbackButton from '@/components/Feedback/BlockFeedbackButton';
import { useCanManageDashboard } from '@/hooks/useCanManageDashboard';
import { useBlockFeedbackId } from '@/components/Blocks/BlockFeedbackIdContext';

interface BlockHeadingFeedbackProps {

	/** The block's title element. Its text heads the feedback panel; it is not sent. */
	titleRef: RefObject<HTMLElement | null>;
}

/**
 * The feedback button of a block heading, when the block has a feedback id
 * and the user may send feedback.
 *
 * @param {BlockHeadingFeedbackProps} props - Component props.
 * @return {JSX.Element|null} The button, or nothing.
 */
const BlockHeadingFeedback = ({ titleRef }: BlockHeadingFeedbackProps ) => {

	// Managers only: on an agency site, a client with view access should not write to the plugin vendor.
	const canManageDashboard = useCanManageDashboard();
	const feedbackId = useBlockFeedbackId();

	if ( ! canManageDashboard || ! feedbackId ) {
		return null;
	}

	return <BlockFeedbackButton blockId={feedbackId} titleRef={titleRef} />;
};

export default BlockHeadingFeedback;
