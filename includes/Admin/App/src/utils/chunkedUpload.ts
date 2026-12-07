import { __, sprintf } from '@wordpress/i18n';
import { siteUrl } from '@/utils/siteUrl';

declare const burst_settings: {
	nonce: string;
};

export interface ChunkedUploadProgress {
	chunkIndex: number;
	totalChunks: number;
	percentage: number;
	bytesUploaded: number;
	totalBytes: number;
}

export interface ChunkedUploadResult {
	uploadId: string;
	filePath: string;
	fileSize: number;
}

interface UploadInitResponse {
	upload_id: string;
}

interface UploadFinalizeResponse {
	upload_id?: string;
	file_path: string;
	filesize: number;
}

interface ApiErrorResponse {
	message?: string;
	error?: string;
}

/**
 * Post to an upload route and return its JSON response.
 *
 * The route is appended to the site's REST url, which holds the subfolder and,
 * on plain permalinks, the rest_route query argument.
 *
 * @param scope Upload scope: the route segment before /upload/, such as 'import'.
 * @param route Route below burst/v1/{scope}/upload/.
 * @param body Request body.
 * @param fallbackError Message when the response names no error of its own, and for a server error (5xx) without one.
 * @param headers Extra request headers.
 * @param signal Aborts the request, such as when the component that started the upload unmounts.
 * @return Promise resolving to the parsed response.
 * @throws Error when the request fails or the response is not JSON, such as an HTML page from a wrong url. Its status is the HTTP status when the server answered.
 */
// fallow-ignore-next-line complexity
const postToUploadRoute = async <T>(
	scope: string,
	route: string,
	body: BodyInit,
	fallbackError: string,
	headers: Record<string, string> = {},
	signal?: AbortSignal
): Promise<T> => {

	// A browser request to the site's own REST url, and scope and route are literals from the calling code, so this is not SSRF.
	// nosemgrep
	const response = await fetch( `${ siteUrl() }burst/v1/${ scope }/upload/${ route }`, {
		method: 'POST',
		headers: {
			'X-WP-Nonce': burst_settings?.nonce || '',
			...headers
		},
		body,
		signal
	});
	const data: ( T & ApiErrorResponse ) | null = await response.json().catch( () => null );

	// A server error without an error of our own routes is a PHP fatal, such as a time limit:
	// WordPress then answers with its generic "critical error" HTML as the message. The caller's
	// message says what to do instead.
	if ( 500 <= response.status && ! data?.error ) {
		throw Object.assign( new Error( fallbackError ), { status: response.status });
	}

	if ( ! response.ok || null === data ) {
		throw Object.assign( new Error( data?.message || data?.error || fallbackError ), { status: response.status });
	}

	return data;
};

/**
 * Upload a file in 2MB slices to an upload scope, so server upload limits do not apply.
 *
 * @param scope Upload scope: the route segment before /upload/, such as 'ai-crawler'.
 * @param file File object selected from file input or dropzone.
 * @param onProgress Callback invoked as each chunk completes.
 * @param finalizeError Message when finalizing fails without an error of its own, such as a server timeout.
 * @param signal Aborts the upload at the request in flight.
 * @return Promise resolving to the finalize route's response.
 */
export const uploadChunksTo = async <T>(
	scope: string,
	file: File,
	onProgress?: ( progress: ChunkedUploadProgress ) => void,
	finalizeError?: string,
	signal?: AbortSignal
): Promise<T> => {
	const CHUNK_SIZE = 2 * 1024 * 1024; // 2 MB per slice
	const totalChunks = Math.max( 1, Math.ceil( file.size / CHUNK_SIZE ) );
	const cleanFilename = file.name.replace( /[^a-zA-Z0-9._-]/g, '_' );
	const jsonHeaders = { 'Content-Type': 'application/json' };

	// 1. Initialize upload session
	const initData = await postToUploadRoute<UploadInitResponse>(
		scope,
		'init',
		JSON.stringify({
			filename: cleanFilename,
			filesize: file.size,
			total_chunks: totalChunks
		}),
		__( 'Failed to initialize upload session.', 'burst-statistics' ),
		jsonHeaders,
		signal
	);
	const uploadId = initData.upload_id;

	// 2. Stream chunks sequentially
	for ( let i = 0; i < totalChunks; i++ ) {
		const start = i * CHUNK_SIZE;
		const end = Math.min( start + CHUNK_SIZE, file.size );
		const chunkBlob = file.slice( start, end );

		const formData = new FormData();
		formData.append( 'upload_id', uploadId );
		formData.append( 'chunk_index', i.toString() );
		formData.append( 'file', chunkBlob, `chunk_${ i }.part` );

		await postToUploadRoute(
			scope,
			'chunk',
			formData,
			sprintf(

				/* translators: %d: number of the file slice that failed to upload. */
				__( 'Failed to upload chunk #%d.', 'burst-statistics' ),
				i + 1
			),
			{},
			signal
		);

		if ( onProgress ) {
			const uploaded = Math.min( end, file.size );
			onProgress({
				chunkIndex: i,
				totalChunks,
				percentage: Math.round( ( ( i + 1 ) / totalChunks ) * 100 ),
				bytesUploaded: uploaded,
				totalBytes: file.size
			});
		}
	}

	// 3. Finalize upload session
	return postToUploadRoute<T>(
		scope,
		'finalize',
		JSON.stringify({
			upload_id: uploadId
		}),
		finalizeError ?? __( 'Failed to finalize uploaded file.', 'burst-statistics' ),
		jsonHeaders,
		signal
	);
};

/**
 * Response of a process route: whether the upload is done, and how far it got in its current phase.
 */
export interface UploadProcessResponse {
	done: boolean;
	offset: number;
	size: number;
	phase?: string;
}

/**
 * Times in a row a process request may fail or make no progress before the upload stops.
 */
const MAX_FAILED_PROCESS_STEPS = 3;

/**
 * Client errors a retry can change: a timeout, the log still being processed, and a rate limit.
 */
const RETRYABLE_STATUSES = [ 408, 409, 429 ];

/**
 * Post one request to the process route, returning a failure instead of throwing it.
 *
 * @param scope Upload scope: the route segment before /upload/.
 * @param uploadId Upload id from the finalize route.
 * @param stoppedError Message when the failure names no error of its own.
 * @param signal Aborts the request.
 * @return Promise resolving to the response, or to the error of a failed request.
 */
const postProcessStep = <T extends UploadProcessResponse>( scope: string, uploadId: string, stoppedError: string, signal?: AbortSignal ): Promise<T | Error> =>
	postToUploadRoute<T>(
		scope,
		'process',
		JSON.stringify({ upload_id: uploadId }),
		stoppedError,
		{ 'Content-Type': 'application/json' },
		signal
	).catch( ( error: unknown ) => ( error instanceof Error ? error : new Error( stoppedError ) ) );

/**
 * Whether trying a failed request again can change its outcome: a network error, a server
 * error (5xx) or one of RETRYABLE_STATUSES, but not another refusal (4xx).
 *
 * @param error Error of the failed request, with the HTTP status when the server answered.
 * @return True when the request is worth trying again.
 */
const isRetryable = ( error: Error ): boolean => {
	const status = ( error as Error & { status?: number }).status ?? 0;
	return 400 > status || 500 <= status || RETRYABLE_STATUSES.includes( status );
};

/**
 * Whether a response got further than the one before: a new phase, or a higher offset in the same phase.
 *
 * @param response Response of this request.
 * @param previous Response of the request before, or null for the first.
 * @return True when the upload made progress.
 */
const hasProgressed = ( response: UploadProcessResponse, previous: UploadProcessResponse | null ): boolean =>
	null === previous || response.phase !== previous.phase || response.offset > previous.offset;

/**
 * Count a failed request and wait before the next try, or end the upload when a retry cannot help.
 *
 * There is no wait after the last failure, so the upload stops right away then.
 *
 * @param error Error of the failed request.
 * @param failures Failed requests in a row before this one.
 * @param retryDelayMs Milliseconds to wait between tries.
 * @return Promise resolving to the failed requests in a row, this one included.
 * @throws Error the request's own error when it is not worth trying again.
 */
const countFailedStep = async( error: Error, failures: number, retryDelayMs: number ): Promise<number> => {
	if ( ! isRetryable( error ) ) {
		throw error;
	}
	const count = failures + 1;
	await new Promise( ( resolve ) => setTimeout( resolve, MAX_FAILED_PROCESS_STEPS > count ? retryDelayMs : 0 ) );
	return count;
};

/**
 * Call the process route of a finalized upload until it reports done.
 *
 * Each request handles a slice that fits the server's time limit and stores it. A failed
 * request, such as a server that stopped it early, is tried again: the next request
 * continues from what the server stored. The retries together outlast one server slice,
 * so a request whose response was lost does not fail the upload while the server still
 * holds the log. A refusal that a retry cannot change, any other 4xx, ends the upload
 * with the server's message right away.
 *
 * @param scope Upload scope: the route segment before /upload/, such as 'ai-crawler'.
 * @param uploadId Upload id from the finalize route.
 * @param onProgress Callback with the percentage of the current phase and the response, after each request that is not the last.
 * @param stoppedError Message when the upload stops without an error of its own.
 * @param retryDelayMs Milliseconds to wait before trying a failed request again; two waits outlast a server slice of 20 seconds plus storing it.
 * @param signal Stops the loop: no further request and no progress callback once aborted.
 * @return Promise resolving to the last response, which reports done.
 * @throws Error after MAX_FAILED_PROCESS_STEPS failed requests or requests without progress in a row, or the abort reason once aborted.
 */
export const processUploadUntilDone = async <T extends UploadProcessResponse>(
	scope: string,
	uploadId: string,
	onProgress: ( percentage: number, response: T ) => void,
	stoppedError: string,
	retryDelayMs = 15000,
	signal?: AbortSignal
): Promise<T> => {
	let lastError = new Error( stoppedError );
	let previous: T | null = null;
	let failures = 0;
	while ( MAX_FAILED_PROCESS_STEPS > failures ) {
		const outcome = await postProcessStep<T>( scope, uploadId, stoppedError, signal );

		// An aborted request fails like a network error, which would otherwise be retried.
		signal?.throwIfAborted();
		if ( outcome instanceof Error ) {
			lastError = outcome;
			failures = await countFailedStep( outcome, failures, retryDelayMs );
			continue;
		}
		if ( outcome.done ) {
			return outcome;
		}
		failures = hasProgressed( outcome, previous ) ? 0 : failures + 1;
		lastError = new Error( stoppedError );
		previous = outcome;
		onProgress( Math.min( 99, Math.floor( ( 100 * outcome.offset ) / Math.max( 1, outcome.size ) ) ), outcome );
	}
	throw lastError;
};

/**
 * Uploads large analytics export files in 2MB slices to bypass server upload limits.
 *
 * @param file File object selected from file input or dropzone.
 * @param onProgress Callback invoked as each chunk completes.
 * @return Promise resolving to finalized file path on server.
 */
export const uploadFileInChunks = async(
	file: File,
	onProgress?: ( progress: ChunkedUploadProgress ) => void
): Promise<ChunkedUploadResult> => {
	const finalizeData = await uploadChunksTo<UploadFinalizeResponse>( 'import', file, onProgress );

	const resolvedId = finalizeData.upload_id || finalizeData.file_path;

	return {
		uploadId: resolvedId,
		filePath: resolvedId,
		fileSize: finalizeData.filesize
	};
};
