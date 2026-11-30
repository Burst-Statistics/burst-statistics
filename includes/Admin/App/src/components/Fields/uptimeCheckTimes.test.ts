import assert from 'node:assert/strict';
import test from 'node:test';
import { getMinutesAgo, getNextCheckAt, parseCheckTime } from './uptimeCheckTimes';

const minute = 60000;
const checkedAt = Date.UTC( 2026, 10, 24, 11, 52 );

test( 'parses ISO dates and Unix timestamps in seconds or milliseconds', () => {
	assert.equal( parseCheckTime( '2026-11-24T11:52:00.000Z' ), checkedAt );
	assert.equal( parseCheckTime( checkedAt / 1000 ), checkedAt );
	assert.equal( parseCheckTime( checkedAt ), checkedAt );
});

test( 'a missing or invalid check time is unknown', () => {
	assert.equal( parseCheckTime( '' ), null );
	assert.equal( parseCheckTime( null ), null );
	assert.equal( parseCheckTime( 'not a date' ), null );
});

test( 'minutes ago are whole minutes and never negative', () => {
	assert.equal( getMinutesAgo( checkedAt, checkedAt + 4.5 * minute ), 4 );
	assert.equal( getMinutesAgo( checkedAt, checkedAt - minute ), 0 );
	assert.equal( getMinutesAgo( null, checkedAt ), null );
});

test( 'the next check is one interval after the last one', () => {
	assert.equal( getNextCheckAt( checkedAt, 20, checkedAt + 3 * minute ), checkedAt + 20 * minute );
});

test( 'a stale last check moves the next check forward by whole cycles', () => {
	assert.equal( getNextCheckAt( checkedAt, 20, checkedAt + 45 * minute ), checkedAt + 60 * minute );
});

test( 'without a check time or interval the next check is unknown', () => {
	assert.equal( getNextCheckAt( null, 20, checkedAt ), null );
	assert.equal( getNextCheckAt( checkedAt, 0, checkedAt ), null );
});
