import assert from 'node:assert/strict';
import test from 'node:test';
import {
	buildCampaignQueryParts,
	buildCampaignRowKey,
	buildCampaignUrl,
	cleanUtmValue,
	getCampaignDashboardUrl,
	getCampaignPresets,
	getShareIntentUrl,
	resolvePresetId
} from './campaignUrl';

test( 'cleanUtmValue trims, lowercases, collapses spaces to dashes, and truncates to 191 chars', () => {
	assert.strictEqual( cleanUtmValue( '  Autumn   Collection 2026 ' ), 'autumn-collection-2026' );
	assert.strictEqual( cleanUtmValue( '' ), '' );
	assert.strictEqual( cleanUtmValue( '   ' ), '' );
	assert.strictEqual( cleanUtmValue( null ), '' );

	const longString = 'a'.repeat( 300 );
	const cleaned = cleanUtmValue( longString );
	assert.strictEqual( cleaned.length, 191 );
	assert.strictEqual( cleaned, 'a'.repeat( 191 ) );
});

test( 'cleanUtmValue strips angle brackets and percent octets like the PHP clean_utm_value', () => {
	assert.strictEqual( cleanUtmValue( '50%25off' ), '50off' );
	assert.strictEqual( cleanUtmValue( 'a%20b' ), 'ab' );
	assert.strictEqual( cleanUtmValue( '%2%255' ), '' );
	assert.strictEqual( cleanUtmValue( 'Q1<2025' ), 'q12025' );
	assert.strictEqual( cleanUtmValue( '<b>X</b>' ), 'bx/b' );
	assert.strictEqual( buildCampaignUrl( 'https://example.com/', { campaign: '50%25off' }), 'https://example.com/?utm_campaign=50off' );
});

test( 'cleanUtmValue safely truncates multi-byte Unicode characters by code point and avoids URIError', () => {
	const emojiString = '😀'.repeat( 100 );
	const cleaned = cleanUtmValue( emojiString );
	assert.strictEqual( Array.from( cleaned ).length, 100 );
	assert.doesNotThrow( () => {
		buildCampaignUrl( 'https://example.com/', { campaign: emojiString });
	});

	const longEmoji = '😀'.repeat( 200 );
	const truncated = cleanUtmValue( longEmoji );
	assert.strictEqual( Array.from( truncated ).length, 191 );
	assert.doesNotThrow( () => {
		buildCampaignUrl( 'https://example.com/', { campaign: longEmoji });
	});
});

test( 'buildCampaignUrl handles pretty permalinks, plain ?p= permalinks, and omits empty fields', () => {
	assert.strictEqual(
		buildCampaignUrl( 'https://example.com/autumn-collection/', {
			source: 'Newsletter',
			medium: 'email',
			campaign: 'Autumn Collection',
			term: '',
			content: '  '
		}),
		'https://example.com/autumn-collection/?utm_source=newsletter&utm_medium=email&utm_campaign=autumn-collection'
	);

	assert.strictEqual(
		buildCampaignUrl( 'https://example.com/?p=123', {
			source: 'linkedin',
			medium: 'social',
			campaign: 'launch',
			term: 'linen throw',
			content: 'hero cta'
		}),
		'https://example.com/?p=123&utm_source=linkedin&utm_medium=social&utm_campaign=launch&utm_term=linen-throw&utm_content=hero-cta'
	);
});

test( 'buildCampaignQueryParts preserves ? and & separators accurately', () => {
	const parts = buildCampaignQueryParts( 'https://example.com/post/', {
		source: 'x',
		medium: 'social',
		campaign: 'spring'
	});

	assert.strictEqual( parts.length, 3 );
	assert.strictEqual( parts[0].sep, '?' );
	assert.strictEqual( parts[1].sep, '&' );
	assert.strictEqual( parts[2].sep, '&' );
});

test( 'only LinkedIn, Facebook, and X expose share intent URLs', () => {
	const url = 'https://example.com/post/?utm_source=linkedin';
	assert.ok( getShareIntentUrl( 'linkedin', url )?.startsWith( 'https://www.linkedin.com/sharing/share-offsite/?url=' ) );
	assert.ok( getShareIntentUrl( 'facebook', url )?.startsWith( 'https://www.facebook.com/sharer/sharer.php?u=' ) );
	assert.ok( getShareIntentUrl( 'x', url )?.startsWith( 'https://x.com/intent/post?url=' ) );
	assert.strictEqual( getShareIntentUrl( 'newsletter', url ), null );
	assert.strictEqual( getShareIntentUrl( 'instagram', url ), null );
	assert.strictEqual( getShareIntentUrl( 'other', url ), null );
});

test( 'resolvePresetId falls back to newsletter for invalid values and presets include all 6 channels', () => {
	assert.strictEqual( getCampaignPresets().length, 6 );
	assert.strictEqual( resolvePresetId( 'facebook' ), 'facebook' );
	assert.strictEqual( resolvePresetId( 'unknown-channel' ), 'newsletter' );
});

test( 'buildCampaignRowKey normalizes matching composite keys identically across UI and PHP', () => {
	assert.strictEqual(
		buildCampaignRowKey({ campaign: 'Autumn-Collection', source: 'Newsletter ', medium: 'EMAIL' }),
		'autumn-collection|newsletter|email||'
	);
});

test( 'buildCampaignRowKey normalizes encoded and unencoded Unicode campaign values to the same key', () => {
	const keyUnencoded = buildCampaignRowKey({ campaign: 'café', source: 'newsletter' });
	const keyEncoded = buildCampaignRowKey({ campaign: 'caf%C3%A9', source: 'newsletter' });
	assert.strictEqual( keyUnencoded, 'caf%c3%a9|newsletter|||' );
	assert.strictEqual( keyEncoded, 'caf%c3%a9|newsletter|||' );
	assert.strictEqual( keyUnencoded, keyEncoded );
});

test( 'getCampaignDashboardUrl builds direct deep link to Sources with utm_campaign and focus=campaigns', () => {
	assert.strictEqual(
		getCampaignDashboardUrl( 'https://example.com/wp-admin/admin.php?page=burst#/statistics', 'autumn-collection' ),
		'https://example.com/wp-admin/admin.php?page=burst#/sources?utm_campaign=autumn-collection&focus=campaigns'
	);
});

test( 'buildCampaignUrl preserves hash fragments after UTM parameters and trims trailing separators', () => {
	assert.strictEqual(
		buildCampaignUrl( 'https://example.com/pricing/#faq', {
			source: 'linkedin',
			medium: 'social',
			campaign: 'spring'
		}),
		'https://example.com/pricing/?utm_source=linkedin&utm_medium=social&utm_campaign=spring#faq'
	);

	assert.strictEqual(
		buildCampaignUrl( 'https://example.com/pricing/?', {
			source: 'newsletter',
			medium: 'email',
			campaign: 'weekly'
		}),
		'https://example.com/pricing/?utm_source=newsletter&utm_medium=email&utm_campaign=weekly'
	);
});
