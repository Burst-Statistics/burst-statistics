import type { YirCard, YirCardId, YirSections, YirTheme } from './types';

/**
 * Least multiple of a normal day that makes a day worth its own card.
 */
const MIN_PEAK_MULTIPLE = 1.5;

/**
 * Least multiple of the average conversion rate that makes a source worth its
 * own card.
 */
const MIN_SOURCE_MULTIPLE = 1.2;

/**
 * Words a card holds, roughly, so autoplay gives each card time to be read.
 */
const CARD_WORDS: Record<YirCardId, number> = {
	intro: 12,
	visitors: 22,
	attention: 26,
	peak: 34,
	pages: 30,
	sources: 32,
	revenue: 24,
	sales_day: 22,
	products: 28,
	converts: 26,
	goals: 22,
	world: 22,
	rhythm: 24,
	loyalty: 26,
	yoy: 24,
	persona: 30,
	upgrade: 30,
	outro: 16
};

const CARD_THEMES: Record<YirCardId, YirTheme> = {
	intro: 'forest',
	visitors: 'green',
	attention: 'sun',
	peak: 'night',
	pages: 'paper',
	sources: 'green',
	revenue: 'forest',
	sales_day: 'sun',
	products: 'paper',
	converts: 'night',
	goals: 'green',
	world: 'forest',
	rhythm: 'sun',
	loyalty: 'paper',
	yoy: 'night',
	persona: 'green',
	upgrade: 'paper',
	outro: 'forest'
};

/**
 * How long autoplay shows a card: long enough to read it, never shorter than
 * 8 or longer than 15 seconds.
 *
 * @param words Words on the card.
 * @return Milliseconds.
 */
// Exported for its unit test.
// fallow-ignore-next-line unused-export
export const readingTime = ( words: number ): number =>
	Math.max( 8000, Math.min( 15000, 5500 + words * 200 ) );

/**
 * Whether each card has data enough to say something true. A card without
 * enough data is left out rather than shown with a weak claim.
 */
const CARD_CONDITIONS: Array<[ YirCardId, ( s: YirSections, isPro: boolean ) => boolean ]> = [
	[ 'intro', () => true ],
	[ 'visitors', ( s ) => 0 < ( s.traffic?.visitors ?? 0 ) ],
	[ 'attention', ( s ) => 0 < ( s.traffic?.time_ms ?? 0 ) ],
	[ 'peak', ( s ) => ( s.peak_day?.multiple ?? 0 ) >= MIN_PEAK_MULTIPLE ],
	[ 'pages', ( s ) => 0 < ( s.pages?.top.length ?? 0 ) ],
	[ 'sources', ( s ) => 1 < ( s.sources?.categories.length ?? 0 ) ],
	[ 'revenue', ( s ) => 0 < ( s.sales?.orders ?? 0 ) ],
	[ 'sales_day', ( s ) => null != s.sales?.best_day && s.sales.best_day.multiple >= MIN_PEAK_MULTIPLE ],
	[ 'products', ( s ) => null != s.sales?.products.top_revenue ],
	[ 'converts', ( s ) => ( s.sales?.best_source?.multiple ?? 0 ) >= MIN_SOURCE_MULTIPLE ],
	[ 'goals', ( s ) => 0 < ( s.goals?.[0]?.completions ?? 0 ) ],
	[ 'world', ( s ) => 1 < ( s.world?.countries ?? 0 ) ],
	[ 'rhythm', ( s ) => 0 < ( s.rhythm?.peak.sessions ?? 0 ) ],
	[ 'loyalty', ( s ) => 0 < ( s.loyalty?.returning_share ?? 0 ) ],
	[ 'yoy', ( s ) => null != s.yoy && null !== s.yoy.visitors.change ],
	[ 'persona', ( s ) => undefined !== s.persona ],

	// Free counts only traffic, so it gets one card on what Pro adds.
	[ 'upgrade', ( s, isPro ) => ! isPro && undefined === s.sources ],
	[ 'outro', () => true ]
];

/**
 * The cards of a story, in order, from the counted sections.
 *
 * @param sections The counted sections.
 * @param isPro    Whether this is Burst Pro.
 * @return The cards to show.
 */
export function buildCards( sections: YirSections, isPro: boolean ): YirCard[] {
	return CARD_CONDITIONS
		.filter( ([ , shows ]) => shows( sections, isPro ) )
		.map( ([ id ]) => ({
			id,
			theme: CARD_THEMES[id],
			duration: readingTime( CARD_WORDS[id]),
			hold: 'intro' === id || 'outro' === id
		}) );
}

/**
 * Index of the card to move to, kept inside the story.
 *
 * @param current Index of the card shown.
 * @param step    Cards to move: -1 back, 1 forward.
 * @param count   Cards in the story.
 * @return The new index.
 */
export const stepCard = ( current: number, step: number, count: number ): number =>
	Math.max( 0, Math.min( count - 1, current + step ) );
