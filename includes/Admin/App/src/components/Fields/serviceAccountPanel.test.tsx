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
const { QueryClient, QueryClientProvider } = require( '@tanstack/react-query' ) as typeof import( '@tanstack/react-query' );

let createRootFn: typeof import( 'react-dom/client' )['createRoot'] | null = null;
function getCreateRoot() {
	if ( ! createRootFn ) {
		createRootFn = ( require( 'react-dom/client' ) as typeof import( 'react-dom/client' ) ).createRoot;
	}
	return createRootFn;
}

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
		name: 'gsc-sa-test-api-stub',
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
		gsc_connect_method: 'none',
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

function setTextareaValue( dom: JSDOM, textarea: HTMLTextAreaElement, value: string ): void {
	const setter = Object.getOwnPropertyDescriptor( dom.window.HTMLTextAreaElement.prototype, 'value' )?.set;
	setter?.call( textarea, value );
	textarea.dispatchEvent( new dom.window.Event( 'input', { bubbles: true }) );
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

		// Unmounting an open dialog schedules its close transition on a timer.
		// Let it run while the jsdom globals are still installed, or it dispatches
		// a jsdom event after they are restored.
		await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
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
	activeRoot = getCreateRoot()( container );
	await act( async() => {
		activeRoot!.render(
			<QueryClientProvider client={ activeQueryClient! }>
				<GoogleSearchConsoleField />
			</QueryClientProvider>
		);
	});
	return container;
}

const VALID_SA_JSON = JSON.stringify({
	type: 'service_account',
	client_email: 'burst-gsc@test-project.iam.gserviceaccount.com',
	private_key: '-----BEGIN PRIVATE KEY-----\nMIIE...\n-----END PRIVATE KEY-----\n'
});

test( 'ServiceAccountPanel expands under Advanced, validates client-side, surfaces server error, and connects with pasted JSON', async() => {
	const dom = setupDom();
	let statusCall = 0;
	const doCalls: Array<{ action: string; data: unknown }> = [];
	let shouldFailNext = true;

	setMockApi({
		getAction: async() => {
			++statusCall;
			if ( 1 === statusCall ) {
				return { status: 'disconnected', connect_method: 'none' };
			}
			return {
				status: 'connected',
				connect_method: 'service_account',
				property: 'sc-domain:example.com',
				property_status: 'matched',
				site_url: 'https://example.com/'
			};
		},
		doAction: async( action: string, data: unknown ) => {
			doCalls.push({ action, data });
			if ( shouldFailNext ) {
				shouldFailNext = false;
				return {
					error: 'invalid_grant',
					message: 'Google rejected the service account key.'
				};
			}
			return { status: 'connected' };
		}
	});

	const container = await mountField( dom );
	await waitForCondition( () => 1 <= statusCall && Boolean( findButtonByText( container, 'Connect' ) ) );

	await act( async() => {
		findButtonByText( container, 'Connect' )!.click();
	});

	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' )!;
	assert.ok( dialog );

	// Advanced section is collapsed by default.
	assert.strictEqual( dialog.querySelector( '#burst-gsc-service-account-json' ), null );
	await act( async() => {
		findButtonByText( dialog, 'Advanced' )!.click();
	});

	const textarea = dialog.querySelector<HTMLTextAreaElement>( '#burst-gsc-service-account-json' )!;
	assert.ok( textarea );
	const guideLink = Array.from( dialog.querySelectorAll<HTMLAnchorElement>( 'a' ) ).find(
		( link ) => 'Service account setup guide' === link.textContent?.trim()
	);
	assert.ok( guideLink );
	assert.match( guideLink.href, /how-to-connect-google-search-console-with-a-service-account\/$/ );

	// Client-side validation catches invalid JSON before invoking REST.
	await act( async() => {
		setTextareaValue( dom, textarea, '{invalid-json' );
	});
	await act( async() => {
		findButtonByText( dialog, 'Connect with service account' )!.click();
	});
	assert.strictEqual( doCalls.length, 0 );
	assert.match( dialog.querySelector( '[role="alert"]' )?.textContent ?? '', /valid JSON/ );

	// Server rejection displays inside the dialog without closing or saving.
	await act( async() => {
		setTextareaValue( dom, textarea, VALID_SA_JSON );
	});
	await act( async() => {
		findButtonByText( dialog, 'Connect with service account' )!.click();
	});
	await waitForCondition( () => 1 === doCalls.length );
	assert.match( dialog.querySelector( '[role="alert"]' )?.textContent ?? '', /Google rejected the service account key\./ );

	// Resubmitting succeeds, invalidates status to Connected, and closes the modal.
	await act( async() => {
		findButtonByText( dialog, 'Connect with service account' )!.click();
	});
	await waitForCondition( () => Boolean( container.textContent?.includes( 'Connected' ) ) );

	assert.strictEqual( doCalls.length, 2 );
	assert.deepStrictEqual( doCalls[1], {
		action: 'gsc_connect_service_account',
		data: { credentials_json: VALID_SA_JSON }
	});
	assert.strictEqual( modalRoot.querySelector( '[role="dialog"]' ), null );
});

test( 'ServiceAccountPanel supports JSON file upload and service account Disconnect modal deletes locally', async() => {
	const dom = setupDom();
	let connected = false;
	let initialFetched = false;
	const doCalls: Array<{ action: string; data: unknown }> = [];

	setMockApi({
		getAction: async() => {
			initialFetched = true;
			return connected ?
				{ status: 'connected', connect_method: 'service_account', property: '', property_status: 'pending' } :
				{ status: 'disconnected', connect_method: 'none' };
		},
		doAction: async( action: string, data: unknown ) => {
			doCalls.push({ action, data });
			if ( 'gsc_connect_service_account' === action ) {
				connected = true;
				return { status: 'connected' };
			}
			connected = false;
			return { status: 'disconnected' };
		}
	});

	const container = await mountField( dom );
	await waitForCondition( () => initialFetched && Boolean( findButtonByText( container, 'Connect' ) ) );

	await act( async() => {
		findButtonByText( container, 'Connect' )!.click();
	});
	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( dialog, 'Advanced' )!.click();
	});

	const fileInput = dialog.querySelector<HTMLInputElement>( '[data-testid="gsc-sa-file-input"]' )!;
	assert.ok( fileInput );

	const fakeFile = new dom.window.File([ VALID_SA_JSON ], 'gsc-sa.json', { type: 'application/json' });
	if ( 'function' !== typeof fakeFile.text ) {
		Object.defineProperty( fakeFile, 'text', {
			value: async() => VALID_SA_JSON
		});
	}
	Object.defineProperty( fileInput, 'files', {
		value: [ fakeFile ],
		configurable: true
	});
	await act( async() => {
		fileInput.dispatchEvent( new dom.window.Event( 'change', { bubbles: true }) );
	});

	const textarea = dialog.querySelector<HTMLTextAreaElement>( '#burst-gsc-service-account-json' )!;
	await waitForCondition( () => VALID_SA_JSON === textarea.value );
	assert.strictEqual( textarea.value, VALID_SA_JSON );

	await act( async() => {
		findButtonByText( dialog, 'Connect with service account' )!.click();
	});
	await waitForCondition( () => Boolean( container.textContent?.includes( 'Connected' ) ) );

	// Disconnect modal uses local-deletion wording for service_account and resets state.
	await act( async() => {
		findButtonByText( container, 'Disconnect' )!.click();
	});
	const disconnectDialog = modalRoot.querySelector( '[role="dialog"]' )!;
	assert.ok( disconnectDialog.textContent?.includes( 'Burst deletes the stored service account key from this site.' ) );

	await act( async() => {
		findButtonByText( disconnectDialog, 'Disconnect' )!.click();
	});
	await waitForCondition( () => Boolean( container.textContent?.includes( 'Not connected' ) ) );
	assert.deepStrictEqual( doCalls.map( ( c ) => c.action ), [ 'gsc_connect_service_account', 'gsc_disconnect' ]);
});

test( 'ServiceAccountPanel rejects non-JSON or oversized files and clearing modal resets server error', async() => {
	const dom = setupDom();
	let initialFetched = false;

	setMockApi({
		getAction: async() => {
			initialFetched = true;
			return { status: 'disconnected', connect_method: 'none' };
		},
		doAction: async() => ({
			error: 'invalid_grant',
			message: 'Invalid service account key.'
		})
	});

	const container = await mountField( dom );
	await waitForCondition( () => initialFetched && Boolean( findButtonByText( container, 'Connect' ) ) );

	await act( async() => {
		findButtonByText( container, 'Connect' )!.click();
	});
	const modalRoot = dom.window.document.getElementById( 'modal-root' )!;
	const dialog = modalRoot.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( dialog, 'Advanced' )!.click();
	});

	const fileInput = dialog.querySelector<HTMLInputElement>( '[data-testid="gsc-sa-file-input"]' )!;
	const badExtFile = new dom.window.File([ VALID_SA_JSON ], 'notes.txt', { type: 'text/plain' });
	Object.defineProperty( fileInput, 'files', {
		value: [ badExtFile ],
		configurable: true
	});
	await act( async() => {
		fileInput.dispatchEvent( new dom.window.Event( 'change', { bubbles: true }) );
	});
	await waitForCondition( () => Boolean( dialog.querySelector( '[role="alert"]' ) ) );
	assert.match( dialog.querySelector( '[role="alert"]' )?.textContent ?? '', /\.json/ );

	// Oversized JSON file is rejected before reading.
	const oversizedFile = {
		name: 'huge.json',
		type: 'application/json',
		size: 70000,
		text: async() => VALID_SA_JSON
	};
	Object.defineProperty( fileInput, 'files', {
		value: [ oversizedFile ],
		configurable: true
	});
	await act( async() => {
		fileInput.dispatchEvent( new dom.window.Event( 'change', { bubbles: true }) );
	});
	await waitForCondition( () => /too large/.test( dialog.querySelector( '[role="alert"]' )?.textContent ?? '' ) );

	// Cancelling the dialog clears errors cleanly when reopened.
	await act( async() => {
		findButtonByText( dialog, 'Cancel' )!.click();
	});
	await act( async() => {
		findButtonByText( container, 'Connect' )!.click();
	});
	const reopened = modalRoot.querySelector( '[role="dialog"]' )!;
	await act( async() => {
		findButtonByText( reopened, 'Advanced' )!.click();
	});
	assert.strictEqual( reopened.querySelector( '[role="alert"]' ), null );
});
