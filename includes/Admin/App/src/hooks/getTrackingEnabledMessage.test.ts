import test from 'node:test';
import assert from 'node:assert';
import { getTrackingEnabledMessage } from './getTrackingEnabledMessage';

const fields = ( events: unknown, downloads: unknown ) => [
	{ id: 'enable_custom_events', value: events },
	{ id: 'track_downloads', value: downloads }
];

test( 'getTrackingEnabledMessage names the tracking that was switched on', () => {
	assert.match( getTrackingEnabledMessage( fields( 0, 0 ), fields( 1, 1 ) ), /^Download tracking is now on\. You can turn it off in the settings after pausing or deleting this goal\./ );
	assert.match( getTrackingEnabledMessage( fields( 1, '0' ), fields( 1, '1' ) ), /^Download tracking/ );
	assert.match( getTrackingEnabledMessage( fields( false, false ), fields( true, false ) ), /^Custom event tracking/ );
});

test( 'getTrackingEnabledMessage is empty when nothing was switched on', () => {
	assert.strictEqual( getTrackingEnabledMessage( fields( 1, 1 ), fields( 1, 1 ) ), '' );
	assert.strictEqual( getTrackingEnabledMessage( fields( 1, 1 ), fields( 0, 0 ) ), '' );
	assert.strictEqual( getTrackingEnabledMessage( fields( 0, 0 ), fields( 0, 0 ) ), '' );
});
