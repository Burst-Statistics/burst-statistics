import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Note next to the button: the daily limit, a missing confirmation, or the result of the last send.
 *
 * @param {Object}  state                    Test email state.
 * @param {boolean} state.isTestLimitReached Whether today's test emails are used up.
 * @param {number}  state.testEmailLimit     Test emails allowed per day.
 * @param {number}  state.confirmedCount     Number of confirmed addresses.
 * @param {string}  state.testNote           Result of the last send.
 * @return {string} The note.
 */
const getTestNote = ({ isTestLimitReached, testEmailLimit, confirmedCount, testNote }) => {
	if ( isTestLimitReached ) {
		return sprintf(

			/* translators: %d: number of test emails allowed per day. */
			_n( 'You\'ve sent %d test email today. Try again tomorrow.', 'You\'ve sent %d test emails today. Try again tomorrow.', testEmailLimit, 'burst-statistics' ),
			testEmailLimit
		);
	}
	return 0 === confirmedCount ? __( 'Confirm an address first.', 'burst-statistics' ) : testNote;
};

/**
 * Colour of the note.
 *
 * @param {boolean} isTestLimitReached Whether today's test emails are used up.
 * @param {string}  testNoteType       'success' or 'error'.
 * @return {string} Tailwind text colour class.
 */
const getTestNoteClass = ( isTestLimitReached, testNoteType ) => {
	if ( isTestLimitReached ) {
		return 'text-orange';
	}
	return 'success' === testNoteType ? 'text-primary' : 'text-red';
};

/**
 * "Send test email" button with its result, shown with the alert addresses it emails.
 *
 * @param {Object}   props                    Component props.
 * @param {Function} props.onSend             Sends a test email.
 * @param {boolean}  props.canSendTest        Whether a test email can be sent now.
 * @param {boolean}  props.isSendingTest      Whether a test email is being sent.
 * @param {boolean}  props.isTestLimitReached Whether today's test emails are used up.
 * @param {number}   props.testEmailLimit     Test emails allowed per day.
 * @param {number}   props.confirmedCount     Number of confirmed addresses.
 * @param {string}   props.testNote           Result of the last send.
 * @param {string}   props.testNoteType       'success' or 'error'.
 * @return {JSX.Element} The button and its note.
 */
const UptimeTestEmail = ({ onSend, canSendTest, isSendingTest, testNoteType, ...noteState }) => {
	const buttonState = canSendTest ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed';

	return (
		<div className="mt-2 flex flex-wrap items-center gap-2">
			<button
				type="button"
				onClick={onSend}
				disabled={! canSendTest}
				aria-describedby="uptime-test-note"
				className={`rounded border border-gray-300 bg-gray-50 px-3.5 py-1 text-xs font-medium text-text-black hover:bg-gray-100 transition-colors ${buttonState}`}
			>
				{isSendingTest ? __( 'Sending...', 'burst-statistics' ) : __( 'Send test email', 'burst-statistics' )}
			</button>
			<span id="uptime-test-note" role="status" className={`text-xs font-semibold ${getTestNoteClass( noteState.isTestLimitReached, testNoteType )}`}>
				{getTestNote( noteState )}
			</span>
		</div>
	);
};

export default UptimeTestEmail;
