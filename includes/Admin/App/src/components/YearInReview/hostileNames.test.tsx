import assert from 'node:assert/strict';
import test from 'node:test';
import path from 'node:path';
import { createRequire } from 'node:module';
import { JSDOM } from 'jsdom';
import type ReactType from 'react';

const require = createRequire( import.meta.url );
const esbuild = require( 'esbuild' ) as typeof import( 'esbuild' );
const React = require( 'react' ) as typeof ReactType;
const { act } = React;
const { createRoot } = require( 'react-dom/client' ) as typeof import( 'react-dom/client' );

const APP_ROOT = path.dirname( require.resolve( '../../../package.json' ) );

interface Bundle {
	YearInReviewCard: ReactType.ComponentType<Record<string, unknown>>;
	buildCards: ( sections: unknown, isPro: boolean ) => Array<{ id: string }>;
	SAMPLE_HOSTILE_STORY: { sections: unknown; isPro: boolean; site: string };
}

/**
 * Bundles the cards with their real helpers, so the test renders what ships.
 */
async function loadCards(): Promise<Bundle> {
	const result = await esbuild.build({
		stdin: {
			contents: [
				'export { default as YearInReviewCard } from \'./YearInReviewCard\';',
				'export { buildCards } from \'./buildCards\';',
				'export { SAMPLE_HOSTILE_STORY } from \'./sampleStory\';'
			].join( '\n' ),
			resolveDir: path.join( APP_ROOT, 'src/components/YearInReview' ),
			loader: 'ts'
		},
		bundle: true,
		format: 'cjs',
		platform: 'node',
		write: false,
		jsx: 'automatic',
		loader: { '.js': 'jsx' },
		tsconfig: path.join( APP_ROOT, 'tsconfig.json' ),
		external: [ 'react', 'react-dom', 'react/jsx-runtime', '@wordpress/i18n', '@wordpress/element', '@wordpress/url' ]
	});
	const mod: { exports: Record<string, unknown> } = { exports: {} };
	new Function( 'require', 'module', 'exports', result.outputFiles[0].text )( require, mod, mod.exports );
	return mod.exports as unknown as Bundle;
}

test( 'names that hold markup render as text on every card', async() => {
	const dom = new JSDOM( '<!doctype html><html><body><div id="root"></div></body></html>', { url: 'https://example.com/wp-admin/' });
	const g = globalThis as Record<string, unknown>;
	g.IS_REACT_ACT_ENVIRONMENT = true;
	g.window = dom.window;
	g.document = dom.window.document;
	g.HTMLElement = dom.window.HTMLElement;
	g.burst_settings = { is_pro: true, burst_version: '1.0', countries: { NL: 'Netherlands' } };
	( dom.window as unknown as Record<string, unknown> ).burst_settings = g.burst_settings;

	// jsdom has no canvas; the share image draws nothing here.
	dom.window.HTMLCanvasElement.prototype.getContext = () => null;

	const { YearInReviewCard, buildCards, SAMPLE_HOSTILE_STORY } = await loadCards();
	const container = dom.window.document.getElementById( 'root' ) as HTMLElement;
	const root = createRoot( container );
	const ids = buildCards( SAMPLE_HOSTILE_STORY.sections, true ).map( ( card ) => card.id );
	let text = '';

	for ( const id of ids ) {
		await act( async() => {
			root.render( React.createElement( YearInReviewCard, { id, story: SAMPLE_HOSTILE_STORY, onReplay: () => {}, onClose: () => {} }) );
		});
		assert.equal( container.querySelectorAll( 'script, img[onerror], a[href^="javascript"]' ).length, 0, `card ${id} rendered markup from a name` );
		text += container.textContent ?? '';
	}
	await act( async() => root.unmount() );

	assert.ok( text.includes( '<script>window.__yirXss=1</script><strong>bold</strong>' ), 'the page title shows as text' );
	assert.ok( text.includes( '<a href="javascript:alert(1)">link</a>' ), 'the most read title shows as text' );
	assert.equal( ( dom.window as unknown as Record<string, unknown> ).__yirXss, undefined );
});
