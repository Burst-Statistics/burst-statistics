import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import { processUploadUntilDone, uploadChunksTo, uploadFileInChunks } from './chunkedUpload';

const SETTINGS = { nonce: 'test-nonce', admin_ajax_url: '', is_mainwp: false };

Object.assign( globalThis, {
	burst_settings: { ...SETTINGS, rest_url: '' },
	window: { location: { protocol: 'http:', search: '' } }
});

/**
 * Upload a small file.
 *
 * @return The upload result.
 */
const uploadFile = () => uploadFileInChunks( new File([ 'x' ], 'export.csv' ) );

const realFetch = globalThis.fetch;

/**
 * Run an upload against a stubbed server and collect the requests.
 *
 * @param restUrl The site's REST url.
 * @return The requested urls and their headers.
 */
const uploadWithRestUrl = async( restUrl: string ): Promise<Array<{ url: string; headers: Record<string, string> }>> => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: restUrl };
	const requests: Array<{ url: string; headers: Record<string, string> }> = [];
	globalThis.fetch = ( async( url: string, init: RequestInit ) => {
		requests.push({ url, headers: init.headers as Record<string, string> });
		return new Response( JSON.stringify({ upload_id: 'abc', file_path: 'abc', filesize: 1 }), { status: 200 });
	}) as typeof fetch;

	await uploadFile();
	return requests;
};

/**
 * Get the error of an upload whose first request gets this response.
 *
 * @param response Stubbed response.
 * @return The thrown error.
 */
const uploadErrorFor = async( response: Response ): Promise<Error> => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	globalThis.fetch = ( async() => response ) as typeof fetch;

	return uploadFile().then(
		() => assert.fail( 'The upload should have failed.' ),
		( error: Error ) => error
	);
};

afterEach( () => {
	globalThis.fetch = realFetch;
});

test( 'a site in a subfolder uploads to its own REST url', async() => {
	const requests = await uploadWithRestUrl( 'http://example.com/blog/wp-json/' );

	assert.deepStrictEqual( requests.map( ({ url }) => url ), [
		'http://example.com/blog/wp-json/burst/v1/import/upload/init',
		'http://example.com/blog/wp-json/burst/v1/import/upload/chunk',
		'http://example.com/blog/wp-json/burst/v1/import/upload/finalize'
	]);
});

test( 'plain permalinks upload through rest_route', async() => {
	const requests = await uploadWithRestUrl( 'http://example.com/index.php?rest_route=/' );

	assert.deepStrictEqual( requests.map( ({ url }) => url ), [
		'http://example.com/index.php?rest_route=/burst/v1/import/upload/init',
		'http://example.com/index.php?rest_route=/burst/v1/import/upload/chunk',
		'http://example.com/index.php?rest_route=/burst/v1/import/upload/finalize'
	]);
});

test( 'an http REST url is upgraded on an https page', async() => {
	( globalThis as unknown as { window: object }).window = { location: { protocol: 'https:', search: '' } };
	const requests = await uploadWithRestUrl( 'http://example.com/wp-json/' );
	( globalThis as unknown as { window: object }).window = { location: { protocol: 'http:', search: '' } };

	assert.strictEqual( requests[ 0 ].url, 'https://example.com/wp-json/burst/v1/import/upload/init' );
});

test( 'every request sends the nonce, and the browser sets the multipart header of a chunk', async() => {
	const [ init, chunk, finalize ] = await uploadWithRestUrl( 'http://example.com/wp-json/' );

	for ( const { headers } of [ init, chunk, finalize ]) {
		assert.strictEqual( headers[ 'X-WP-Nonce' ], SETTINGS.nonce );
	}
	assert.strictEqual( init.headers[ 'Content-Type' ], 'application/json' );
	assert.strictEqual( chunk.headers[ 'Content-Type' ], undefined );
	assert.strictEqual( finalize.headers[ 'Content-Type' ], 'application/json' );
});

test( 'an html page instead of json gives a readable error', async() => {
	const error = await uploadErrorFor( new Response( '<!doctype html><html></html>', { status: 200 }) );

	assert.strictEqual( error.message, 'Failed to initialize upload session.' );
});

test( 'an error from the server is passed on', async() => {
	const error = await uploadErrorFor( new Response( JSON.stringify({ error: 'File type not allowed.' }), { status: 400 }) );

	assert.strictEqual( error.message, 'File type not allowed.' );
});

test( 'an upload scope uploads to its own routes and returns the finalize response', async() => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	const urls: string[] = [];
	globalThis.fetch = ( async( url: string ) => {
		urls.push( url );
		return new Response( JSON.stringify({ upload_id: 'abc', success: true, hits: 3 }), { status: 200 });
	}) as typeof fetch;

	const result = await uploadChunksTo<{ hits: number }>( 'ai-crawler', new File([ 'x' ], 'access.log' ) );

	assert.deepStrictEqual( urls, [
		'https://example.com/wp-json/burst/v1/ai-crawler/upload/init',
		'https://example.com/wp-json/burst/v1/ai-crawler/upload/chunk',
		'https://example.com/wp-json/burst/v1/ai-crawler/upload/finalize'
	]);
	assert.strictEqual( result.hits, 3 );
});

test( 'a server error during finalize shows the caller\'s message instead of WordPress\'s critical error text', async() => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	globalThis.fetch = ( async( url: string ) => {
		if ( url.endsWith( '/finalize' ) ) {

			// What a PHP time-limit fatal returns for a JSON request.
			return new Response( JSON.stringify({ code: 'internal_server_error', message: '<p>There has been a critical error on this website.</p>' }), { status: 500 });
		}
		return new Response( JSON.stringify({ upload_id: 'abc' }), { status: 200 });
	}) as typeof fetch;

	const error = await uploadChunksTo( 'ai-crawler', new File([ 'x' ], 'access.log' ), undefined, 'Upload the same file again.' ).then(
		() => assert.fail( 'The upload should have failed.' ),
		( failure: Error ) => failure
	);

	assert.strictEqual( error.message, 'Upload the same file again.' );
});

test( 'a server error with an error of our own routes passes that error on', async() => {
	const error = await uploadErrorFor( new Response( JSON.stringify({ error: 'Failed to save chunk to disk.' }), { status: 500 }) );

	assert.strictEqual( error.message, 'Failed to save chunk to disk.' );
});

test( 'a refused finalize passes on the server\'s own message', async() => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	globalThis.fetch = ( async( url: string ) => url.endsWith( '/finalize' ) ?
		new Response( JSON.stringify({ error: 'This log is still being processed.' }), { status: 409 }) :
		new Response( JSON.stringify({ upload_id: 'abc' }), { status: 200 }) ) as typeof fetch;

	const error = await uploadChunksTo( 'ai-crawler', new File([ 'x' ], 'access.log' ), undefined, 'Upload the same file again.' ).then(
		() => assert.fail( 'The upload should have failed.' ),
		( failure: Error ) => failure
	);

	assert.strictEqual( error.message, 'This log is still being processed.' );
});

/**
 * Run the process loop against stubbed responses, one per request, and collect the progress.
 *
 * @param responses Responses in request order.
 * @return The urls requested, the progress reported and the result or error.
 */
const processWith = async( responses: Response[]): Promise<{ urls: string[]; progress: number[]; outcome: { done: boolean; hits?: number } | Error }> => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	const urls: string[] = [];
	globalThis.fetch = ( async( url: string ) => {
		urls.push( url );
		return responses.shift() ?? assert.fail( 'No request was expected.' );
	}) as typeof fetch;

	const progress: number[] = [];
	const outcome = await processUploadUntilDone<{ done: boolean; offset: number; size: number; hits: number }>( 'ai-crawler', 'abc', ( percentage ) => progress.push( percentage ), 'Upload the same file again.', 0 ).catch( ( error: Error ) => error );
	return { urls, progress, outcome };
};

/**
 * A process route response.
 *
 * @param body Response fields.
 * @return JSON response with status 200.
 */
const processResponse = ( body: object ): Response => new Response( JSON.stringify( body ), { status: 200 });

test( 'processing calls the process route until it is done and reports the progress in between', async() => {
	const { urls, progress, outcome } = await processWith([
		processResponse({ done: false, offset: 250, size: 1000 }),
		processResponse({ done: false, offset: 600, size: 1000 }),
		processResponse({ done: true, offset: 1000, size: 1000, hits: 7 })
	]);

	assert.deepStrictEqual( urls, Array( 3 ).fill( 'https://example.com/wp-json/burst/v1/ai-crawler/upload/process' ) );
	assert.deepStrictEqual( progress, [ 25, 60 ]);
	assert.deepStrictEqual( outcome, { done: true, offset: 1000, size: 1000, hits: 7 });
});

test( 'a new phase counts as progress although its offset starts lower', async() => {
	const { progress, outcome } = await processWith([
		processResponse({ done: false, phase: 'unpack', offset: 5000, size: 1000 }),
		processResponse({ done: false, phase: 'parse', offset: 100, size: 5000 }),
		processResponse({ done: false, phase: 'parse', offset: 2500, size: 5000 }),
		processResponse({ done: true, phase: 'parse', offset: 5000, size: 5000, hits: 1 })
	]);

	assert.deepStrictEqual( progress, [ 99, 2, 50 ]);
	assert.strictEqual( ( outcome as { hits: number }).hits, 1 );
});

test( 'a failed process request is tried again and continues', async() => {
	const { urls, outcome } = await processWith([
		processResponse({ done: false, offset: 100, size: 1000 }),
		new Response( JSON.stringify({ code: 'internal_server_error', message: 'critical error' }), { status: 500 }),
		new Response( JSON.stringify({ error: 'This log is still being processed.' }), { status: 409 }),
		processResponse({ done: true, offset: 1000, size: 1000, hits: 2 })
	]);

	assert.strictEqual( urls.length, 4 );
	assert.strictEqual( ( outcome as { hits: number }).hits, 2 );
});

test( 'processing stops after three requests in a row without progress', async() => {
	const { urls, outcome } = await processWith([
		processResponse({ done: false, offset: 100, size: 1000 }),
		processResponse({ done: false, offset: 100, size: 1000 }),
		processResponse({ done: false, offset: 100, size: 1000 }),
		processResponse({ done: false, offset: 100, size: 1000 })
	]);

	assert.strictEqual( urls.length, 4 );
	assert.ok( outcome instanceof Error );
	assert.strictEqual( outcome.message, 'Upload the same file again.' );
});

test( 'processing passes on the last error after three failed requests in a row', async() => {
	const { urls, outcome } = await processWith( Array.from({ length: 3 }, () => new Response( JSON.stringify({ error: 'This log is still being processed.' }), { status: 409 }) ) );

	assert.strictEqual( urls.length, 3 );
	assert.ok( outcome instanceof Error );
	assert.strictEqual( outcome.message, 'This log is still being processed.' );
});

test( 'a refusal a retry cannot change ends processing with the server\'s message at once', async() => {
	const { urls, outcome } = await processWith([
		new Response( JSON.stringify({ error: 'This .gz file could not be unpacked.' }), { status: 400 })
	]);

	assert.strictEqual( urls.length, 1 );
	assert.ok( outcome instanceof Error );
	assert.strictEqual( outcome.message, 'This .gz file could not be unpacked.' );
});

test( 'an aborted process loop sends no further request and reports no progress', async() => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	const controller = new AbortController();
	const signals: Array<AbortSignal | null | undefined> = [];
	globalThis.fetch = ( async( url: string, init: RequestInit ) => {
		signals.push( init.signal );

		// The wizard closes while the first request is in flight.
		controller.abort();
		return processResponse({ done: false, offset: 100, size: 1000 });
	}) as typeof fetch;

	const progress: number[] = [];
	const outcome = await processUploadUntilDone( 'ai-crawler', 'abc', ( percentage ) => progress.push( percentage ), 'Upload the same file again.', 0, controller.signal ).catch( ( error: Error ) => error );

	assert.deepStrictEqual( signals, [ controller.signal ], 'One request, which the abort cancels in flight.' );
	assert.deepStrictEqual( progress, []);
	assert.ok( outcome instanceof Error );
	assert.strictEqual( outcome.name, 'AbortError' );
});

test( 'an aborted upload stops at the request in flight', async() => {
	( globalThis as unknown as { burst_settings: object }).burst_settings = { ...SETTINGS, rest_url: 'https://example.com/wp-json/' };
	const controller = new AbortController();
	const urls: string[] = [];
	globalThis.fetch = ( async( url: string, init: RequestInit ) => {
		init.signal?.throwIfAborted();
		urls.push( url );
		controller.abort();
		return new Response( JSON.stringify({ upload_id: 'abc' }), { status: 200 });
	}) as typeof fetch;

	const outcome = await uploadChunksTo( 'ai-crawler', new File([ 'x' ], 'access.log' ), undefined, undefined, controller.signal ).catch( ( error: Error ) => error );

	assert.deepStrictEqual( urls, [ 'https://example.com/wp-json/burst/v1/ai-crawler/upload/init' ]);
	assert.ok( outcome instanceof Error );
	assert.strictEqual( outcome.name, 'AbortError' );
});
