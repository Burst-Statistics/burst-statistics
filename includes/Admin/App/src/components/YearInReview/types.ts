/**
 * Shapes of the year in review the server sends (`burst_get_data`, type
 * `year-in-review`). Every section is optional: a site counts only the
 * sections its plan has, and a section whose query kept failing is left out.
 */

export interface YirSource {
	name: string;
	category: string;
}

export interface YirPage {
	title: string;
	url: string;
	views: number;
	avg_ms: number;
}

export interface YirTraffic {
	visitors: number;
	sessions: number;
	pageviews: number;
	bounce_rate: number;
	time_ms: number;
	median_daily: number;
	first_day: string;
	daily: number[];
}

export interface YirPeakDay {
	date: string;
	index: number;
	visitors: number;
	multiple: number;
	source: YirSource | null;
	source_share: number;
	page: { title: string; url: string } | null;
	page_share: number;
}

export interface YirSources {
	categories: Array<{ key: string; sessions: number; share: number }>;
	top: Array<YirSource & { sessions: number; share: number }>;
	rising: ( YirSource & { multiple: number }) | null;
}

export interface YirWorld {
	countries: number;
	cities: number;
	top_countries: Array<{ code: string; sessions: number; share: number }>;
	top_city: { city: string; country_code: string } | null;
}

export interface YirRhythm {
	grid: number[][];
	peak: { weekday: number; hour: number; sessions: number };
	devices: Array<{ name: string; share: number }>;
}

export interface YirLoyalty {
	returning_share: number;
	top_visitor: { sessions: number; days: number } | null;
}

export interface YirGoal {
	title: string;
	completions: number;
}

export interface YirProduct {
	title: string;
	image: string;
	units: number;
	revenue: number;
}

export interface YirSales {
	currency: string;
	revenue: number;
	orders: number;
	aov: number;
	rate: number;
	monthly: number[];
	best_day: { date: string; revenue: number; orders: number; multiple: number } | null;
	products: { top_revenue: YirProduct | null; top_units: YirProduct | null };
	best_source: ( YirSource & { rate: number; multiple: number }) | null;
	store: { platform: string; revenue: number; orders: number } | null;
}

export interface YirComparison {
	now: number;
	prev: number;
	change: number | null;
}

export interface YirYoy {
	year: number;
	visitors: YirComparison;
	pageviews: YirComparison;
	orders?: YirComparison;
	revenue?: YirComparison;
}

export interface YirPersona {
	type: 'answer' | 'regular' | 'talk' | 'inbox' | 'all_rounder';
	traits: string[];
}

export interface YirSections {
	traffic?: YirTraffic;
	peak_day?: YirPeakDay | null;
	pages?: { top: YirPage[]; most_read: YirPage | null };
	sources?: YirSources;
	world?: YirWorld;
	rhythm?: YirRhythm;
	loyalty?: YirLoyalty;
	goals?: YirGoal[];
	sales?: YirSales | null;
	yoy?: YirYoy | null;
	persona?: YirPersona;
}

export type YirStatus = 'ready' | 'counting' | 'not_enough_data' | 'unavailable';

export interface YearInReviewResponse {
	status: YirStatus;
	year: number;
	site?: string;
	sections?: YirSections;
}

/** The look of a card; the player wipes between them. */
export type YirTheme = 'forest' | 'green' | 'sun' | 'paper' | 'night';

export type YirCardId =
	| 'intro'
	| 'visitors'
	| 'attention'
	| 'peak'
	| 'pages'
	| 'sources'
	| 'revenue'
	| 'sales_day'
	| 'products'
	| 'converts'
	| 'goals'
	| 'world'
	| 'rhythm'
	| 'loyalty'
	| 'yoy'
	| 'persona'
	| 'upgrade'
	| 'outro';

export interface YirCard {
	id: YirCardId;
	theme: YirTheme;

	/** How long autoplay shows the card, in milliseconds. */
	duration: number;

	/** Whether autoplay waits on this card until the user moves on. */
	hold: boolean;
}

/** What every card gets: the counted story of a ready year. */
export interface YirStory {
	year: number;
	site: string;
	sections: YirSections;
	isPro: boolean;
}
