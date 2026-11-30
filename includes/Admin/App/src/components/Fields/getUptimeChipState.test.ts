import assert from 'node:assert/strict';
import test from 'node:test';
import { getChipState } from './getUptimeChipState';

const base = {
	serverMap: new Map<string, string>(),
	savedRecipients: [] as string[],
	isSavedEnabled: true,
	isExpired: false
};

test( 'uses the state the service reports, case-insensitively', () => {
	const serverMap = new Map([ [ 'owner@example.org', 'confirmed' ] ]);
	assert.equal( getChipState( ' Owner@Example.org ', 0, { ...base, serverMap }), 'confirmed' );
});

test( 'a saved address the service no longer knows is unregistered', () => {
	assert.equal( getChipState( 'owner@example.org', 0, { ...base, savedRecipients: [ 'owner@example.org' ] }), 'unregistered' );
});

test( 'an address while monitoring is not saved as on is unsaved, even when it is the default', () => {
	assert.equal( getChipState( 'owner@example.org', 0, { ...base, isSavedEnabled: false, savedRecipients: [ 'owner@example.org' ] }), 'unsaved' );
});

test( 'a newly typed address is unsaved', () => {
	assert.equal( getChipState( 'new@example.org', 1, { ...base, savedRecipients: [ 'owner@example.org' ] }), 'unsaved' );
});

test( 'an expired licence pauses every address but the first', () => {
	const serverMap = new Map([ [ 'a@example.org', 'confirmed' ], [ 'b@example.org', 'confirmed' ] ]);
	const context = { ...base, serverMap, isExpired: true };
	assert.equal( getChipState( 'a@example.org', 0, context ), 'confirmed' );
	assert.equal( getChipState( 'b@example.org', 1, context ), 'paused' );
});
