import assert from 'node:assert/strict';
import test from 'node:test';
import { QueryClient } from '@tanstack/react-query';
import { removeTermFromCache } from './removeTermFromCache';

test( 'a deleted term leaves the block and the expanded table, and nothing else', async() => {
	const client = new QueryClient();
	const rows = [ { term: 'one' }, { term: 'two' } ];
	client.setQueryData([ 'search_terms', 'block' ], rows );
	client.setQueryData([ 'search_terms', 'table' ], { data: rows, columns: [ 'term' ] });
	client.setQueryData([ 'pages' ], rows );

	await removeTermFromCache( client, 'one' );

	assert.deepStrictEqual( client.getQueryData([ 'search_terms', 'block' ]), [ { term: 'two' } ]);
	assert.deepStrictEqual( client.getQueryData([ 'search_terms', 'table' ]), { data: [ { term: 'two' } ], columns: [ 'term' ] });
	assert.deepStrictEqual( client.getQueryData([ 'pages' ]), rows );
	client.clear();
});

test( 'a request that started before the delete does not bring the term back', async() => {
	const client = new QueryClient();
	let respond: ( rows: { term: string }[]) => void = () => undefined;
	const fetching = client.fetchQuery({
		queryKey: [ 'search_terms', 'block' ],
		queryFn: () => new Promise<{ term: string }[]>( ( resolve ) => {
			respond = resolve;
		})
	});

	const removed = removeTermFromCache( client, 'one' );
	respond([ { term: 'one' }, { term: 'two' } ]);
	await fetching;
	await removed;

	assert.deepStrictEqual( client.getQueryData([ 'search_terms', 'block' ]), [ { term: 'two' } ]);
	client.clear();
});
