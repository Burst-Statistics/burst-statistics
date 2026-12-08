import assert from 'node:assert/strict';
import test, { afterEach, beforeEach } from 'node:test';
import path from 'node:path';
import { createRequire } from 'node:module';
import { JSDOM } from 'jsdom';
import type ReactType from 'react';
import type { Root } from 'react-dom/client';

const require = createRequire( import.meta.url );
const esbuild = require( 'esbuild' ) as typeof import( 'esbuild' );
const React = require( 'react' ) as typeof ReactType;
const { act } = React;
const { createRoot } = require( 'react-dom/client' ) as typeof import( 'react-dom/client' );
const { QueryClient, QueryClientProvider } = require( '@tanstack/react-query' ) as typeof import( '@tanstack/react-query' );

interface MockApi {
	getAction: ( action: string, args?: unknown ) => Promise<Record<string, unknown>>;
	doAction: ( action: string, data?: unknown ) => Promise<Record<string, unknown>>;
}

function setMockApi( api: MockApi ): void {
	( globalThis as Record<string, unknown> ).__gscFieldTestApi = api;
}

const APP_ROOT = path.dirname( require.resolve( '../../../package.json' ) );

let cachedFieldComponent: ReactType.ComponentType | null = null;

async function loadGoogleSearchConsoleField(): Promise<ReactType.ComponentType> {
	if ( cachedFieldComponent ) {
		return cachedFieldComponent;
	}

	const apiStubPlugin: import( 'esbuild' ).Plugin = {
		name: 'gsc-test-api-stub',
		setup( build ) {
			build.onResolve({ filter: /^@\/utils\/api$/ }, () => ({
				path: 'virtual-gsc-api',
				namespace: 'gsc-stub'
			}) );
			build.onLoad({ filter: /.*/, namespace: 'gsc-stub' }, () => ({
				contents: [
					'export const getAction = ( ...args ) => globalThis.__gscFieldTestApi.getAction( ...args );',
					'export const doAction = ( ...args ) => globalThis.__gscFieldTestApi.doAction( ...args );',
					'export const setOption = async () => ({});',
					'export const getLocalStorage = ( _key, defaultValue = null ) => defaultValue;',
					'export const setLocalStorage = () => {};',
					'export const removeLocalStorage = () => {};'
				].join( '\n' ),
				loader: 'js'
			}) );
		}
	};

	const result = await esbuild.build({
		entryPoints: [ path.join( APP_ROOT, 'src/components/Fields/GoogleSearchConsoleField.tsx' ) ],
		bundle: true,
		format: 'cjs',
		platform: 'node',
		write: false,
		loader: { '.js': 'jsx' },
		tsconfig: path.join( APP_ROOT, 'tsconfig.json' ),
		plugins: [ apiStubPlugin ],
		external: [
			'react',
			'react-dom',
			'react/jsx-runtime',
			'@tanstack/react-query',
			'@wordpress/i18n',
			'@wordpress/element',
			'@radix-ui/react-dialog',
			'lucide-react'
		]
	});

	const code = result.outputFiles[0].text;
	const mod: { exports: { default?: ReactType.ComponentType } } = { exports: {} };
	const evaluate = new Function( 'require', 'module', 'exports', code );
	evaluate( require, mod, mod.exports );
	if ( ! mod.exports.default ) {
		throw new Error( 'Expected default export from GoogleSearchConsoleField.' );
	}
	cachedFieldComponent = mod.exports.default;
	return cachedFieldComponent;
}

const DOM_WINDOW_GLOBALS = [
	'HTMLElement',
	'HTMLInputElement',
	'HTMLAnchorElement',
	'HTMLButtonElement',
	'HTMLTextAreaElement',
	'HTMLSelectElement',
	'SVGElement',
	'Element',
	'Node',
	'NodeFilter',
	'MutationObserver',
	'MouseEvent',
	'KeyboardEvent',
	'FocusEvent',
	'CustomEvent',
	'Event'
] as const;

function setupDom( settings: Record<string, unknown> = {}) {
	const dom = new JSDOM(
		'<!doctype html><html><body><div id="burst-statistics"></div><div id="modal-root"></div></body></html>',
		{ url: 'https://example.com/wp-admin/admin.php?page=burst#/settings/integrations' }
	);
	const g = globalThis as Record<string, unknown>;
	const win = dom.window as unknown as Record<string, unknown>;
	g.IS_REACT_ACT_ENVIRONMENT = true;
	g.window = dom.window;
	g.document = dom.window.document;
	for ( const key of DOM_WINDOW_GLOBALS ) {
		g[key] = win[key];
	}
	g.getComputedStyle = dom.window.getComputedStyle.bind( dom.window );
	g.requestAnimationFrame = ( cb: FrameRequestCallback ) => setTimeout( () => cb( Date.now() ), 0 ) as unknown as number;
	g.cancelAnimationFrame = ( id: number ) => clearTimeout( id );
	const burstSettings = {
		gsc_status: 'disconnected',
		gsc_reconnect_reason: '',
		...settings
	};
	g.burst_settings = burstSettings;
	win.burst_settings = burstSettings;
	return dom;
}

function findButtonByText( root: ParentNode, label: string ): HTMLButtonElement | undefined {
	return Array.from( root.querySelectorAll<HTMLButtonElement>( 'button' ) ).find(
		( btn ) => btn.textContent?.trim() === label
	);
}

let activeRoot: Root | null = null;
let activeDom: JSDOM | null = null;
let activeQueryClient: InstanceType<typeof QueryClient> | null = null;
let prevGlobals: Record<string, unknown> = {};

beforeEach( () => {
	const g = globalThis as Record<string, unknown>;
	prevGlobals = {
		window: g.window,
		document: g.document,
		getComputedStyle: g.getComputedStyle,
		requestAnimationFrame: g.requestAnimationFrame,
		cancelAnimationFrame: g.cancelAnimationFrame,
		burst_settings: g.burst_settings,
		IS_REACT_ACT_ENVIRONMENT: g.IS_REACT_ACT_ENVIRONMENT,
		__gscFieldTestApi: g.__gscFieldTestApi
	};
	for ( const key of DOM_WINDOW_GLOBALS ) {
		prevGlobals[key] = g[key];
	}
});

afterEach( async() => {
	if ( activeRoot ) {
		await act( async() => {
			activeRoot?.unmount();
		});
		activeRoot = null;
	}
	if ( activeQueryClient ) {
		activeQueryClient.clear();
		activeQueryClient = null;
	}
	if ( activeDom ) {
		activeDom.window.close();
		activeDom = null;
	}
	const g = globalThis as Record<string, unknown>;
	Object.entries( prevGlobals ).forEach( ([ key, val ]) => {
		if ( undefined === val ) {
			delete g[key];
		} else {
			g[key] = val;
		}
	});
});

async function waitForCondition( check: () => boolean, timeoutMs = 1000 ): Promise<void> {
	const deadline = Date.now() + timeoutMs;
	while ( ! check() ) {
		if ( Date.now() >= deadline ) {
			throw new Error( 'Timed out waiting for component condition.' );
		}
		await act( async() => {
			await new Promise( ( resolve ) => setTimeout( resolve, 5 ) );
		});
	}
}

async function mountField( dom: JSDOM ) {
	activeDom = dom;
	const GoogleSearchConsoleField = await loadGoogleSearchConsoleField();
	activeQueryClient = new QueryClient({
		defaultOptions: {
			queries: { retry: false, gcTime: Infinity }
		}
	});

	const container = dom.window.document.getElementById( 'burst-statistics' )!;
	activeRoot = createRoot( container );
	await act( async() => {
		activeRoot!.render(
			<QueryClientProvider client={ activeQueryClient! }>
				<GoogleSearchConsoleField />
			</QueryClientProvider>
		);
	});
	return container;
}

async function renderField( statusPayload: Record<string, unknown>, initialSettings: Record<string, unknown> = {}) {
	const dom = setupDom( initialSettings );
	const doCalls: Array<{ action: string; data: unknown }> = [];
	let resolved = false;

	setMockApi({
		getAction: async() => {
			resolved = true;
			return statusPayload;
		},
		doAction: async( action: string, data: unknown ) => {
			doCalls.push({ action, data });
			return { status: 'disconnected' };
		}
	});

	const container = await mountField( dom );
	await waitForCondition( () => resolved );

	return { dom, container, doCalls };
}

test( 'GoogleSearchConsoleField renders invalid_grant needs-reconnect explanation and troubleshooting link', async() => {
	const { container } = await renderField(
		{
			status: 'needs-reconnect',
			reconnect_reason: 'invalid_grant'
		},
		{
			gsc_status: 'needs-reconnect',
			gsc_reconnect_reason: 'invalid_grant'
		}
	);

	assert.ok( container.textContent?.includes( 'Reconnection required' ) );
	assert.ok( findButtonByText( container, 'Reconnect' ) );

	const reasonEl = container.querySelector<HTMLElement>( '[data-testid="gsc-reconnect-reason"]' );
	assert.ok( reasonEl, 'Expected invalid_grant explanation to render.' );
	assert.ok(
		reasonEl.textContent?.includes(
			'Google no longer accepts this connection. Reconnect to resume syncing.'
		)
	);

	const helpLink = reasonEl.querySelector<HTMLAnchorElement>( 'a' );
	assert.ok( helpLink );
	assert.match( helpLink.href, /\/see-your-google-search-queries-right-in-your-burst-dashboard\/#troubleshooting$/ );
	assert.strictEqual( helpLink.target, '_blank' );
});

test( 'GoogleSearchConsoleField lets a needs-reconnect connection be disconnected from this site', async() => {
	const { dom, container, doCalls } = await renderField(
		{ status: 'needs-reconnect', reconnect_reason: 'invalid_grant' },
		{ gsc_status: 'needs-reconnect', gsc_reconnect_reason: 'invalid_grant' }
	);

	assert.ok( findButtonByText( container, 'Reconnect' ) );
	await act( async() => {
		findButtonByText( container, 'Disconnect' )!.click();
	});
	const dialog = dom.window.document.getElementById( 'modal-root' )!.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( dialog, 'Disconnect this site' )!.click();
	});
	await waitForCondition( () => Boolean( container.textContent?.includes( 'Not connected' ) ) );

	assert.deepStrictEqual( doCalls, [ { action: 'gsc_disconnect', data: {} } ]);
	assert.strictEqual( container.querySelector( '[data-testid="gsc-reconnect-reason"]' ), null );
});

test( 'GoogleSearchConsoleField hides invalid_grant explanation when needs-reconnect has no reason', async() => {
	const { container } = await renderField(
		{ status: 'needs-reconnect' },
		{ gsc_status: 'needs-reconnect', gsc_reconnect_reason: '' }
	);

	assert.ok( container.textContent?.includes( 'Reconnection required' ) );
	assert.ok( findButtonByText( container, 'Reconnect' ) );
	assert.strictEqual( container.querySelector( '[data-testid="gsc-reconnect-reason"]' ), null );
});

test( 'GoogleSearchConsoleField disconnect modal clearly explains both choices, respects Cancel, and disconnects this site without revoking', async() => {
	const { dom, container, doCalls } = await renderField(
		{
			status: 'connected',
			property: 'sc-domain:example.com',
			property_status: 'matched',
			site_url: 'https://example.com/'
		},
		{ gsc_status: 'connected' }
	);

	assert.ok( container.textContent?.includes( 'Connected' ) );

	await act( async() => {
		findButtonByText( container, 'Disconnect' )!.click();
	});

	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' );
	assert.ok( dialog, 'Expected disconnect confirmation dialog.' );
	assert.ok( dialog.textContent?.includes( 'Disconnect this site' ) );
	assert.ok( dialog.textContent?.includes( 'Disconnect all sites' ) );
	assert.ok( dialog.textContent?.includes( 'Other sites using this Google account stay connected.' ) );
	assert.ok( dialog.textContent?.includes( 'Revokes Burst’s access in Google.' ) );
	assert.ok( findButtonByText( dialog, 'Disconnect this site' ) );
	assert.ok( findButtonByText( dialog, 'Disconnect all sites' ) );

	const permissionsLink = Array.from( dialog.querySelectorAll<HTMLAnchorElement>( 'a' ) ).find(
		( link ) => 'Google account permissions' === link.textContent?.trim()
	);
	assert.ok( permissionsLink );
	assert.strictEqual( permissionsLink.href, 'https://myaccount.google.com/permissions' );
	assert.strictEqual( permissionsLink.target, '_blank' );
	assert.strictEqual( permissionsLink.rel, 'noopener noreferrer' );

	// Cancel closes the dialog without calling gsc_disconnect.
	await act( async() => {
		findButtonByText( dialog, 'Cancel' )!.click();
	});
	assert.strictEqual( doCalls.length, 0 );
	assert.ok( container.textContent?.includes( 'Connected' ) );

	// Confirming "Disconnect this site" triggers gsc_disconnect without revoke and transitions state to Not connected.
	await act( async() => {
		findButtonByText( container, 'Disconnect' )!.click();
	});
	const confirmDialog = modalRoot.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( confirmDialog, 'Disconnect this site' )!.click();
	});
	await waitForCondition( () => Boolean( container.textContent?.includes( 'Not connected' ) ) );

	assert.deepStrictEqual( doCalls, [ { action: 'gsc_disconnect', data: {} } ]);
	assert.ok( container.textContent?.includes( 'Not connected' ) );
	assert.ok( findButtonByText( container, 'Connect' ) );
});

test( 'GoogleSearchConsoleField disconnect all sites passes revoke: true and transitions to Not connected', async() => {
	const { dom, container, doCalls } = await renderField(
		{
			status: 'connected',
			property: 'sc-domain:example.com',
			property_status: 'matched',
			site_url: 'https://example.com/'
		},
		{ gsc_status: 'connected' }
	);

	await act( async() => {
		findButtonByText( container, 'Disconnect' )!.click();
	});
	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( dialog, 'Disconnect all sites' )!.click();
	});
	await waitForCondition( () => Boolean( container.textContent?.includes( 'Not connected' ) ) );

	assert.deepStrictEqual( doCalls, [ { action: 'gsc_disconnect', data: { revoke: true } } ]);
	assert.ok( container.textContent?.includes( 'Not connected' ) );
	assert.ok( findButtonByText( container, 'Connect' ) );
});

test( 'GoogleSearchConsoleField disconnected state opens connect modal with troubleshooting link', async() => {
	const { dom, container } = await renderField(
		{ status: 'disconnected' },
		{ gsc_status: 'disconnected', gsc_reconnect_reason: '' }
	);

	assert.ok( container.textContent?.includes( 'Not connected' ) );
	assert.strictEqual( container.querySelector( '[data-testid="gsc-reconnect-reason"]' ), null );

	await act( async() => {
		findButtonByText( container, 'Connect' )!.click();
	});

	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' );
	assert.ok( dialog, 'Expected connect confirmation dialog.' );

	const helpLink = Array.from( dialog.querySelectorAll<HTMLAnchorElement>( 'a' ) ).find(
		( link ) => 'Help with connecting' === link.textContent?.trim()
	);
	assert.ok( helpLink );
	assert.match( helpLink.href, /\/see-your-google-search-queries-right-in-your-burst-dashboard\/#troubleshooting$/ );
});

test( 'GoogleSearchConsoleField hydrates invalid_grant reason from localized burst_settings before API resolves', async() => {
	const dom = setupDom({
		gsc_status: 'needs-reconnect',
		gsc_reconnect_reason: 'invalid_grant'
	});

	let resolveStatus!: ( value: Record<string, unknown> ) => void;
	const pendingStatus = new Promise<Record<string, unknown>>( ( resolve ) => {
		resolveStatus = resolve;
	});

	setMockApi({
		getAction: () => pendingStatus,
		doAction: async() => ({ status: 'disconnected' })
	});

	const container = await mountField( dom );

	const reasonEl = container.querySelector<HTMLElement>( '[data-testid="gsc-reconnect-reason"]' );
	assert.ok( reasonEl, 'Expected placeholderData from burst_settings to render invalid_grant immediately.' );
	assert.ok( reasonEl.textContent?.includes( 'Google no longer accepts this connection. Reconnect to resume syncing.' ) );

	// Once the server confirms reconnect or connected state without a reason, the notice disappears.
	resolveStatus({
		status: 'connected',
		property: 'sc-domain:example.com',
		property_status: 'matched',
		site_url: 'https://example.com/'
	});
	await waitForCondition( () => null === container.querySelector( '[data-testid="gsc-reconnect-reason"]' ) );
	assert.strictEqual( container.querySelector( '[data-testid="gsc-reconnect-reason"]' ), null );
});

test( 'GoogleSearchConsoleField stays Connected when gsc_disconnect reports failure', async() => {
	const dom = setupDom({ gsc_status: 'connected' });
	let statusCalls = 0;

	setMockApi({
		getAction: async() => {
			statusCalls += 1;
			return {
				status: 'connected',
				property: 'sc-domain:example.com',
				property_status: 'matched',
				site_url: 'https://example.com/'
			};
		},
		doAction: async() => ({
			status: 'connected',
			error: 'revoke_failed',
			message: 'Could not revoke Google Search Console access for all sites. Please try again, or disconnect this site only.'
		})
	});

	const container = await mountField( dom );
	await waitForCondition( () => 1 <= statusCalls && Boolean( container.textContent?.includes( 'Connected' ) ) );

	await act( async() => {
		findButtonByText( container, 'Disconnect' )!.click();
	});
	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( dialog, 'Disconnect all sites' )!.click();
	});

	await waitForCondition( () => 2 <= statusCalls );
	assert.ok( container.textContent?.includes( 'Connected' ) );
	assert.ok( ! container.textContent?.includes( 'Not connected' ) );
});
