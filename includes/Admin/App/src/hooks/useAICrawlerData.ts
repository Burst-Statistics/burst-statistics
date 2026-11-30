import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { doAction, getAction } from '@/utils/api';
import useDateRange from '@/hooks/useDateRange';
import { uploadChunksTo } from '@/utils/chunkedUpload';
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
 * Upload an access log in chunks; the finalize route ingests it and deletes it.
 *
 * A large log can outlast the server's time limit. The server stores what it
 * counted in steps, so the error tells the user an upload of the same file continues.
 *
 * @param file Log file to upload.
 * @return Ingest summary.
 */
const uploadLogFile = ( file: File ): Promise<AICrawlerLogUploadResult> =>
	uploadChunksTo<AICrawlerLogUploadResult>(
		'ai-crawler',
		file,
		undefined,
		__( 'The server stopped before the end of the log. The visits counted so far are saved. Upload the same file again in a few minutes to count the rest.', 'burst-statistics' )
	);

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

	const uploadLogMutation = useMutation({
		mutationFn: uploadLogFile,
		onSuccess: invalidateCrawlerQueries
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
		isUploadingLog: uploadLogMutation.isPending
	};
};
