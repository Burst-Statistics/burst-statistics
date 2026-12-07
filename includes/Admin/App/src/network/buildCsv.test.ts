import assert from 'node:assert/strict';
import test from 'node:test';
import { buildCsv } from './buildCsv';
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
	health: {},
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

test( 'a drop is exported as a negative number, not as text', () => {
	const [ , line ] = buildCsv([ site({ change: -0.12 }) ]).split( '\n' );
	assert.strictEqual( line.split( ',' )[4], '-12' );
});

test( 'a site name that starts a formula is exported as text', () => {
	const [ , line ] = buildCsv([ site({ name: '=HYPERLINK("https://x.test","y")' }) ]).split( '\n' );
	assert.ok( line.startsWith( '"\'=HYPERLINK(' ), line );
});

test( 'a site without a previous period has an empty change', () => {
	const [ , line ] = buildCsv([ site({ change: null }) ]).split( '\n' );
	assert.strictEqual( line.split( ',' )[4], '' );
});
