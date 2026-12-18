import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildCards, readingTime, stepCard } from './buildCards';
import type { YirSections } from './types';

const traffic = {
	visitors: 1200,
	sessions: 1500,
	pageviews: 4000,
	bounce_rate: 40,
	time_ms: 3600000,
	median_daily: 4,
	first_day: '2026-01-01',
	daily: [ 1, 2, 3 ]
};

const ids = ( sections: YirSections, isPro = true ): string[] =>
	buildCards( sections, isPro ).map( ( card ) => card.id );

test( 'a free story with only traffic ends on the upgrade card', () => {
	assert.deepEqual( ids({ traffic }, false ), [ 'intro', 'visitors', 'attention', 'upgrade', 'outro' ]);
});

test( 'Pro without the Pro sections gets no upgrade card', () => {
	assert.ok( ! ids({ traffic }, true ).includes( 'upgrade' ) );
});

test( 'a peak day below the threshold is left out', () => {
	const peak = { date: '2026-03-04', index: 62, visitors: 10, multiple: 1.4, source: null, source_share: 0, page: null, page_share: 0 };
	assert.ok( ! ids({ traffic, peak_day: peak }).includes( 'peak' ) );
	assert.ok( ids({ traffic, peak_day: { ...peak, multiple: 1.5 } }).includes( 'peak' ) );
});

test( 'a year-on-year card needs a previous value', () => {
	const yoy = { year: 2025, visitors: { now: 10, prev: 0, change: null }, pageviews: { now: 10, prev: 0, change: null } };
	assert.ok( ! ids({ traffic, yoy }).includes( 'yoy' ) );
	assert.ok( ids({ traffic, yoy: { ...yoy, visitors: { now: 10, prev: 5, change: 1 } } }).includes( 'yoy' ) );
});

test( 'sales cards appear only with orders, and each needs its own data', () => {
	const sales = {
		currency: 'EUR',
		revenue: 1000,
		orders: 10,
		aov: 100,
		rate: 0.01,
		monthly: Array( 12 ).fill( 0 ),
		best_day: null,
		products: { top_revenue: null, top_units: null },
		best_source: { name: 'google.com', category: 'search', rate: 0.02, multiple: 1.1 },
		store: null
	};
	const cards = ids({ traffic, sales });
	assert.ok( cards.includes( 'revenue' ) );
	assert.ok( ! cards.includes( 'sales_day' ) );
	assert.ok( ! cards.includes( 'products' ) );
	assert.ok( ! cards.includes( 'converts' ) );
	assert.ok( ! ids({ traffic, sales: null }).includes( 'revenue' ) );
});

test( 'only the first and last card hold autoplay', () => {
	const cards = buildCards({ traffic }, true );
	assert.deepEqual( cards.filter( ( card ) => card.hold ).map( ( card ) => card.id ), [ 'intro', 'outro' ]);
});

test( 'reading time stays between 8 and 15 seconds', () => {
	assert.equal( readingTime( 0 ), 8000 );
	assert.equal( readingTime( 20 ), 9500 );
	assert.equal( readingTime( 500 ), 15000 );
});

test( 'stepping stays inside the story', () => {
	assert.equal( stepCard( 0, -1, 5 ), 0 );
	assert.equal( stepCard( 4, 1, 5 ), 4 );
	assert.equal( stepCard( 2, 1, 5 ), 3 );
});
