import { useEffect, useRef, useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { doAction, getAction } from '@/utils/api';
import useDateRange from '@/hooks/useDateRange';
import { processUploadUntilDone, uploadChunksTo, type UploadProcessResponse } from '@/utils/chunkedUpload';
import { __ } from '@wordpress/i18n';

export interface AICrawlerBuckets {
	training: { hits: number; bytes: number; verified: number; claimed: number };
	indexing: { hits: number; bytes: number; verified: number; claimed: number };
	live_fetch: { hits: number; bytes: number; verified: number; claimed: number };
	mixed: { hits: number; bytes: number; verified: number; claimed: number };
}

export interface AICrawlerChartPoint {
	date: string;
	training: number;
	indexing: number;
	live_fetch: number;
	mixed: number;
}

export interface AICrawlerLogCoveredRange {
	min_date: string;
	max_date: string;
	hits: number;
	time: number;
}

export interface AICrawlerTopPage {
	page_url: string;
	bot: string;
	hits: number;
}

export interface AICrawlerSummary {
	active_source: 'cf' | 'log' | 'php';
	last_sync: number;
	date_start: string;
	date_end: string;
	log_covered_range?: AICrawlerLogCoveredRange | null;
	buckets: AICrawlerBuckets;
	total_ai_hits: number;
	chart: AICrawlerChartPoint[];
	top_live_pages: AICrawlerTopPage[];
}

export interface AICrawlerDetection {
	has_cloudflare: boolean;
	cf_host_managed?: boolean;
	readable_logs: string[];
	server_log_blocked_reason?: string | null;
	managed_host?: string | null;
	detected_cache: string | null;
	domain: string;
	cron_running: boolean;
	recommended_source: 'cf' | 'log' | 'php';
}

export interface AICrawlerStatus {
	active_source: 'cf' | 'log' | 'php';
	enabled: boolean;
	log_covered_range?: AICrawlerLogCoveredRange | null;
	cloudflare: {
		configured: boolean;
		zone_id: string;
		zone_name: string;
		last_synced: number;
		last_error: string;
	};
	log_reader: {
		configured: boolean;
		enabled: boolean;
		path: string;
		state: Record<string, unknown>;
		candidates: string[];
	};
	cache_exclude: boolean;
	detection?: AICrawlerDetection;
}

/**
 * Lightweight hook to fetch only AI crawler configuration status.
 *
 * @param isEnabled False skips the request, e.g. without a valid Pro license.
 * @return Status query state.
 */
export const useAICrawlerStatus = ( isEnabled = true ) => {
	return useQuery<AICrawlerStatus>({
		queryKey: [ 'aiCrawlerStatus' ],
		queryFn: () => getAction( 'get_ai_crawler_status' ),
		enabled: isEnabled
	});
};

/**
 * Summary of an ingested access log upload.
 */
export interface AICrawlerLogUploadResult {
	success: boolean;
	hits: number;
	skipped: number;
	min_date: string | null;
	max_date: string | null;
}

/**
 * Progress of a log upload: sending the file, unpacking a .gz log, then counting its crawler visits.
 */
export interface AICrawlerLogUploadProgress {
	phase: 'upload' | 'unpack' | 'process';
	percentage: number;
}

/**
 * Response of the process route: the summary so far and how far it got.
 */
interface AICrawlerLogProcessResponse extends AICrawlerLogUploadResult, UploadProcessResponse {}

/**
 * Upload an access log in chunks, then let the server count it in slices until it is done.
 *
 * Each slice fits the server's time limit and is stored, and the server deletes the log
 * when it is done. When the server keeps failing, what it counted stays stored, so the
 * error tells the user an upload of the same file continues.
 *
 * @param file Log file to upload.
 * @param onProgress Callback with the phase and percentage.
 * @param signal Stops the upload and the processing loop.
 * @return Ingest summary.
 */
const uploadLogFile = async( file: File, onProgress: ( progress: AICrawlerLogUploadProgress ) => void, signal: AbortSignal ): Promise<AICrawlerLogUploadResult> => {
	const { upload_id: uploadId } = await uploadChunksTo<{ upload_id: string }>(
		'ai-crawler',
		file,
		({ percentage }) => onProgress({ phase: 'upload', percentage }),
		undefined,
		signal
	);

	return processUploadUntilDone<AICrawlerLogProcessResponse>(
		'ai-crawler',
		uploadId,
		( percentage, response ) => onProgress({ phase: 'unpack' === response.phase ? 'unpack' : 'process', percentage }),
		__( 'The server stopped before the end of the log. The visits counted so far are saved. Upload the same file again in a few minutes to count the rest.', 'burst-statistics' ),
		undefined,
		signal
	);
};

/**
 * Custom hook to fetch AI crawler data, status, and perform credential actions.
 *
 * @return Hook methods and query state.
 */
// fallow-ignore-next-line complexity
export const useAICrawlerData = () => {
	const queryClient = useQueryClient();
	const { startDate, endDate } = useDateRange();
	const invalidateCrawlerQueries = () => {
		queryClient.invalidateQueries({ queryKey: [ 'aiCrawlerStatus' ] });
		queryClient.invalidateQueries({ queryKey: [ 'aiCrawlerSummary' ] });
	};

	const statusQuery = useQuery<AICrawlerStatus>({
		queryKey: [ 'aiCrawlerStatus' ],
		queryFn: () => getAction( 'get_ai_crawler_status' )
	});

	const summaryQuery = useQuery<AICrawlerSummary>({
		queryKey: [ 'aiCrawlerSummary', startDate, endDate ],
		queryFn: () => getAction( 'get_ai_crawler_summary', { date_start: startDate, date_end: endDate }, true )
	});

	const testAndSaveCfMutation = useMutation({
		mutationFn: ( params: { token: string; zone_id: string }) =>
			doAction( 'ai_crawler_test_cf', params ),
		onSuccess: invalidateCrawlerQueries
	});

	const disconnectCfMutation = useMutation({
		mutationFn: () => doAction( 'ai_crawler_disconnect_cf', {}),
		onSuccess: invalidateCrawlerQueries
	});

	const syncCfMutation = useMutation({
		mutationFn: () => doAction( 'ai_crawler_sync_cf', {}),
		onSuccess: invalidateCrawlerQueries
	});

	const testLogMutation = useMutation({
		mutationFn: ( params: { path: string }) =>
			doAction( 'ai_crawler_test_log', params )
	});

	const saveLogMutation = useMutation({
		mutationFn: ( params: { path: string }) =>
			doAction( 'ai_crawler_save_log', params ),
		onSuccess: invalidateCrawlerQueries
	});

	const runLogMutation = useMutation({
		mutationFn: () => doAction( 'ai_crawler_run_log', {}),
		onSuccess: invalidateCrawlerQueries
	});

	const disconnectLogMutation = useMutation({
		mutationFn: () => doAction( 'ai_crawler_disconnect_log', {}),
		onSuccess: invalidateCrawlerQueries
	});

	const disconnectSourceMutation = useMutation({
		mutationFn: ( params?: { source?: string }) => doAction( 'ai_crawler_disconnect', params || {}),
		onSuccess: invalidateCrawlerQueries
	});

	const saveMinimumMutation = useMutation({
		mutationFn: ( params?: { cache_exclude?: boolean }) => doAction( 'ai_crawler_save_minimum', params || {}),
		onSuccess: invalidateCrawlerQueries
	});

	const [ logUploadProgress, setLogUploadProgress ] = useState<AICrawlerLogUploadProgress | null>( null );

	// Aborted on unmount: the upload's state lives in this hook, so an upload that outlived it, such as
	// after the wizard closes, would run unseen until the next upload purged its sandbox. What the server
	// stored stays, so uploading the same file again continues.
	const logUploadAbort = useRef<AbortController | null>( null );
	useEffect( () => () => logUploadAbort.current?.abort(), []);
	const uploadLogMutation = useMutation({
		mutationFn: ( file: File ) => {
			logUploadAbort.current = new AbortController();
			return uploadLogFile( file, setLogUploadProgress, logUploadAbort.current.signal );
		},
		onSuccess: invalidateCrawlerQueries,
		onSettled: () => setLogUploadProgress( null )
	});

	return {
		status: statusQuery.data,
		summary: summaryQuery.data,
		isLoading: statusQuery.isLoading || summaryQuery.isLoading,
		isFetching: statusQuery.isFetching || summaryQuery.isFetching,
		summaryError: summaryQuery.error,
		refetch: () => {
			statusQuery.refetch();
			summaryQuery.refetch();
		},
		testAndSaveCf: testAndSaveCfMutation.mutateAsync,
		disconnectCf: disconnectCfMutation.mutateAsync,
		syncCf: syncCfMutation.mutateAsync,
		isSyncingCf: syncCfMutation.isPending,
		testLog: testLogMutation.mutateAsync,
		saveLog: saveLogMutation.mutateAsync,
		runLog: runLogMutation.mutateAsync,
		isRunningLog: runLogMutation.isPending,
		disconnectLog: disconnectLogMutation.mutateAsync,
		disconnectSource: disconnectSourceMutation.mutateAsync,
		saveMinimum: saveMinimumMutation.mutateAsync,
		uploadLog: uploadLogMutation.mutateAsync,
		isUploadingLog: uploadLogMutation.isPending,
		logUploadProgress
	};
};
