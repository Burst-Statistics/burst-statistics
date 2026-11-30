import { parse } from '@wordpress/blocks';
import { dispatch, select } from '@wordpress/data';
import {
	DraftBlock,
	DraftInsertRecord,
	mergeDraftBlocks,
	mergeDraftTitle,
	recordDraftInsert
} from './mergeDraftBlocks';

interface EditorSelectors {
	getEditorBlocks: () => DraftBlock[];
	getEditedPostAttribute: ( attribute: string ) => unknown;
}

interface EditorActions {
	editPost: ( edits: { title: string }) => void;
	resetEditorBlocks: ( blocks: DraftBlock[]) => void;
}

/** The previous insert of this editor session, so a second draft can replace it. */
let previousInsert: DraftInsertRecord | null = null;

/**
 * Put a draft into the post that is open in the editor.
 *
 * Works on the post's own blocks through `core/editor`, so it also works
 * while the editor shows the template around the post. Nothing is saved: the
 * author sees the result and decides what to keep. See mergeDraftBlocks() for
 * what is replaced and what is kept.
 *
 * @param title   - Draft title.
 * @param content - Serialized blocks of the draft.
 */
export const insertDraftIntoPost = ( title: string, content: string ): void => {
	const editor = select( 'core/editor' ) as EditorSelectors;
	const actions = dispatch( 'core/editor' ) as EditorActions;
	const draft = parse( content ) as DraftBlock[];

	const nextTitle = mergeDraftTitle( String( editor.getEditedPostAttribute( 'title' ) ?? '' ), title, previousInsert );

	actions.resetEditorBlocks( mergeDraftBlocks( editor.getEditorBlocks(), draft, previousInsert ) );
	actions.editPost({ title: nextTitle });

	previousInsert = recordDraftInsert( draft, nextTitle );
};
