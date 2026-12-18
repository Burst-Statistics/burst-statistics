import { test } from 'node:test';
import assert from 'node:assert/strict';
import { shareTiles } from './shareTiles';
import type { YirSections } from './types';

const traffic = { visitors: 12400, sessions: 15000, pageviews: 40000, bounce_rate: 40, time_ms: 1, median_daily: 4, first_day: '2026-01-01', daily: [] };

test( 'the share image never shows sales', () => {
	const sections = {
		traffic,
		sales: { currency: 'EUR', revenue: 99999, orders: 10, aov: 1, rate: 0.1, monthly: [], best_day: null, products: { top_revenue: null, top_units: null }, best_source: null, store: null }
	} as YirSections;
	const tiles = shareTiles( sections );
	assert.ok( tiles.every( ( tile ) => ! tile.value.includes( '99' ) ) );
});

test( 'the tiles fill an even grid of at most six', () => {
	const sections: YirSections = {
		traffic,
		world: { countries: 40, cities: 100, top_countries: [], top_city: null },
		rhythm: { grid: [], peak: { weekday: 2, hour: 20, sessions: 9 }, devices: [] },
		peak_day: { date: '2026-03-04', index: 62, visitors: 900, multiple: 4, source: null, source_share: 0, page: null, page_share: 0 },
		pages: { top: [ { title: '<b>Hi</b>', url: '/hi/', views: 3, avg_ms: 1 } ], most_read: null },
		persona: { type: 'answer', traits: [] }
	};
	const tiles = shareTiles( sections );
	assert.equal( tiles.length, 6 );
	assert.equal( tiles.filter( ( tile ) => tile.isText ).length, 2 );
	assert.equal( shareTiles({ traffic, pages: sections.pages }).length, 2 );
});
