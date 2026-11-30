import assert from 'node:assert/strict';
import test from 'node:test';
import { getNoPropertyMessage, getSearchConsolePropertyMessage } from './searchConsoleMessages';

test( 'a matched connection names the property it uses', () => {
	const message = getSearchConsolePropertyMessage( 'matched', 'sc-domain:example.com', 'https://example.com/', '' );
	assert.deepStrictEqual( message, {
		text: 'Showing search data from the Search Console property sc-domain:example.com.',
		isError: false
	});
});

test( 'a matched status without a property shows nothing', () => {
	assert.strictEqual( getSearchConsolePropertyMessage( 'matched', '', 'https://example.com/', '' ), null );
});

test( 'no matching property blames the connected account and names the site', () => {
	const message = getSearchConsolePropertyMessage( 'none', '', 'https://example.com/', '' );
	assert.ok( message?.isError );
	assert.strictEqual( message?.text, getNoPropertyMessage( 'https://example.com/' ) );
	assert.match( message?.text ?? '', /connected Google account has no access to a Search Console property for https:\/\/example\.com\// );
	assert.doesNotMatch( message?.text ?? '', /URL-prefix/ );
});

test( 'paused access shows when Burst retries', () => {
	const message = getSearchConsolePropertyMessage( 'paused', 'https://example.com/', 'https://example.com/', 'November 13, 2026 at 10:00' );
	assert.strictEqual( message?.isError, false );
	assert.match( message?.text ?? '', /retry after November 13, 2026 at 10:00\.$/ );
});

test( 'a pending check says Burst is still checking', () => {
	assert.strictEqual( getSearchConsolePropertyMessage( 'pending', '', 'https://example.com/', '' )?.text, 'Checking your Google Search Console properties…' );
});

test( 'an unknown status shows nothing', () => {
	assert.strictEqual( getSearchConsolePropertyMessage( null, '', 'https://example.com/', '' ), null );
});
