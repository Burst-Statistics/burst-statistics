import { create } from 'zustand';

/**
 * The block the feedback is about: its feedback id, which is sent, its
 * visible title, which only heads the panel, and its element, so the form
 * can open beside it instead of over it.
 */
export interface FeedbackTarget {
	type: 'block';
	blockId: string;
	title: string;
	anchor?: HTMLElement | null;
}

interface FeedbackState {
	target: FeedbackTarget | null;

	/** Counts openings, so switching to another block starts an empty form. */
	openCount: number;
	openFeedback: ( target: FeedbackTarget ) => void;
	closeFeedback: () => void;
}

/**
 * One feedback panel serves every block: a trigger sets the target,
 * FeedbackHost renders the panel while a target is set.
 */
export const useFeedbackStore = create<FeedbackState>()( ( set ) => ({
	target: null,
	openCount: 0,
	openFeedback: ( target ) => set( ( state ) => ({ target, openCount: state.openCount + 1 }) ),
	closeFeedback: () => set({ target: null })
}) );
