import assert from 'node:assert/strict';
import test from 'node:test';
import { formatRevisionDate, formatRevisionAuthors } from './PageRevisionsList';
import { mapRevision } from '@/api/mapRevision';
import { getComparisonTrend } from './RevisionComparisonLine';

test( 'formatRevisionDate formats 10-digit Unix timestamp (seconds) correctly', () => {
	const revision = { timestamp: 1775750030, date: '' };
	const formatted = formatRevisionDate( revision );
	assert.notStrictEqual( formatted, '' );
	assert.match( formatted, /2026/ );
	assert.match( formatted, /9|09/ );
});

test( 'formatRevisionDate formats MySQL datetime string correctly', () => {
	const revision = { timestamp: 0, date: '2026-04-09 15:53:50' };
	const formatted = formatRevisionDate( revision );
	assert.notStrictEqual( formatted, '' );
	assert.match( formatted, /2026/ );
});

test( 'formatRevisionDate gives timestamp precedence over date string', () => {
	const revision = { timestamp: 1775750030, date: '2020-01-01 00:00:00' };
	const formatted = formatRevisionDate( revision );
	assert.notStrictEqual( formatted, '' );
	assert.match( formatted, /2026/ );
	assert.ok( ! formatted.includes( '2020' ), 'Should format timestamp date (2026), not fallback date (2020)' );
});

test( 'formatRevisionDate falls back to date string when timestamp is 0 or undefined', () => {
	const revisionWithZero = { timestamp: 0, date: '2026-04-09 15:53:50' };
	assert.notStrictEqual( formatRevisionDate( revisionWithZero ), '' );
	assert.match( formatRevisionDate( revisionWithZero ), /2026/ );

	const revisionUndefined = { timestamp: undefined as unknown as number, date: '2026-04-09 15:53:50' };
	assert.notStrictEqual( formatRevisionDate( revisionUndefined ), '' );
	assert.match( formatRevisionDate( revisionUndefined ), /2026/ );
});

test( 'formatRevisionDate returns empty string when neither timestamp nor date is provided', () => {
	assert.strictEqual( formatRevisionDate({ timestamp: 0, date: '' }), '' );
	assert.strictEqual( formatRevisionDate({} as { timestamp: number; date: string }), '' );
});

test( 'formatRevisionAuthors gives the author for a single save', () => {
	assert.strictEqual( formatRevisionAuthors({ author: 'Ann', authors: [ 'Ann' ], revisionCount: 1 }), 'Ann' );
});

test( 'formatRevisionAuthors gives the number of saves and all authors for a round', () => {
	const text = formatRevisionAuthors({ author: 'Bob', authors: [ 'Ann', 'Bob' ], revisionCount: 4 });
	assert.match( text, /4/ );
	assert.match( text, /Ann, Bob/ );
});

test( 'mapRevision leaves sales undefined when the backend sent no sales fields', () => {
	const revision = mapRevision({ id: 1, timestamp: 100, author: 'Ann', conversions_before: 2, conversions_after: 3 });
	assert.strictEqual( revision.sales, undefined );
	assert.strictEqual( revision.conversionsBefore, 2 );
	assert.strictEqual( revision.conversionRateBefore, null );
	assert.strictEqual( revision.hasEnoughConversions, false );
});

test( 'mapRevision falls back to a single save by the author', () => {
	const revision = mapRevision({ id: 1, timestamp: 100, author: 'Ann' });
	assert.strictEqual( revision.revisionCount, 1 );
	assert.deepStrictEqual( revision.authors, [ 'Ann' ]);
	assert.strictEqual( revision.firstTimestamp, 100 );
});

test( 'mapRevision maps the sales fields when the backend sent them', () => {
	const revision = mapRevision({
		id: 1,
		currency: 'EUR',
		orders_before: 6,
		orders_after: 9,
		revenue_before: 100,
		revenue_after: 180,
		has_enough_orders: true,
		orders_per_100_sessions_before: 3,
		orders_per_100_sessions_after: 9,
		revenue_per_session_before: 0.5,
		revenue_per_session_after: 1.8
	});
	assert.strictEqual( revision.sales?.currency, 'EUR' );
	assert.strictEqual( revision.sales?.ordersAfter, 9 );
	assert.strictEqual( revision.sales?.hasEnoughOrders, true );
	assert.strictEqual( revision.sales?.revenuePerSessionAfter, 1.8 );
	assert.strictEqual( revision.sales?.ordersPer100SessionsAfter, 9 );
});

test( 'mapRevision keeps a null rate as null instead of 0', () => {
	const revision = mapRevision({ id: 1, conversion_rate_before: null, conversion_rate_after: 12.5, has_enough_conversions: true });
	assert.strictEqual( revision.conversionRateBefore, null );
	assert.strictEqual( revision.conversionRateAfter, 12.5 );
});

test( 'getComparisonTrend only colours a change', () => {
	assert.strictEqual( getComparisonTrend( 5, 6 ), 'up' );
	assert.strictEqual( getComparisonTrend( 6, 5 ), 'down' );
	assert.strictEqual( getComparisonTrend( 5, 5 ), 'none' );
});

test( 'mapRevision tells an overlapping edit apart from a round without overlap', () => {
	assert.strictEqual( mapRevision({ id: 1, overlaps_other_edit: true }).overlapsOtherEdit, true );
	assert.strictEqual( mapRevision({ id: 1 }).overlapsOtherEdit, false );
	assert.strictEqual( mapRevision({ id: 1, window_days: 7 }).windowDays, 7 );
	assert.strictEqual( mapRevision({ id: 1 }).windowDays, 14 );
});
