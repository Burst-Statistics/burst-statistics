import assert from 'node:assert/strict';
import test from 'node:test';
import { getUptimeStatusView } from './getUptimeStatusView';

test( 'uses the interval the plugin reports, whatever the tier', () => {
	assert.equal( getUptimeStatusView( 20, 'good', true ).intervalMinutes, 20 );
	assert.equal( getUptimeStatusView( 5, 'good', false ).intervalMinutes, 5 );
});

test( 'falls back to the tier of the site while the status is missing', () => {
	assert.equal( getUptimeStatusView( undefined, 'checking', true ).intervalMinutes, 5 );
	assert.equal( getUptimeStatusView( undefined, 'checking', false ).intervalMinutes, 20 );
});

test( 'an unknown status shows the waiting copy', () => {
	assert.equal( getUptimeStatusView( 20, 'checking', false ).copyKey, 'checking' );
	assert.equal( getUptimeStatusView( 20, 'something-new', false ).copyKey, 'checking' );
	assert.equal( getUptimeStatusView( 20, 'down', false ).copyKey, 'down' );
});

test( 'the upsell shows only to a site without Pro after failed checks', () => {
	assert.equal( getUptimeStatusView( 20, 'down', false ).showUpsell, true );
	assert.equal( getUptimeStatusView( 20, 'bad', false ).showUpsell, true );
	assert.equal( getUptimeStatusView( 20, 'good', false ).showUpsell, false );
	assert.equal( getUptimeStatusView( 5, 'down', true ).showUpsell, false );
});

test( 'the allow link shows only when the checks are blocked', () => {
	assert.equal( getUptimeStatusView( 20, 'blocked', false ).showAllowLink, true );
	assert.equal( getUptimeStatusView( 20, 'down', false ).showAllowLink, false );
});
