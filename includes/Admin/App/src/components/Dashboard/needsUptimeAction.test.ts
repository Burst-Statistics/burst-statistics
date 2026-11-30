import assert from 'node:assert/strict';
import test from 'node:test';
import { needsUptimeAction } from './needsUptimeAction';

const CONFIRMED = { emails: [ { state: 'confirmed' } ] };
const PENDING = { emails: [ { state: 'pending' } ] };
const NONE = { emails: [] };

test( 'blocked checks always need the settings', () => {
	assert.equal( needsUptimeAction( 'blocked', CONFIRMED ), true );
	assert.equal( needsUptimeAction( 'blocked', NONE ), true );
});

test( 'a failed registration needs the Retry button in the settings', () => {
	assert.equal( needsUptimeAction( 'checking', { ...NONE, registerError: 'Your site could not be reached.' }), true );
	assert.equal( needsUptimeAction( 'good', { ...CONFIRMED, registerError: 'Service error.' }), true );
});

test( 'the first check needs the settings only while an address waits for confirmation', () => {
	assert.equal( needsUptimeAction( 'checking', PENDING ), true );
	assert.equal( needsUptimeAction( 'checking', CONFIRMED ), false );
	assert.equal( needsUptimeAction( 'checking', NONE ), false );
});

test( 'a monitor with results needs the settings only when no address can receive an alert', () => {
	for ( const status of [ 'good', 'warn', 'bad', 'down' ]) {
		assert.equal( needsUptimeAction( status, CONFIRMED ), false, status );
		assert.equal( needsUptimeAction( status, { emails: [ { state: 'confirmed' }, { state: 'pending' } ] }), false, status );
		assert.equal( needsUptimeAction( status, PENDING ), true, status );
		assert.equal( needsUptimeAction( status, NONE ), true, status );
	}
});
