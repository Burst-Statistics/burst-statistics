import assert from 'node:assert/strict';
import test from 'node:test';
import { getSampleBuckets, getSampleChartData, SAMPLE_TOP_PAGES } from './aiCrawlerSampleData';

test( 'sample chart covers the two weeks before the reference date', () => {
	const chart = getSampleChartData( new Date( '2026-11-11T12:00:00Z' ) );

	assert.equal( chart.length, 14 );
	assert.equal( chart[ 0 ].date, '2026-10-28' );
	assert.equal( chart[ chart.length - 1 ].date, '2026-11-10' );
});

test( 'sample bucket totals match the charted days', () => {
	const chart = getSampleChartData( new Date( '2026-11-11T12:00:00Z' ) );
	const buckets = getSampleBuckets();

	for ( const key of [ 'training', 'indexing', 'live_fetch' ] as const ) {
		const charted = chart.reduce( ( sum, day ) => sum + day[ key ], 0 );
		assert.equal( buckets[ key ].hits, charted, `${ key } total matches the chart` );
		assert.equal( buckets[ key ].verified + buckets[ key ].claimed, buckets[ key ].hits, `${ key } splits into verified and claimed` );
		assert.ok( 0 < buckets[ key ].hits, `${ key } shows activity` );
	}
});

test( 'sample live pages only list live fetch bots', () => {
	assert.ok( 0 < SAMPLE_TOP_PAGES.length );
	for ( const page of SAMPLE_TOP_PAGES ) {
		assert.match( page.bot, /-User$/ );
		assert.ok( page.page_url.startsWith( '/' ) );
	}
});
