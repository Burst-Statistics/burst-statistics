import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';

interface FeedbackPrivacyNoteProps {

	/** Whether the user filled in an email, which is then sent too. */
	hasEmail: boolean;
}

/**
 * Lists exactly what a feedback submission sends, and what it never sends.
 * Collapsed by default, so the form stays short.
 * Keep it in step with Feedback::build_payload(): BurstFeedbackTest fails
 * when the payload gains a field.
 *
 * @param {FeedbackPrivacyNoteProps} props - Component props.
 * @return {JSX.Element} The note.
 */
const FeedbackPrivacyNote = ({ hasEmail }: FeedbackPrivacyNoteProps ) => (
	<details className="group rounded-md border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-text-gray">
		<summary className="flex cursor-pointer list-none items-center justify-between gap-2 rounded-sm font-medium text-text-black focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 [&::-webkit-details-marker]:hidden">
			{ __( 'What the Burst team receives', 'burst-statistics' ) }
			<Icon name="chevron-down" size={ 14 } color="gray" className="transition-transform group-open:rotate-180" />
		</summary>
		<ul className="mt-2 mb-2 list-disc space-y-0.5 pl-5">
			<li>{ __( 'Your answer and message', 'burst-statistics' ) }</li>
			<li>{ __( 'Which block it is about and on which dashboard page', 'burst-statistics' ) }</li>
			<li>{ __( 'Your Burst and WordPress version', 'burst-statistics' ) }</li>
			<li>{ __( 'An anonymous site id. It is the same one anonymous usage data uses, if you share that.', 'burst-statistics' ) }</li>
			<li>
				{ hasEmail ?
					__( 'Your email, because you filled it in', 'burst-statistics' ) :
					__( 'Your email, only if you fill it in', 'burst-statistics' ) }
			</li>
		</ul>
		<p className="m-0">
			{ __( 'Never sent: your website address or your statistics. We can\'t see which website the feedback comes from.', 'burst-statistics' ) }
		</p>
	</details>
);

export default FeedbackPrivacyNote;
