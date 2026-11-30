import assert from 'node:assert/strict';
import test from 'node:test';
import { shouldShowRecoveryTick } from './shouldShowRecoveryTick';

test( 'a site that is up again after downtime today gets the green tick', () => {
	assert.equal( shouldShowRecoveryTick( 'good', true ), true );
	assert.equal( shouldShowRecoveryTick( 'warn', true ), true );
	assert.equal( shouldShowRecoveryTick( 'bad', true ), true );
});

test( 'a site that is still down gets no green tick', () => {
	assert.equal( shouldShowRecoveryTick( 'down', true ), false );
});

test( 'a day without downtime needs no green tick, whatever colour the status gives it', () => {
	assert.equal( shouldShowRecoveryTick( 'good', false ), false );
	assert.equal( shouldShowRecoveryTick( 'warn', false ), false );
	assert.equal( shouldShowRecoveryTick( 'bad', false ), false );
});

test( 'a bar without check results gets no green tick', () => {
	assert.equal( shouldShowRecoveryTick( 'checking', true ), false );
	assert.equal( shouldShowRecoveryTick( 'blocked', true ), false );
});
