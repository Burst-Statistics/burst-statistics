import assert from 'node:assert/strict';
import test from 'node:test';
import { getBarEnd, getDowntimeMinutesForTick, getDowntimeTick } from './getDowntimeTick';

test( 'a day without downtime has no tick', () => {
	assert.equal( getDowntimeTick( 0 ), null );
	assert.equal( getDowntimeTick( undefined ), null );
	assert.equal( getDowntimeTick( 'x' ), null );
});

test( 'a short outage is orange', () => {
	assert.deepEqual( getDowntimeTick( 25 ), { bgClass: 'bg-orange', minutes: 25 });
});

test( 'an hour or more is red', () => {
	assert.deepEqual( getDowntimeTick( 60 ), { bgClass: 'bg-red', minutes: 60 });
	assert.deepEqual( getDowntimeTick( 240 ), { bgClass: 'bg-red', minutes: 240 });
});

const now = Date.UTC( 2026, 10, 24, 12 );
const days = Array.from({ length: 30 }, ( _, i ) => ( 29 === i ? 25 : 0 ) );

test( 'a fresh summary maps day for day', () => {
	assert.equal( getDowntimeMinutesForTick( days, new Date( now - 4 * 60000 ).toISOString(), 29, now ), 25 );
	assert.equal( getDowntimeMinutesForTick( days, new Date( now - 4 * 60000 ).toISOString(), 28, now ), 0 );
});

test( 'a summary from three days ago puts its last day three ticks back', () => {
	const anchor = new Date( now - 3 * 86400000 ).toISOString();
	assert.equal( getDowntimeMinutesForTick( days, anchor, 26, now ), 25 );
	assert.equal( getDowntimeMinutesForTick( days, anchor, 29, now ), 0 );
});

test( 'without an anchor the days end now, and without a summary nothing is down', () => {
	assert.equal( getDowntimeMinutesForTick( days, '', 29, now ), 25 );
	assert.equal( getDowntimeMinutesForTick( undefined, '', 29, now ), 0 );
});

test( 'the bar ends at the summary moved forward by whole days, or now without one', () => {
	const anchor = now - ( 3 * 86400000 + 10 * 3600000 );
	assert.equal( getBarEnd( new Date( anchor ).toISOString(), now ), anchor + 3 * 86400000 );
	assert.equal( getBarEnd( new Date( now - 4 * 60000 ).toISOString(), now ), now - 4 * 60000 );
	assert.equal( getBarEnd( '', now ), now );
});

