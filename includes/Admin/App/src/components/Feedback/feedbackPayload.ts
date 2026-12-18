import type { FeedbackTarget } from '@/store/useFeedbackStore';

export type FeedbackHelpful = 'yes' | 'no' | '';

export interface FeedbackForm {
	helpful: FeedbackHelpful;
	message: string;
	email: string;
}

export interface FeedbackPayload {
	type: FeedbackTarget['type'];
	block_id: string;
	page: string;
	helpful: FeedbackHelpful;
	message: string;
	email: string;
}

/**
 * A submission needs an answer to "Was this useful?" or a message. An email
 * alone says nothing.
 *
 * @param form The form state.
 * @return True when the form can be sent.
 */
export const canSendFeedback = ( form: FeedbackForm ): boolean =>
	'' !== form.helpful || '' !== form.message.trim();

/**
 * Build the data for the send_feedback action. The server sanitizes and
 * limits every field again: this only trims what the user typed.
 *
 * @param target The block or page the feedback is about.
 * @param page   The dashboard route, e.g. /statistics.
 * @param form   The form state.
 * @return The action data.
 */
export const buildFeedbackPayload = ( target: FeedbackTarget, page: string, form: FeedbackForm ): FeedbackPayload => ({
	type: target.type,
	block_id: target.blockId,
	page,
	helpful: form.helpful,
	message: form.message.trim(),
	email: form.email.trim()
});
