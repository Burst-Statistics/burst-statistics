import assert from 'node:assert/strict';
import test from 'node:test';
import { statusOf, signalOf, reasonOf, nextStepOf } from './status';
import type { SiteRow } from './api';

const site = ( overrides: Partial<SiteRow> = {}): SiteRow => ({
	blog_id: 2,
	name: 'Shop',
	domain: 'shop.test',
	path: '/',
	is_active: true,
	is_stale: false,
	is_dropping: false,
	severity: 5,
	health: { tracking: 'ok', endpoint: 'beacon', cron: 'ok', setup: 'ok', goals: 'ok' },
	series: [],
	visitors: 100,
	pageviews: 200,
	sessions: 120,
	revenue: null,
	change: 0.05,
	pageviews_change: null,
	sessions_change: null,
	url: 'https://shop.test/',
	dashboard_url: 'https://shop.test/wp-admin/',
	updated_at: 1,
	...overrides
});

test( 'severity maps to the status labels', () => {
	assert.strictEqual( statusOf( site({ severity: 0 }) ).key, 'broken' );
	assert.strictEqual( statusOf( site({ severity: 1 }) ).key, 'warning' );
	assert.strictEqual( statusOf( site({ severity: 3 }) ).key, 'gray' );
	assert.strictEqual( statusOf( site({ severity: 5 }) ).key, 'healthy' );
});

test( 'a stale snapshot is never shown as healthy', () => {
	assert.strictEqual( statusOf( site({ is_stale: true }) ).key, 'failed' );
});

test( 'an inactive site is not marked as failed when stale', () => {
	assert.strictEqual( statusOf( site({ is_active: false, severity: 4, is_stale: true }) ).key, 'gray' );
});

test( 'tracking down outranks every other signal', () => {
	const row = site({ health: { tracking: 'down', endpoint: 'error', cron: 'down', setup: 'action', goals: 'warning' } });

	assert.strictEqual( signalOf( row ), 'tracking' );
});

test( 'signals are picked in order: endpoint, setup, cron, goals, then a real drop', () => {
	assert.strictEqual( signalOf( site({ health: { endpoint: 'rest' } }) ), 'endpoint' );
	assert.strictEqual( signalOf( site({ health: { setup: 'action', cron: 'down' } }) ), 'setup' );
	assert.strictEqual( signalOf( site({ health: { cron: 'down', goals: 'warning' } }) ), 'cron' );
	assert.strictEqual( signalOf( site({ health: { goals: 'warning' } }) ), 'goals' );
	assert.strictEqual( signalOf( site({ change: -0.3, is_dropping: true }) ), 'trend' );
});

test( 'a healthy site has no signal, reason or next step', () => {
	const row = site();

	assert.strictEqual( signalOf( row ), '' );
	assert.strictEqual( reasonOf( row ), '' );
	assert.strictEqual( nextStepOf( row ), '' );
});

test( 'the reason states the health fact and nothing else', () => {
	assert.strictEqual( reasonOf( site({ health: { tracking: 'down' } }) ), 'Tracking stopped yesterday' );
	assert.strictEqual( reasonOf( site({ health: { endpoint: 'rest' } }) ), 'Hits fall back to the REST API' );
	assert.strictEqual( reasonOf( site({ health: { endpoint: 'error' } }) ), 'The tracking endpoint does not respond' );
	assert.strictEqual( reasonOf( site({ change: -0.42, is_dropping: true }) ), 'Visitors down 42%, tracking works' );
});

test( 'a site without Burst or without a fresh snapshot says so', () => {
	assert.strictEqual( reasonOf( site({ is_active: false }) ), 'Burst is not active on this site' );
	assert.strictEqual( reasonOf( site({ is_stale: true }) ), 'This site stopped reporting' );
});

test( 'a site still building history says what it waits for', () => {
	assert.strictEqual( reasonOf( site({ health: { tracking: 'nohistory' } }) ), 'Needs four weeks of history to compare' );
});

test( 'every signal has a next step', () => {
	const healths: Array<Record<string, string>> = [ { tracking: 'down' }, { endpoint: 'error' }, { setup: 'action' }, { cron: 'down' }, { goals: 'warning' } ];

	for ( const health of healths ) {
		assert.notStrictEqual( nextStepOf( site({ health }) ), '' );
	}
	assert.notStrictEqual( nextStepOf( site({ change: -0.5, is_dropping: true }) ), '' );
});

test( 'a drop the server does not count is not named as the reason', () => {
	const row = site({ severity: 3, change: -0.6, is_dropping: false, health: { tracking: 'nohistory' } });
	assert.strictEqual( signalOf( row ), '' );
	assert.strictEqual( reasonOf( row ), 'Needs four weeks of history to compare' );
});
