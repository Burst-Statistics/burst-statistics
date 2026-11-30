import assert from 'node:assert/strict';
import test from 'node:test';
import { toGoalsOverview } from './toGoalsOverview';

test( 'goals turned off, endpoint answers []: empty overview', () => {
	const overview = toGoalsOverview([]);
	assert.deepEqual( overview.goals, []);
	assert.equal( overview.totals.conversions, 0 );
});

test( 'missing data: empty overview', () => {
	assert.deepEqual( toGoalsOverview( undefined ).goals, []);
});

test( 'valid overview: returned unchanged', () => {
	const data = {
		totals: { conversions: 3, conversions_previous: 1, converting_visitors: 2, converting_visitors_previous: 1, conversion_rate: 1.5, conversion_rate_previous: 0.5 },
		goals: [ { id: 1, conversions: 3 } ]
	};
	assert.equal( toGoalsOverview( data ), data );
});
