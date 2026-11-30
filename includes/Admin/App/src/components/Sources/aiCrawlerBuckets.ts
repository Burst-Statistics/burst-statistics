import { __ } from '@wordpress/i18n';

/**
 * Purpose buckets shown as cards and chart series, in display order.
 * The mixed search-bot bucket is counted but not charted.
 */
export const CHARTED_BUCKETS = [ 'training', 'indexing', 'live_fetch' ] as const;

export const BUCKET_COLORS: Record<string, string> = {
	training: '#8b5cf6',
	indexing: '#0ea5e9',
	live_fetch: '#10b981',
	mixed: '#94a3b8'
};

export const BUCKET_LABELS: Record<string, string> = {
	training: __( 'Training', 'burst-statistics' ),
	indexing: __( 'Answer indexing', 'burst-statistics' ),
	live_fetch: __( 'Live fetch for a user', 'burst-statistics' ),
	mixed: __( 'Search bots (mixed)', 'burst-statistics' )
};

export const BUCKET_DESCRIPTIONS: Record<string, string> = {
	training: __( 'Crawlers ingesting website content to train foundational AI models (GPTBot, ClaudeBot, Bytespider, CCBot, Amazonbot).', 'burst-statistics' ),
	indexing: __( 'Search retrieval bots indexing content for real-time generative search answers (OAI-SearchBot, PerplexityBot, Applebot).', 'burst-statistics' ),
	live_fetch: __( 'Direct browsing queries triggered when an end-user asks an AI assistant to read or cite a webpage in real time (ChatGPT-User, Claude-User).', 'burst-statistics' ),
	mixed: __( 'General web search engine bots (Googlebot, bingbot) that serve both web indexing and AI features.', 'burst-statistics' )
};

/**
 * One day in the stacked AI crawler chart. A type alias rather than an
 * interface, so it satisfies the index signature of Nivo's BarDatum.
 */
export type AICrawlerChartDatum = {
	date: string;
	training: number;
	indexing: number;
	live_fetch: number;
};
