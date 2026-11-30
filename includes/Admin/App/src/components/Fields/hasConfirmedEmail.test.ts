import assert from 'node:assert/strict';
import test from 'node:test';
import { hasConfirmedEmail } from './hasConfirmedEmail';

test( 'a confirmed address can receive an alert', () => {
	assert.equal( hasConfirmedEmail({ emails: [ { state: 'pending' }, { state: 'confirmed' } ] }), true );
});

test( 'pending and paused addresses receive no alert', () => {
	assert.equal( hasConfirmedEmail({ emails: [ { state: 'pending' }, { state: 'paused' } ] }), false );
});

test( 'a missing or malformed list has no confirmed address', () => {
	assert.equal( hasConfirmedEmail( undefined ), false );
	assert.equal( hasConfirmedEmail({}), false );
	assert.equal( hasConfirmedEmail({ emails: 'confirmed' }), false );
	assert.equal( hasConfirmedEmail({ emails: [ null ] }), false );
});
