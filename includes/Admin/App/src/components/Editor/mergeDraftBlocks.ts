export interface DraftBlock {
	clientId: string;
	name: string;
	attributes: Record<string, unknown>;
}

/** What the last insert put into the post: block id => signature, plus the title it set. */
export interface DraftInsertRecord {
	blocks: Record<string, string>;
	title: string;
}

/**
 * Describe a block by its type and text, to see later whether the author changed it.
 *
 * @param block - Block in the editor.
 * @return Block name and content as one string.
 */
const blockSignature = ( block: DraftBlock ): string => `${ block.name }|${ String( block.attributes.content ?? '' ) }`;

/**
 * Whether a block is a paragraph without text, as a new post starts with.
 *
 * @param block - Block in the editor.
 * @return True for an empty paragraph.
 */
const isEmptyParagraph = ( block: DraftBlock ): boolean =>
	'core/paragraph' === block.name && '' === String( block.attributes.content ?? '' ).trim();

/**
 * Whether every block of the previous insert is still in the post, unchanged.
 *
 * @param existing - Blocks in the post now.
 * @param previous - Record of the previous insert, null when there was none.
 * @return True when the previous insert can be replaced without losing edits.
 */
const isPreviousInsertUntouched = ( existing: DraftBlock[], previous: DraftInsertRecord | null ): previous is DraftInsertRecord => {
	const ids = Object.keys( previous?.blocks ?? {});

	return 0 < ids.length && ids.every( ( id ) => {
		const block = existing.find( ( candidate ) => candidate.clientId === id );
		return undefined !== block && blockSignature( block ) === previous?.blocks[ id ];
	});
};

/**
 * Record what an insert put into the post.
 *
 * @param draft - The inserted blocks.
 * @param title - The post title after the insert.
 * @return Record to pass to the next merge.
 */
export const recordDraftInsert = ( draft: DraftBlock[], title: string ): DraftInsertRecord => ({
	blocks: Object.fromEntries( draft.map( ( block ) => [ block.clientId, blockSignature( block ) ]) ),
	title
});

/**
 * Work out the post's blocks after adding a draft.
 *
 * - The previous insert of this session, when nobody edited it, is replaced in
 *   place: an outline followed by a full draft does not repeat the headings.
 * - A post with only empty paragraphs is filled.
 * - Anything else stays as it is and the draft goes below it. Blocks the
 *   author wrote or changed are never removed.
 *
 * @param existing - Blocks in the post now.
 * @param draft    - Blocks of the draft.
 * @param previous - Record of the previous insert, null when there was none.
 * @return The blocks the post should hold.
 */
export const mergeDraftBlocks = ( existing: DraftBlock[], draft: DraftBlock[], previous: DraftInsertRecord | null ): DraftBlock[] => {
	if ( isPreviousInsertUntouched( existing, previous ) ) {
		const isFromPreviousInsert = ( block: DraftBlock ): boolean => block.clientId in previous.blocks;
		const before = existing.slice( 0, existing.findIndex( isFromPreviousInsert ) );
		const after = existing.slice( before.length ).filter( ( block ) => ! isFromPreviousInsert( block ) );

		return [ ...before, ...draft, ...after ];
	}

	if ( existing.every( isEmptyParagraph ) ) {
		return draft;
	}

	return [ ...existing, ...draft ];
};

/**
 * Work out the post title after adding a draft.
 *
 * A title the author typed is kept. An empty title, or the title a previous
 * insert set, is replaced by the draft's.
 *
 * @param currentTitle - Title of the post now.
 * @param draftTitle   - Title of the draft.
 * @param previous     - Record of the previous insert, null when there was none.
 * @return The title the post should have.
 */
export const mergeDraftTitle = ( currentTitle: string, draftTitle: string, previous: DraftInsertRecord | null ): string => {
	const current = currentTitle.trim();

	return '' === current || current === previous?.title ? draftTitle : currentTitle;
};
