import type { AICrawlerBuckets, AICrawlerTopPage } from '@/hooks/useAICrawlerData';
import type { AICrawlerChartDatum } from '@/components/Sources/aiCrawlerBuckets';

/**
 * Sample numbers for the AI crawlers upsell. They are only rendered blurred
 * behind the upgrade card, so they never mix with a site's real data.
 */

// Requests per day, oldest first: a two-week spread with a weekly rhythm.
const SAMPLE_DAYS = [
	{ training: 412, indexing: 168, live_fetch: 54 },
	{ training: 386, indexing: 175, live_fetch: 61 },
	{ training: 455, indexing: 190, live_fetch: 72 },
	{ training: 398, indexing: 182, live_fetch: 68 },
	{ training: 371, indexing: 160, live_fetch: 49 },
	{ training: 240, indexing: 121, live_fetch: 33 },
	{ training: 226, indexing: 117, live_fetch: 29 },
	{ training: 430, indexing: 186, live_fetch: 66 },
	{ training: 468, indexing: 201, live_fetch: 75 },
	{ training: 441, indexing: 196, live_fetch: 81 },
	{ training: 419, indexing: 188, live_fetch: 77 },
	{ training: 392, indexing: 171, live_fetch: 58 },
	{ training: 251, indexing: 129, live_fetch: 37 },
	{ training: 238, indexing: 124, live_fetch: 35 }
];

/**
 * Build the sample chart for the two weeks before today, so the dates on the
 * axis look like the site's own recent history.
 *
 * @param {Date} today - Reference date; the last bar is the day before it.
 * @return {AICrawlerChartDatum[]} One stacked bar per day.
 */
export const getSampleChartData = ( today: Date = new Date() ): AICrawlerChartDatum[] =>
	SAMPLE_DAYS.map( ( day, index ) => {
		const date = new Date( today );
		date.setUTCDate( today.getUTCDate() - ( SAMPLE_DAYS.length - index ) );

		return {
			date: date.toISOString().slice( 0, 10 ),
			...day
		};
	});

/**
 * Sum the sample days into bucket totals, with most requests verified.
 *
 * @return {AICrawlerBuckets} Totals per purpose bucket.
 */
export const getSampleBuckets = (): AICrawlerBuckets => {
	const total = ( key: 'training' | 'indexing' | 'live_fetch' ): number =>
		SAMPLE_DAYS.reduce( ( sum, day ) => sum + day[ key ], 0 );

	const bucket = ( hits: number, verifiedShare: number ) => {
		const verified = Math.round( hits * verifiedShare );
		return { hits, bytes: 0, verified, claimed: hits - verified };
	};

	return {
		training: bucket( total( 'training' ), 0.82 ),
		indexing: bucket( total( 'indexing' ), 0.94 ),
		live_fetch: bucket( total( 'live_fetch' ), 0.97 ),
		mixed: bucket( 0, 1 )
	};
};

export const SAMPLE_TOP_PAGES: AICrawlerTopPage[] = [
	{ page_url: '/best-espresso-grinders/', bot: 'ChatGPT-User', hits: 214 },
	{ page_url: '/how-to-descale-a-coffee-machine/', bot: 'Perplexity-User', hits: 132 },
	{ page_url: '/pour-over-vs-french-press/', bot: 'Claude-User', hits: 97 },
	{ page_url: '/coffee-grind-size-chart/', bot: 'ChatGPT-User', hits: 76 }
];
