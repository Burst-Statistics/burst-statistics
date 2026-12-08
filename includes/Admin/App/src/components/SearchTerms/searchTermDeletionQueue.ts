import { create } from 'zustand';

/** How long a deleted term can be restored, in milliseconds. */
export const UNDO_WINDOW_MS = 6000;

/**
 * How long after the undo window the delete is sent. Covers the toast's exit
 * animation, so a click on a still visible "Undo" always works.
 */
const COMMIT_GRACE_MS = 400;

type DeletionState = {

	/** Terms that are no longer shown: waiting for the undo window, or being deleted. */
	hiddenTerms: ReadonlySet<string>;
};

/** Terms hidden from every search-terms table. */
export const useSearchTermDeletionStore = create<DeletionState>( () => ({ hiddenTerms: new Set() }) );

type DeletionRequest = {

	/** Deletes the terms on the server; rejects on failure. */
	send: ( terms: string[]) => Promise<void>;

	/** Removes the term from loaded data, before it stops being hidden. */
	onDeleted: ( term: string ) => Promise<void> | void;

	/** Tells the user that the term is still there. */
	onFailed: ( term: string ) => void;

	/** Closes the toast, because the term can no longer be restored. */
	closeUndo: ( term: string ) => void;
};

type ScheduledDeletion = DeletionRequest & { timer: ReturnType<typeof setTimeout> };

/** Deletions that can still be undone. */
const scheduled = new Map<string, ScheduledDeletion>();

/** Deletions that are waiting for an earlier request, or being sent. */
const committing = new Map<string, DeletionRequest>();

/** The last request. The API client aborts a request when the same one starts again, so they run one by one. */
let lastRequest: Promise<void> = Promise.resolve();

/**
 * Show or hide a term.
 *
 * @param {string}  term   - The search term.
 * @param {boolean} hidden - Whether the term is hidden.
 */
const setHidden = ( term: string, hidden: boolean ): void => {
	useSearchTermDeletionStore.setState( ( state ) => {
		const hiddenTerms = new Set( state.hiddenTerms );
		if ( hidden ) {
			hiddenTerms.add( term );
		} else {
			hiddenTerms.delete( term );
		}
		return { hiddenTerms };
	});
};

/**
 * Update the tables with the outcome of a delete.
 *
 * @param {string}          term    - The search term.
 * @param {DeletionRequest} request - The request and its callbacks.
 * @param {boolean}         deleted - Whether the server deleted the term.
 * @return {Promise<void>} Resolves when the outcome is handled.
 */
const settle = async( term: string, request: DeletionRequest, deleted: boolean ): Promise<void> => {
	try {
		await ( deleted ? request.onDeleted( term ) : request.onFailed( term ) );
	} finally {
		setHidden( term, false );
	}
};

/**
 * Delete terms in one request. Leaves out terms that a later flushDeletions()
 * took over, both before sending and when handling the outcome.
 *
 * @param {Map<string, DeletionRequest>} requests - The requests by term.
 * @return {Promise<void>} Resolves when the outcome is handled.
 */
const commit = async( requests: Map<string, DeletionRequest> ): Promise<void> => {
	const getCurrent = () => [ ...requests ].filter( ([ term, request ]) => committing.get( term ) === request );
	const toSend = getCurrent();
	if ( 0 === toSend.length ) {
		return;
	}

	const deleted = await toSend[0][1].send( toSend.map( ([ term ]) => term ) ).then( () => true, () => false );
	await Promise.all( getCurrent().map( ([ term, request ]) => {
		committing.delete( term );
		return settle( term, request, deleted );
	}) );
};

/**
 * Hide a term now and delete it when the undo window has passed.
 *
 * @param {string}          term    - The search term.
 * @param {DeletionRequest} request - The request and its callbacks.
 */
export const scheduleDeletion = ( term: string, request: DeletionRequest ): void => {
	if ( useSearchTermDeletionStore.getState().hiddenTerms.has( term ) ) {
		return;
	}

	const timer = setTimeout( () => {
		scheduled.delete( term );
		committing.set( term, request );
		lastRequest = lastRequest.then( () => commit( new Map([ [ term, request ] ]) ) );
	}, UNDO_WINDOW_MS + COMMIT_GRACE_MS );

	scheduled.set( term, { ...request, timer });
	setHidden( term, true );
};

/**
 * Show a term again, when it has not been sent to the server yet.
 *
 * @param {string} term - The search term.
 */
export const undoDeletion = ( term: string ): void => {
	const deletion = scheduled.get( term );
	if ( ! deletion ) {
		return;
	}

	clearTimeout( deletion.timer );
	scheduled.delete( term );
	setHidden( term, false );
};

/**
 * Send every unfinished deletion at once, because the page closes.
 *
 * Terms already being sent are included: this request replaces theirs.
 */
export const flushDeletions = (): void => {
	const requests = new Map<string, DeletionRequest>([ ...committing, ...scheduled ]);
	if ( 0 === requests.size ) {
		return;
	}

	scheduled.forEach( ( deletion ) => clearTimeout( deletion.timer ) );
	scheduled.clear();
	requests.forEach( ( request, term ) => {

		// A copy, so a commit that holds the original knows it was replaced.
		const replacement = { ...request };
		requests.set( term, replacement );
		committing.set( term, replacement );
		request.closeUndo( term );
	});

	lastRequest = commit( requests );
};

/**
 * The rows whose term is not hidden.
 *
 * @param {Object[]}            rows        - Search-term rows.
 * @param {ReadonlySet<string>} hiddenTerms - Terms to leave out.
 * @return {Object[]} The same array when nothing is hidden, so memoized values stay valid.
 */
export const withoutHiddenTerms = <Row extends { term?: string }>( rows: Row[], hiddenTerms: ReadonlySet<string> ): Row[] =>
	0 === hiddenTerms.size ? rows : rows.filter( ( row ) => ! hiddenTerms.has( row.term ?? '' ) );
