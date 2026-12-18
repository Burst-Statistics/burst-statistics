import assert from 'node:assert/strict';
import test from 'node:test';
import { migrateDataTableStorage } from './migrateDataTableStorage';

test( 'an auto-saved Referrers default selection is removed', () => {
	const migrated = migrateDataTableStorage({
		columns: {
			referrers: [ 'referrer', 'visitors', 'bounce_rate', 'conversions' ],
			goal_referrers: [ 'referrer', 'conversions', 'conversion_rate' ],
			pages: [ 'page_url', 'pageviews' ]
		},
		knownColumns: { referrers: [ 'referrer', 'source' ] }
	}, 0 );

	assert.deepStrictEqual( migrated.columns, { pages: [ 'page_url', 'pageviews' ] });
	assert.deepStrictEqual( migrated.knownColumns, {});
});

test( 'the ecommerce variant of the old default is removed too', () => {
	const migrated = migrateDataTableStorage({
		columns: { referrers: [ 'referrer', 'visitors', 'bounce_rate', 'sales', 'revenue' ] }
	}, 0 );

	assert.deepStrictEqual( migrated.columns, {});
});

test( 'a Referrers selection the user changed is kept', () => {
	const columns = {
		referrers: [ 'referrer', 'visitors', 'sessions' ],
		goal_referrers: [ 'referrer', 'conversions' ]
	};

	assert.deepStrictEqual( migrateDataTableStorage({ columns }, 0 ).columns, columns );
});

test( 'a state already on the current version is left alone', () => {
	const state = { columns: { referrers: [ 'referrer', 'visitors', 'bounce_rate', 'conversions' ] } };

	assert.deepStrictEqual( migrateDataTableStorage( state, 1 ), state );
});

test( 'an empty or invalid persisted state does not throw', () => {
	assert.deepStrictEqual( migrateDataTableStorage( null, 0 ), { columns: {}, knownColumns: {} });
});
