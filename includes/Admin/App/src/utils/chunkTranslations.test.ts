import assert from 'node:assert/strict';
import test from 'node:test';
import { __, resetLocaleData } from '@wordpress/i18n';
import { applyChunkTranslations } from './chunkTranslations';

/**
 * Builds a JED translation file as WordPress serves it for one chunk.
 *
 * @param {string} key      Locale data key, `burst-statistics` or `messages`.
 * @param {string} source   Source string.
 * @param {string} target   Translated string.
 * @return {string} The JSON string.
 */
function jed( key: string, source: string, target: string ): string {
	return JSON.stringify({
		locale_data: {
			[ key ]: {
				'': { domain: key, lang: 'ro_RO', 'plural-forms': 'nplurals=3; plural=(n==1 ? 0 : (n==0 || (n%100 > 0 && n%100 < 20)) ? 1 : 2);' },
				[ source ]: [ target ]
			}
		}
	});
}

test.beforeEach( () => {
	resetLocaleData( undefined, 'burst-statistics' );
});

test( 'chunk translations are available right after they are applied', () => {
	applyChunkTranslations([ jed( 'messages', 'Pageviews', 'Vizualizări' ) ]);
	assert.strictEqual( __( 'Pageviews', 'burst-statistics' ), 'Vizualizări' );
});

test( 'translations of several chunks are merged, not replaced', () => {
	applyChunkTranslations([
		jed( 'messages', 'Pageviews', 'Vizualizări' ),
		jed( 'burst-statistics', 'Tablet', 'Tabletă' )
	]);
	assert.strictEqual( __( 'Pageviews', 'burst-statistics' ), 'Vizualizări' );
	assert.strictEqual( __( 'Tablet', 'burst-statistics' ), 'Tabletă' );
});

test( 'a corrupt or empty translation file is skipped', () => {
	applyChunkTranslations([ '{not json', '{}', 'null', jed( 'messages', 'Visitors', 'Vizitatori' ) ]);
	assert.strictEqual( __( 'Visitors', 'burst-statistics' ), 'Vizitatori' );
});

test( 'missing translations leave the source strings', () => {
	applyChunkTranslations( undefined );
	assert.strictEqual( __( 'Sessions', 'burst-statistics' ), 'Sessions' );
});
