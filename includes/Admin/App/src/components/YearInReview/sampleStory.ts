// Sample stories for Storybook and the render test, not shipped code.
// fallow-ignore-file unused-file
import type { YirSections, YirStory } from './types';

/**
 * A made-up year, for Storybook and tests. The visitors per day rise towards
 * the end of the year, with one busy day in March.
 */
const daily = Array.from({ length: 365 }, ( _, day ) => Math.round( 40 + day * 0.25 + 12 * Math.sin( day / 6 ) + ( 62 === day ? 900 : 0 ) ) );

const PRO_SECTIONS: YirSections = {
	traffic: { visitors: 48210, sessions: 61004, pageviews: 142880, bounce_rate: 41.2, time_ms: 1188000000, median_daily: 120, first_day: '2026-01-01', daily },
	peak_day: { date: '2026-03-04', index: 62, visitors: 1043, multiple: 8.7, source: { name: 'news.ycombinator.com', category: 'referral' }, source_share: 0.62, page: { title: 'How we cut our page weight in half', url: '/page-weight/' }, page_share: 0.48 },
	pages: {
		top: [
			{ title: '/', url: '/', views: 30120, avg_ms: 21000 },
			{ title: 'How we cut our page weight in half', url: '/page-weight/', views: 12880, avg_ms: 184000 },
			{ title: 'Pricing', url: '/pricing/', views: 9410, avg_ms: 52000 },
			{ title: 'A beginner’s guide to privacy-friendly analytics', url: '/guide/', views: 7302, avg_ms: 240000 },
			{ title: 'Contact', url: '/contact/', views: 3120, avg_ms: 30000 }
		],
		most_read: { title: 'A beginner’s guide to privacy-friendly analytics', url: '/guide/', views: 7302, avg_ms: 240000 }
	},
	sources: {
		categories: [ { key: 'search', sessions: 31200, share: 0.51 }, { key: 'direct', sessions: 14100, share: 0.23 }, { key: 'social', sessions: 7400, share: 0.12 }, { key: 'referral', sessions: 5200, share: 0.085 }, { key: 'aiReferral', sessions: 1900, share: 0.031 }, { key: 'email', sessions: 1204, share: 0.02 } ],
		top: [],
		rising: { name: 'chatgpt.com', category: 'aiReferral', multiple: 6.2 }
	},
	world: { countries: 87, cities: 1240, top_countries: [ { code: 'NL', sessions: 21000, share: 0.34 }, { code: 'DE', sessions: 9000, share: 0.15 }, { code: 'US', sessions: 7800, share: 0.13 }, { code: 'BE', sessions: 5100, share: 0.08 }, { code: 'GB', sessions: 3000, share: 0.05 } ], top_city: { city: 'Amsterdam', country_code: 'NL' } },
	rhythm: { grid: Array.from({ length: 7 }, ( _, weekday ) => Array.from({ length: 24 }, ( __, hour ) => Math.round( ( 0 < weekday && 6 > weekday ? 1 : 0.5 ) * Math.max( 0, Math.sin( ( hour - 6 ) / 5 ) ) * 400 ) ) ), peak: { weekday: 2, hour: 14, sessions: 400 }, devices: [ { name: 'desktop', share: 0.58 }, { name: 'mobile', share: 0.39 }, { name: 'tablet', share: 0.03 } ] },
	loyalty: { returning_share: 0.27, top_visitor: { sessions: 212, days: 168 } },
	goals: [ { title: 'Newsletter sign-up', completions: 1840 }, { title: 'Contact form', completions: 412 }, { title: 'Download brochure', completions: 160 } ],
	sales: {
		currency: 'EUR', revenue: 184300, orders: 2210, aov: 83.4, rate: 0.036,
		monthly: [ 9000, 10200, 18700, 12100, 13300, 12900, 11800, 12400, 15300, 16100, 21700, 30800 ],
		best_day: { date: '2026-11-27', revenue: 6120, orders: 71, multiple: 11.4 },
		products: { top_revenue: { title: 'Annual plan', image: '', units: 412, revenue: 61800 }, top_units: { title: 'Starter kit', image: '', units: 820, revenue: 24600 } },
		best_source: { name: 'newsletter', category: 'email', rate: 0.091, multiple: 2.5 },
		store: { platform: 'woocommerce', revenue: 201450, orders: 2398 }
	},
	yoy: { year: 2025, visitors: { now: 48210, prev: 36900, change: 0.3065 }, pageviews: { now: 142880, prev: 120400, change: 0.1867 }, orders: { now: 2210, prev: 1830, change: 0.2077 }, revenue: { now: 184300, prev: 151000, change: 0.2205 } },
	persona: { type: 'answer', traits: [ 'daytime', 'desktop', 'worldwide', 'business' ] }
};

/** A Pro site with sales. */
export const SAMPLE_PRO_STORY: YirStory = { year: 2026, site: 'Example Coffee Roasters', sections: PRO_SECTIONS, isPro: true };

/** The free plugin: traffic only, ending on the upgrade card. */
export const SAMPLE_FREE_STORY: YirStory = {
	year: 2026,
	site: 'Example Blog',
	sections: { traffic: PRO_SECTIONS.traffic, peak_day: PRO_SECTIONS.peak_day, pages: PRO_SECTIONS.pages },
	isPro: false
};

/** Names that hold markup, to check that the story shows them as text. */
export const SAMPLE_HOSTILE_STORY: YirStory = {
	...SAMPLE_PRO_STORY,
	site: '<img src=x onerror="window.__yirXss=1">',
	sections: {
		...PRO_SECTIONS,
		pages: {
			top: [ { title: '<script>window.__yirXss=1</script><strong>bold</strong>', url: '/x/', views: 900, avg_ms: 1000 } ],
			most_read: { title: '<a href="javascript:alert(1)">link</a>', url: '/y/', views: 500, avg_ms: 2000 }
		},
		goals: [ { title: '<img src=x onerror="window.__yirXss=1">', completions: 12 } ]
	}
};
