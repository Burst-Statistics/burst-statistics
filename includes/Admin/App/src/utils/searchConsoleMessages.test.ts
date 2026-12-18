import assert from 'node:assert/strict';
import test from 'node:test';
import {
	getNoPropertyMessage,
	getSearchConsolePropertyMessage,
	getSearchConsoleReconnectMessage,
	readServiceAccountJsonFile,
	SEARCH_CONSOLE_GUIDE_URL,
	SEARCH_CONSOLE_SERVICE_ACCOUNT_GUIDE_URL,
	validateServiceAccountJson
} from './searchConsoleMessages';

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

test( 'validateServiceAccountJson validates required fields and rejects bad keys', () => {
	assert.match( validateServiceAccountJson( '   ' ) ?? '', /Paste or upload/ );
	assert.match( validateServiceAccountJson( '{bad json' ) ?? '', /valid JSON/ );
	assert.match( validateServiceAccountJson( '[]' ) ?? '', /JSON object/ );
	assert.match( validateServiceAccountJson( JSON.stringify({ type: 'oauth', client_email: 'a@b.com', private_key: 'k' }) ) ?? '', /service_account/ );
	assert.match( validateServiceAccountJson( JSON.stringify({ type: 'service_account', client_email: '', private_key: 'k' }) ) ?? '', /client_email/ );
	assert.match( validateServiceAccountJson( JSON.stringify({ type: 'service_account', client_email: 'sa@p.iam.gserviceaccount.com', private_key: '' }) ) ?? '', /private_key/ );
	assert.strictEqual(
		validateServiceAccountJson(
			JSON.stringify({
				type: 'service_account',
				client_email: 'sa@p.iam.gserviceaccount.com',
				private_key: '-----BEGIN PRIVATE KEY-----\n...\n-----END PRIVATE KEY-----\n'
			})
		),
		null
	);
	assert.match(
		SEARCH_CONSOLE_SERVICE_ACCOUNT_GUIDE_URL,
		/how-to-connect-google-search-console-with-a-service-account\/$/
	);
});

test( 'readServiceAccountJsonFile checks file type, size cap, and reads valid .json files', async() => {
	const wrongExt = { name: 'key.txt', type: 'text/plain', size: 10, text: async() => '{}' } as unknown as File;
	assert.match( ( await readServiceAccountJsonFile( wrongExt ) ).error ?? '', /\.json/ );

	const tooBig = { name: 'big.json', type: 'application/json', size: 70000, text: async() => '{}' } as unknown as File;
	assert.match( ( await readServiceAccountJsonFile( tooBig ) ).error ?? '', /too large/ );

	const valid = { name: 'sa.json', type: 'application/json', size: 12, text: async() => '{"ok":true}' } as unknown as File;
	assert.deepStrictEqual( await readServiceAccountJsonFile( valid ), { contents: '{"ok":true}' });
});

test( 'invalid_grant reconnect reason explains cause and guide URL points to troubleshooting', () => {
	assert.strictEqual(
		getSearchConsoleReconnectMessage( 'invalid_grant' ),
		'Google no longer accepts this connection. Reconnect to resume syncing.'
	);
	assert.strictEqual( getSearchConsoleReconnectMessage( '' ), null );
	assert.strictEqual( getSearchConsoleReconnectMessage( 'other' ), null );
	assert.match( SEARCH_CONSOLE_GUIDE_URL, /#troubleshooting$/ );
});
