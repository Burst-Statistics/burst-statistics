import assert from 'node:assert/strict';
import test from 'node:test';
import {
	UNDO_WINDOW_MS,
	flushDeletions,
	scheduleDeletion,
	undoDeletion,
	useSearchTermDeletionStore,
	withoutHiddenTerms
} from './searchTermDeletionQueue';

const AFTER_WINDOW_MS = UNDO_WINDOW_MS + 1000;
const hidden = () => [ ...useSearchTermDeletionStore.getState().hiddenTerms ];
const settle = () => new Promise<void>( ( resolve ) => setImmediate( resolve ) );

/**
 * A request that records what it was asked to do.
 *
 * @param send Optional send implementation.
 * @return The request and the recorded calls.
 */
const createRequest = ( send: ( terms: string[]) => Promise<void> = async() => undefined ) => {
	const calls = { sent: [] as string[][], deleted: [] as string[], failed: [] as string[], closed: [] as string[] };
	return {
		calls,
		request: {
			send: ( terms: string[]) => {
				calls.sent.push( terms );
				return send( terms );
			},
			onDeleted: ( term: string ) => {
				calls.deleted.push( term );
			},
			onFailed: ( term: string ) => {
				calls.failed.push( term );
			},
			closeUndo: ( term: string ) => {
				calls.closed.push( term );
			}
		}
	};
};

test( 'a term is hidden at once and deleted after the undo window', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });
	const { calls, request } = createRequest();

	scheduleDeletion( 'spam', request );
	assert.deepStrictEqual( hidden(), [ 'spam' ]);
	t.mock.timers.tick( UNDO_WINDOW_MS );
	await settle();
	assert.deepStrictEqual( calls.sent, []);

	t.mock.timers.tick( 1000 );
	await settle();
	assert.deepStrictEqual( calls.sent, [ [ 'spam' ] ]);
	assert.deepStrictEqual( calls.deleted, [ 'spam' ]);
	assert.deepStrictEqual( hidden(), []);
});

test( 'undo shows the term again and sends nothing', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });
	const { calls, request } = createRequest();

	scheduleDeletion( 'spam', request );
	undoDeletion( 'spam' );
	t.mock.timers.tick( AFTER_WINDOW_MS );
	await settle();

	assert.deepStrictEqual( hidden(), []);
	assert.deepStrictEqual( calls.sent, []);
});

test( 'a failed delete shows the term again', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });
	const { calls, request } = createRequest( async() => {
		throw new Error( 'refused' );
	});

	scheduleDeletion( 'spam', request );
	t.mock.timers.tick( AFTER_WINDOW_MS );
	await settle();

	assert.deepStrictEqual( calls.failed, [ 'spam' ]);
	assert.deepStrictEqual( calls.deleted, []);
	assert.deepStrictEqual( hidden(), []);
});

test( 'the next delete waits for the one before it', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });
	let finishFirst: () => void = () => undefined;
	const first = createRequest( () => new Promise<void>( ( resolve ) => {
		finishFirst = resolve;
	}) );
	const second = createRequest();

	scheduleDeletion( 'one', first.request );
	scheduleDeletion( 'two', second.request );
	t.mock.timers.tick( AFTER_WINDOW_MS );
	await settle();
	assert.deepStrictEqual( second.calls.sent, []);

	finishFirst();
	await settle();
	assert.deepStrictEqual( second.calls.sent, [ [ 'two' ] ]);
	assert.deepStrictEqual( hidden(), []);
});

test( 'closing the page sends all unfinished deletes in one request', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });
	const { calls, request } = createRequest();

	scheduleDeletion( 'one', request );
	scheduleDeletion( 'two', request );
	flushDeletions();
	t.mock.timers.tick( AFTER_WINDOW_MS );
	await settle();

	assert.deepStrictEqual( calls.sent, [ [ 'one', 'two' ] ]);
	assert.deepStrictEqual( calls.closed, [ 'one', 'two' ]);
	assert.deepStrictEqual( hidden(), []);
});

test( 'closing the page takes over running and waiting deletes', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });

	// Like the API client: a new request aborts the running one.
	let abortRunning: () => void = () => undefined;
	let finishRunning: () => void = () => undefined;
	const { calls, request } = createRequest( () => {
		abortRunning();
		return new Promise<void>( ( resolve, reject ) => {
			finishRunning = resolve;
			abortRunning = () => reject( new Error( 'aborted' ) );
		});
	});

	scheduleDeletion( 'one', request );
	scheduleDeletion( 'two', request );
	t.mock.timers.tick( AFTER_WINDOW_MS );
	scheduleDeletion( 'three', request );
	await settle();
	flushDeletions();
	await settle();
	assert.deepStrictEqual( calls.sent, [ [ 'one' ], [ 'one', 'two', 'three' ] ]);
	assert.deepStrictEqual( calls.failed, []);

	finishRunning();
	await settle();
	assert.deepStrictEqual( calls.deleted, [ 'one', 'two', 'three' ]);
	assert.deepStrictEqual( hidden(), []);
});

test( 'closing the page again includes the deletes of the first time', async( t ) => {
	t.mock.timers.enable({ apis: [ 'setTimeout' ] });
	let abortRunning: () => void = () => undefined;
	let finishRunning: () => void = () => undefined;
	const { calls, request } = createRequest( () => {
		abortRunning();
		return new Promise<void>( ( resolve, reject ) => {
			finishRunning = resolve;
			abortRunning = () => reject( new Error( 'aborted' ) );
		});
	});

	scheduleDeletion( 'one', request );
	flushDeletions();
	scheduleDeletion( 'two', request );
	flushDeletions();
	await settle();
	finishRunning();
	await settle();

	assert.deepStrictEqual( calls.sent, [ [ 'one' ], [ 'one', 'two' ] ]);
	assert.deepStrictEqual( calls.failed, []);
	assert.deepStrictEqual( calls.deleted, [ 'one', 'two' ]);
	assert.deepStrictEqual( hidden(), []);
});

test( 'only hidden terms are left out of the rows', () => {
	const rows = [ { term: 'one' }, { term: 'two' } ];

	assert.strictEqual( withoutHiddenTerms( rows, new Set() ), rows );
	assert.deepStrictEqual( withoutHiddenTerms( rows, new Set([ 'one' ]) ), [ { term: 'two' } ]);
});
