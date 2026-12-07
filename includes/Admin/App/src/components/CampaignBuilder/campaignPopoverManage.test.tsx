import assert from 'node:assert/strict';
import test, { afterEach, beforeEach } from 'node:test';
import { JSDOM } from 'jsdom';
import React, { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { formatNumber, formatShortDate } from '../../utils/numberFormat';
import { CampaignChannelIcon } from './CampaignChannelIcon';
import { CampaignPopoverActions } from './CampaignPopoverActions';
import { CampaignPopoverFooter } from './CampaignPopoverFooter';
import type { CampaignLinkRecord } from './useCampaignLinks';

const SAMPLE_LINKS: CampaignLinkRecord[] = [
	{
		id: 101,
		post_id: 22513,
		page_url: '/spring-post/',
		base_url: 'https://burst.local/spring-post/',
		preset: 'linkedin',
		campaign: 'post-22513',
		source: 'linkedin',
		medium: 'social',
		term: '',
		content: '',
		url: 'https://burst.local/spring-post/?utm_source=linkedin&utm_medium=social&utm_campaign=post-22513',
		visitors: 6,
		created_at: 1793664000,
		updated_at: 1793664000
	},
	{
		id: 102,
		post_id: 22513,
		page_url: '/spring-post/',
		base_url: 'https://burst.local/spring-post/',
		preset: 'other',
		campaign: 'kerst-2026',
		source: 'partner-newsletter',
		medium: 'referral',
		term: 'pricing',
		content: 'cta-top',
		url: 'https://burst.local/spring-post/?utm_source=partner-newsletter&utm_medium=referral&utm_campaign=kerst-2026&utm_term=pricing&utm_content=cta-top',
		visitors: 48,
		created_at: 1794441600,
		updated_at: 1794441600
	}
];

function setupDom() {
	const dom = new JSDOM( '<!doctype html><html><body><div id="root"></div></body></html>', {
		url: 'https://burst.local/wp-admin/edit.php'
	});
	const g = globalThis as Record<string, unknown>;
	( g as { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
	g.window = dom.window;
	g.document = dom.window.document;
	g.HTMLElement = dom.window.HTMLElement;
	g.SVGElement = dom.window.SVGElement;
	g.Node = dom.window.Node;
	g.burst_settings = {
		dashboard_url: 'https://burst.local/wp-admin/admin.php?page=burst',
		locale: 'en_US'
	};
	return dom;
}

function findButtonByAriaPrefix( root: HTMLElement, prefix: string ): HTMLButtonElement | undefined {
	return Array.from( root.querySelectorAll<HTMLButtonElement>( 'button' ) ).find( ( btn ) =>
		btn.getAttribute( 'aria-label' )?.startsWith( prefix )
	);
}

function findButtonByText( root: HTMLElement, text: string ): HTMLButtonElement | undefined {
	return Array.from( root.querySelectorAll<HTMLButtonElement>( 'button' ) ).find(
		( btn ) => btn.textContent?.trim() === text
	);
}

let activeRoot: Root | null = null;
let prevGlobals: Record<string, unknown> = {};

beforeEach( () => {
	const g = globalThis as Record<string, unknown>;
	prevGlobals = {
		window: g.window,
		document: g.document,
		HTMLElement: g.HTMLElement,
		SVGElement: g.SVGElement,
		Node: g.Node,
		burst_settings: g.burst_settings,
		IS_REACT_ACT_ENVIRONMENT: g.IS_REACT_ACT_ENVIRONMENT
	};
});

afterEach( async() => {
	if ( activeRoot ) {
		await act( async() => {
			activeRoot?.unmount();
		});
		activeRoot = null;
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

test( 'formatShortDate formats timestamps using burst_settings.locale and handles invalid inputs', () => {
	const g = globalThis as { burst_settings?: { locale?: string } };
	assert.strictEqual( formatShortDate( 0 ), '' );
	assert.strictEqual( formatShortDate( -10 ), '' );

	g.burst_settings = { locale: 'en_US' };
	const formattedEn = formatShortDate( 1793664000 );
	assert.ok( formattedEn.includes( 'Nov' ) && formattedEn.includes( '3' ), `Unexpected en_US date: ${ formattedEn }` );

	g.burst_settings = { locale: 'nl_NL' };
	assert.ok( 0 < formatShortDate( 1793664000 ).length );

	g.burst_settings = { locale: 'de_DE_formal' };
	assert.ok( 0 < formatShortDate( 1793664000 ).length );

	g.burst_settings = { locale: 'invalid_locale_tag_@@' };
	assert.ok( 0 < formatShortDate( 1793664000 ).length );
});

test( 'CampaignChannelIcon renders distinct SVG icons for all presets', () => {
	const dom = setupDom();
	const container = dom.window.document.getElementById( 'root' )!;
	activeRoot = createRoot( container );

	const presets = [ 'newsletter', 'linkedin', 'facebook', 'x', 'instagram', 'other', 'unknown' ];
	act( () => {
		activeRoot!.render(
			<div>
				{ presets.map( ( preset ) => (
					<span key={ preset } data-preset={ preset }>
						<CampaignChannelIcon preset={ preset } />
					</span>
				) ) }
			</div>
		);
	});

	presets.forEach( ( preset ) => {
		const svg = container.querySelector( `[data-preset="${ preset }"] svg` );
		assert.ok( svg, `Expected SVG icon for preset ${ preset }` );
	});
});

test( 'CampaignPopoverFooter toggles list, shows custom source hint, and handles copy/edit/inline-delete', async() => {
	const dom = setupDom();
	const container = dom.window.document.getElementById( 'root' )!;
	activeRoot = createRoot( container );

	const editedIds: number[] = [];
	const copiedIds: number[] = [];
	const deletedIds: number[] = [];

	const Harness: React.FC = () => {
		const [ links, setLinks ] = useState<CampaignLinkRecord[]>( SAMPLE_LINKS );
		const [ expanded, setExpanded ] = useState<boolean>( true );
		const [ editingLinkId, setEditingLinkId ] = useState<number | null>( null );
		const [ copiedRowId, setCopiedRowId ] = useState<number | null>( null );
		const totalVisitors = links.reduce( ( sum, item ) => sum + item.visitors, 0 );

		return (
			<CampaignPopoverFooter
				postId={ 22513 }
				linksConfig={{
					links,
					linksExpanded: expanded,
					editingLinkId,
					copiedRowId,
					deletingId: null,
					onToggleLinks: () => setExpanded( ( prev ) => ! prev ),
					onEditLink: ( link ) => {
						editedIds.push( link.id );
						setEditingLinkId( link.id );
					},
					onCopyRow: ( link ) => {
						copiedIds.push( link.id );
						setCopiedRowId( link.id );
					},
					onDeleteLink: async( link ) => {
						deletedIds.push( link.id );
						setLinks( ( prev ) => prev.filter( ( row ) => row.id !== link.id ) );
						return true;
					}
				}}
				summaryCount={ links.length }
				summaryVisitors={ totalVisitors }
				effectiveCampaign="spring-post"
			/>
		);
	};

	await act( async() => {
		activeRoot!.render( <Harness /> );
	});

	// Expanded summary and rows render with date + custom source subtext + visitor pills.
	assert.ok( container.textContent?.includes( '2 earlier links · 54 visitors' ) );
	assert.ok( container.textContent?.includes( 'post-22513' ) );
	assert.ok( container.textContent?.includes( 'kerst-2026' ) );
	assert.ok( container.textContent?.includes( 'partner-newsletter' ) );
	assert.ok( container.textContent?.includes( '6 visitors' ) );
	assert.ok( container.textContent?.includes( '48 visitors' ) );

	// Collapse and re-expand toggle hides/restores rows.
	const toggleBtn = container.querySelector<HTMLButtonElement>( 'button[aria-expanded="true"]' )!;
	await act( async() => {
		toggleBtn.click();
	});
	assert.strictEqual( toggleBtn.getAttribute( 'aria-expanded' ), 'false' );
	assert.ok( ! container.textContent?.includes( 'kerst-2026' ) );

	await act( async() => {
		toggleBtn.click();
	});
	assert.strictEqual( toggleBtn.getAttribute( 'aria-expanded' ), 'true' );
	assert.ok( container.textContent?.includes( 'kerst-2026' ) );

	// Row copy highlights check icon and calls onCopyRow.
	const copyBtn = findButtonByAriaPrefix( container, 'Copy kerst-2026' )!;
	await act( async() => {
		copyBtn.click();
	});
	assert.deepStrictEqual( copiedIds, [ 102 ]);
	assert.ok( copyBtn.querySelector( 'svg.text-green-700' ) );

	// Row edit triggers onEditLink and adds active edit styling.
	const editBtn = findButtonByAriaPrefix( container, 'Edit kerst-2026' )!;
	await act( async() => {
		editBtn.click();
	});
	assert.deepStrictEqual( editedIds, [ 102 ]);
	assert.ok( editBtn.parentElement?.className.includes( 'bg-green-50/70' ) );

	// Inline delete confirmation: Cancel aborts cleanly without deleting.
	const trashBtn = findButtonByAriaPrefix( container, 'Delete kerst-2026' )!;
	await act( async() => {
		trashBtn.click();
	});
	const cancelBtn = findButtonByText( container, 'Cancel' )!;
	assert.ok( cancelBtn );
	await act( async() => {
		cancelBtn.click();
	});
	assert.deepStrictEqual( deletedIds, []);
	assert.ok( container.textContent?.includes( 'kerst-2026' ) );

	// Confirming inline Delete invokes onDeleteLink, removes row, and updates summary totals.
	await act( async() => {
		findButtonByAriaPrefix( container, 'Delete kerst-2026' )!.click();
	});
	await act( async() => {
		findButtonByText( container, 'Delete' )!.click();
	});
	assert.deepStrictEqual( deletedIds, [ 102 ]);
	assert.ok( ! container.textContent?.includes( 'kerst-2026' ) );
	assert.ok( container.textContent?.includes( '1 earlier link · 6 visitors' ) );
});

test( 'CampaignPopoverFooter hides completely when showMetaFooter is false and no links exist', async() => {
	const dom = setupDom();
	const container = dom.window.document.getElementById( 'root' )!;
	activeRoot = createRoot( container );

	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverFooter
				postId={ 0 }
				linksConfig={{
					links: [],
					linksExpanded: false,
					editingLinkId: null,
					copiedRowId: null,
					deletingId: null,
					onToggleLinks: () => {},
					onEditLink: () => {},
					onCopyRow: () => {},
					onDeleteLink: async() => false
				}}
				summaryCount={ 0 }
				summaryVisitors={ 0 }
				effectiveCampaign=""
				showMetaFooter={ false }
			/>
		);
	});
	assert.strictEqual( container.innerHTML, '' );

	// When links exist for a selected post even with showMetaFooter=false, footer links show without "View in Campaigns".
	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverFooter
				postId={ 22513 }
				linksConfig={{
					links: [ SAMPLE_LINKS[0] ],
					linksExpanded: true,
					editingLinkId: null,
					copiedRowId: null,
					deletingId: null,
					onToggleLinks: () => {},
					onEditLink: () => {},
					onCopyRow: () => {},
					onDeleteLink: async() => false
				}}
				summaryCount={ 1 }
				summaryVisitors={ 6 }
				effectiveCampaign="post-22513"
				showMetaFooter={ false }
			/>
		);
	});
	assert.ok( container.textContent?.includes( '1 earlier link · 6 visitors' ) );
	assert.ok( ! container.textContent?.includes( 'View in Campaigns' ) );
});

test( 'CampaignPopoverActions dispatches Save changes in edit mode and Copy link in create mode', async() => {
	const dom = setupDom();
	const container = dom.window.document.getElementById( 'root' )!;
	activeRoot = createRoot( container );

	let copyCalls = 0;
	let editSaveCalls = 0;

	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverActions
				copied={ false }
				isEditing={ false }
				shareUrl={ null }
				shareLabel="Newsletter"
				isExternalInvalid={ false }
				onCopy={ () => {
					copyCalls++;
				} }
				onSaveEdit={ () => {
					editSaveCalls++;
				} }
				onSharePersist={ () => {} }
			/>
		);
	});
	await act( async() => {
		findButtonByText( container, 'Copy link' )!.click();
	});
	assert.strictEqual( copyCalls, 1 );
	assert.strictEqual( editSaveCalls, 0 );

	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverActions
				copied={ false }
				isEditing={ true }
				shareUrl={ null }
				shareLabel="Newsletter"
				isExternalInvalid={ false }
				onCopy={ () => {
					copyCalls++;
				} }
				onSaveEdit={ () => {
					editSaveCalls++;
				} }
				onSharePersist={ () => {} }
			/>
		);
	});
	await act( async() => {
		findButtonByText( container, 'Save changes' )!.click();
	});
	assert.strictEqual( copyCalls, 1 );
	assert.strictEqual( editSaveCalls, 1 );
});

test( 'formatNumber handles WordPress underscore locales without throwing RangeError', () => {
	const g = globalThis as { burst_settings?: { locale?: string } };

	g.burst_settings = { locale: 'en_US' };
	assert.strictEqual( formatNumber( 48, 1, true ), '48' );
	assert.strictEqual( formatNumber( 1500, 1, true ), '1.5K' );
	assert.strictEqual( formatNumber( 1500, 1, false ), '1,500' );

	g.burst_settings = { locale: 'nl_NL' };
	assert.ok( 0 < formatNumber( 1500, 1, false ).length );

	g.burst_settings = { locale: 'de_DE_formal' };
	assert.ok( 0 < formatNumber( 1500, 1, false ).length );

	g.burst_settings = { locale: 'invalid_locale_tag_@@' };
	assert.strictEqual( formatNumber( 42, 1, false ), '42' );
});

test( 'CampaignPopoverFooter handles empty non-toggleable state, Custom site URL, View in Campaigns callback, and deletingId disabled state', async() => {
	const dom = setupDom();
	const container = dom.window.document.getElementById( 'root' )!;
	activeRoot = createRoot( container );

	let viewCampaignsCalls = 0;

	// 1. Custom site URL (postId = 0) with zero links shows Custom site URL meta without toggle button, and invokes View in Campaigns callback.
	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverFooter
				postId={ 0 }
				linksConfig={{
					links: [],
					linksExpanded: false,
					editingLinkId: null,
					copiedRowId: null,
					deletingId: null,
					onToggleLinks: () => {},
					onEditLink: () => {},
					onCopyRow: () => {},
					onDeleteLink: async() => false
				}}
				summaryCount={ 0 }
				summaryVisitors={ 0 }
				effectiveCampaign=""
				onViewCampaigns={ () => {
					viewCampaignsCalls++;
				} }
			/>
		);
	});
	assert.ok( container.textContent?.includes( 'Custom site URL' ) );
	assert.strictEqual( container.querySelector( 'button[aria-expanded]' ), null );

	const viewBtn = findButtonByText( container, 'View in Campaigns' );
	assert.ok( viewBtn );
	await act( async() => {
		viewBtn!.click();
	});
	assert.strictEqual( viewCampaignsCalls, 1 );

	// 1b. Post URL (postId > 0) with zero links shows non-toggleable "0 earlier links · 0 visitors".
	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverFooter
				postId={ 22513 }
				linksConfig={{
					links: [],
					linksExpanded: false,
					editingLinkId: null,
					copiedRowId: null,
					deletingId: null,
					onToggleLinks: () => {},
					onEditLink: () => {},
					onCopyRow: () => {},
					onDeleteLink: async() => false
				}}
				summaryCount={ 0 }
				summaryVisitors={ 0 }
				effectiveCampaign="post-22513"
			/>
		);
	});
	assert.ok( container.textContent?.includes( '0 earlier links · 0 visitors' ) );
	assert.strictEqual( container.querySelector( 'button[aria-expanded]' ), null );

	// 2. When deletingId matches a row, clicking trash shows disabled "Deleting…" and disabled "Cancel".
	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverFooter
				postId={ 22513 }
				linksConfig={{
					links: [ SAMPLE_LINKS[0] ],
					linksExpanded: true,
					editingLinkId: null,
					copiedRowId: null,
					deletingId: SAMPLE_LINKS[0].id,
					onToggleLinks: () => {},
					onEditLink: () => {},
					onCopyRow: () => {},
					onDeleteLink: async() => false
				}}
				summaryCount={ 1 }
				summaryVisitors={ 6 }
				effectiveCampaign="post-22513"
			/>
		);
	});

	const anchorLink = container.querySelector<HTMLAnchorElement>( 'a' );
	assert.ok( anchorLink );
	assert.ok( anchorLink!.href.includes( 'utm_campaign=post-22513' ) );

	await act( async() => {
		findButtonByAriaPrefix( container, 'Delete post-22513' )!.click();
	});
	const deletingBtn = findButtonByText( container, 'Deleting…' );
	const cancelBtn = findButtonByText( container, 'Cancel' );
	assert.ok( deletingBtn?.disabled );
	assert.ok( cancelBtn?.disabled );
});

test( 'CampaignPopoverActions renders Saving…/Copied states and guards invalid/saving Share link clicks', async() => {
	const dom = setupDom();
	const container = dom.window.document.getElementById( 'root' )!;
	activeRoot = createRoot( container );

	let sharePersistCalls = 0;

	// Saving state disables button and suppresses share persistence.
	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverActions
				copied={ false }
				saving={ true }
				isEditing={ false }
				shareUrl="https://www.linkedin.com/sharing/share-offsite/"
				shareLabel="LinkedIn"
				isExternalInvalid={ false }
				onCopy={ () => {} }
				onSharePersist={ () => {
					sharePersistCalls++;
				} }
			/>
		);
	});
	const savingBtn = findButtonByText( container, 'Saving…' )!;
	assert.ok( savingBtn.disabled );
	const shareAnchor = container.querySelector<HTMLAnchorElement>( 'a' )!;
	let preventedWhileSaving = false;
	await act( async() => {
		const evt = new dom.window.MouseEvent( 'click', { bubbles: true, cancelable: true });
		evt.preventDefault = () => {
			preventedWhileSaving = true;
		};
		shareAnchor.dispatchEvent( evt );
	});
	assert.strictEqual( preventedWhileSaving, true );
	assert.strictEqual( sharePersistCalls, 0 );

	// Invalid external URL prevents navigation default but still invokes validation callback onSharePersist.
	await act( async() => {
		activeRoot!.render(
			<CampaignPopoverActions
				copied={ true }
				saving={ false }
				isEditing={ false }
				shareUrl="https://www.linkedin.com/sharing/share-offsite/"
				shareLabel="LinkedIn"
				isExternalInvalid={ true }
				onCopy={ () => {} }
				onSharePersist={ () => {
					sharePersistCalls++;
				} }
			/>
		);
	});
	assert.ok( findButtonByText( container, 'Copied' ) );
	let preventedWhileInvalid = false;
	await act( async() => {
		const evt = new dom.window.MouseEvent( 'click', { bubbles: true, cancelable: true });
		evt.preventDefault = () => {
			preventedWhileInvalid = true;
		};
		shareAnchor.dispatchEvent( evt );
	});
	assert.strictEqual( preventedWhileInvalid, true );
	assert.strictEqual( sharePersistCalls, 1 );
});
