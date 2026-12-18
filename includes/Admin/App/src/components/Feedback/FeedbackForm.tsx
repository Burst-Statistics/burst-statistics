import { useState } from 'react';
import { useRouterState } from '@tanstack/react-router';
import { __ } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import TextAreaInput from '@/components/Inputs/TextAreaInput';
import TextInput from '@/components/Inputs/TextInput';
import { doAction } from '@/utils/api';
import { toast } from '@/utils/toast';
import type { FeedbackTarget } from '@/store/useFeedbackStore';
import FeedbackPrivacyNote from './FeedbackPrivacyNote';
import { buildFeedbackPayload, canSendFeedback, type FeedbackForm as FeedbackFormState, type FeedbackHelpful } from './feedbackPayload';

const EMPTY_FORM: FeedbackFormState = { helpful: '', message: '', email: '' };

interface FeedbackFormProps {
	target: FeedbackTarget;

	/** Closes the surface the form sits in: after sending, or on Cancel. */
	onClose: () => void;
}

/**
 * The feedback fields and their submission through the send_feedback action.
 *
 * @param {FeedbackFormProps} props - Component props.
 * @return {JSX.Element} The form.
 */
// fallow-ignore-next-line complexity
const FeedbackForm = ({ target, onClose }: FeedbackFormProps ) => {
	const page = useRouterState({ select: ( state ) => state.location.pathname });
	const [ form, setForm ] = useState<FeedbackFormState>( EMPTY_FORM );
	const [ isSending, setIsSending ] = useState( false );
	const [ hasError, setHasError ] = useState( false );

	const setHelpful = ( helpful: FeedbackHelpful ) => {
		setForm( ( current ) => ({ ...current, helpful: current.helpful === helpful ? '' : helpful }) );
	};

	const send = async( e: React.FormEvent ) => {
		e.preventDefault();
		if ( isSending || ! canSendFeedback( form ) ) {
			return;
		}

		setIsSending( true );
		setHasError( false );

		const response = await doAction( 'send_feedback', buildFeedbackPayload( target, page, form ) ).catch( () => null );

		setIsSending( false );
		if ( ! response?.success ) {
			setHasError( true );
			return;
		}

		toast.success( __( 'Thanks, your feedback is on its way to the Burst team.', 'burst-statistics' ) );
		onClose();
	};

	return (
		<form className="flex flex-col gap-4" onSubmit={ send }>
			<div>
				<p className="mb-2 font-medium text-text-black">
					{ __( 'Is this block useful?', 'burst-statistics' ) }
				</p>
				<div className="flex gap-2">
					<ButtonInput
						type="button"
						btnVariant={ 'yes' === form.helpful ? 'primary' : 'tertiary' }
						ariaPressed={ 'yes' === form.helpful }
						onClick={ () => setHelpful( 'yes' ) }
					>
						{ __( 'Yes', 'burst-statistics' ) }
					</ButtonInput>
					<ButtonInput
						type="button"
						btnVariant={ 'no' === form.helpful ? 'primary' : 'tertiary' }
						ariaPressed={ 'no' === form.helpful }
						onClick={ () => setHelpful( 'no' ) }
					>
						{ __( 'No', 'burst-statistics' ) }
					</ButtonInput>
				</div>
			</div>

			<div>
				<label htmlFor="burst-feedback-message" className="mb-2 block font-medium text-text-black">
					{ __( 'What should we know?', 'burst-statistics' ) }
				</label>
				<TextAreaInput
					id="burst-feedback-message"
					value={ form.message }
					maxLength={ 2000 }
					placeholder={ __( 'What did you expect to see, or what is unclear?', 'burst-statistics' ) }
					onChange={ ( e ) => setForm( ( current ) => ({ ...current, message: e.target.value }) ) }
				/>
			</div>

			<div>
				<label htmlFor="burst-feedback-email" className="mb-2 block font-medium text-text-black">
					{ __( 'Your email (optional)', 'burst-statistics' ) }
				</label>
				<TextInput
					id="burst-feedback-email"
					type="email"
					autoComplete="email"
					aria-describedby="burst-feedback-email-help"
					value={ form.email }
					onChange={ ( e ) => setForm( ( current ) => ({ ...current, email: e.target.value }) ) }
				/>
				<p id="burst-feedback-email-help" className="mt-1 text-sm text-text-gray">
					{ __( 'Only fill this in if you want a reply. We use it to answer you and for nothing else. Leave it empty to stay anonymous.', 'burst-statistics' ) }
				</p>
			</div>

			<FeedbackPrivacyNote hasEmail={ '' !== form.email.trim() } />

			{ hasError && (
				<p className="text-sm text-red-600" role="alert">
					{ __( 'Your feedback could not be sent. Check your connection and try again.', 'burst-statistics' ) }
				</p>
			) }

			<div className="flex justify-end gap-2">
				<ButtonInput type="button" btnVariant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'burst-statistics' ) }
				</ButtonInput>
				<ButtonInput type="submit" btnVariant="primary" disabled={ isSending || ! canSendFeedback( form ) }>
					{ isSending ? __( 'Sending…', 'burst-statistics' ) : __( 'Send feedback', 'burst-statistics' ) }
				</ButtonInput>
			</div>
		</form>
	);
};

export default FeedbackForm;
