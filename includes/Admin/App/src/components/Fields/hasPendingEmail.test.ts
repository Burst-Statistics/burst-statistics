import assert from 'node:assert/strict';
import test from 'node:test';
import { hasPendingEmail } from './hasPendingEmail';

test( 'an address that waits for its link counts as pending', () => {
	assert.equal( hasPendingEmail({ emails: [ { state: 'confirmed' }, { state: 'pending' } ] }), true );
});

test( 'confirmed and paused addresses do not ask for a confirmation', () => {
	assert.equal( hasPendingEmail({ emails: [ { state: 'confirmed' }, { state: 'paused' } ] }), false );
});

test( 'a missing or malformed list has nothing pending', () => {
	assert.equal( hasPendingEmail( undefined ), false );
	assert.equal( hasPendingEmail({}), false );
	assert.equal( hasPendingEmail({ emails: 'pending' }), false );
	assert.equal( hasPendingEmail({ emails: [ null ] }), false );
});
