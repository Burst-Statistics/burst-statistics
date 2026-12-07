// Must stay the first import: translations have to be registered before other modules run __() at load time.
import './utils/loadChunkTranslations';
import React, { Suspense, useCallback, useEffect, useRef, useState } from 'react';
import { createRoot } from '@wordpress/element';
import { _n, sprintf } from '@wordpress/i18n';
import type {
	DeleteCampaignLinkResponse,
	SaveCampaignLinkResponse
} from '@/components/CampaignBuilder/useCampaignLinks';
import {
	calculateAnchoredCoords,
	reuseIfUnchangedCoords,
	type PopoverCoords
} from '@/components/CampaignBuilder/popoverPosition';
import {
	LazyCampaignLinkPopover,
	LazyCampaignLinksUpsellCard
} from '@/components/CampaignBuilder/lazyCampaignComponents';
import { CampaignLazyErrorBoundary } from '@/components/CampaignBuilder/CampaignLazyErrorBoundary';

interface TriggerTarget {
	postId: number;
	postSlug: string;
	postTitle: string;
	permalink: string;
	pageUrl: string;
	linksCount: number;
	anchorEl: HTMLElement;
}

const DATASET_FIELDS = [
	'postSlug',
	'postTitle',
	'permalink',
	'pageUrl',
	'linksCount'
] as const;

/**
 * Copy dataset metadata from a post row trigger onto a newly created badge element.
 *
 * @param {HTMLButtonElement} badge      - New badge element.
 * @param {HTMLElement}       rowTrigger - Source trigger element on the same row.
 */
function copyTriggerDataset( badge: HTMLButtonElement, rowTrigger: HTMLElement ): void {
	DATASET_FIELDS.forEach( ( field ) => {
		badge.dataset[field] = rowTrigger.dataset[field] || '';
	});
}

/**
 * Ensure the Pageviews column "N links" pill exists for the target post row.
 *
 * @param {number} postId - Target post ID.
 * @return {HTMLButtonElement|null} Existing or newly appended badge element.
 */
function ensurePostBadgeElement( postId: number ): HTMLButtonElement | null {
	const existing = document.querySelector<HTMLButtonElement>( `.burst-posts-links-pill[data-post-id="${ postId }"]` );
	if ( existing ) {
		return existing;
	}

	const row = document.getElementById( `post-${ postId }` );
	const cell = row?.querySelector<HTMLElement>( 'td.column-pageviews' );
	const rowTrigger = row?.querySelector<HTMLElement>( '.burst-campaign-link-trigger' );
	if ( ! cell || ! rowTrigger ) {
		return null;
	}

	const badge = document.createElement( 'button' );
	badge.type = 'button';
	badge.className = 'burst-posts-links-pill burst-campaign-link-trigger';
	badge.dataset.postId = String( postId );
	copyTriggerDataset( badge, rowTrigger );
	badge.setAttribute( 'aria-expanded', 'false' );
	badge.innerHTML =
		'<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg><span></span>';
	cell.appendChild( badge );
	return badge;
}

/**
 * Update the Pageviews column "N links" pill and data attributes in the WP list table
 * immediately after a link is saved.
 *
 * @param {number} postId - Target post ID.
 * @param {number} count  - Updated saved link count.
 */
function syncPostRowBadge( postId: number, count: number ): void {
	const triggers = document.querySelectorAll<HTMLElement>( `.burst-campaign-link-trigger[data-post-id="${ postId }"]` );
	triggers.forEach( ( trigger ) => {
		trigger.dataset.linksCount = String( count );
	});

	if ( 0 >= count ) {
		document.querySelector( `.burst-posts-links-pill[data-post-id="${ postId }"]` )?.remove();
		return;
	}

	const badge = ensurePostBadgeElement( postId );
	if ( badge ) {
		badge.dataset.linksCount = String( count );
	}
	const textNode = badge?.querySelector( 'span' );
	if ( textNode ) {
		textNode.textContent = sprintf(

			/* translators: %d is the number of campaign links created for this post. */
			_n( '%d link', '%d links', count, 'burst-statistics' ),
			count
		);
	}
}

/**
 * Read a string dataset attribute safely without nullish/OR branching per field.
 *
 * @param {DOMStringMap} dataset - Element dataset map.
 * @param {string}       key     - Dataset property key.
 * @return {string} Attribute string or empty string.
 */
function readDatasetAttr( dataset: DOMStringMap, key: string ): string {
	const value = dataset[key];
	return value ? value : '';
}

/**
 * Build target metadata from a clicked trigger element.
 *
 * @param {HTMLElement} trigger - Clicked trigger element.
 * @param {number}      postId  - Parsed post ID.
 * @return {TriggerTarget} Target state object.
 */
function buildTriggerTarget( trigger: HTMLElement, postId: number ): TriggerTarget {
	const ds = trigger.dataset;
	return {
		postId,
		postSlug: readDatasetAttr( ds, 'postSlug' ),
		postTitle: readDatasetAttr( ds, 'postTitle' ),
		permalink: readDatasetAttr( ds, 'permalink' ),
		pageUrl: readDatasetAttr( ds, 'pageUrl' ),
		linksCount: Number( readDatasetAttr( ds, 'linksCount' ) ),
		anchorEl: trigger
	};
}

/**
 * Update aria-expanded on an optional trigger button outside React render/updater paths.
 *
 * @param {HTMLElement|undefined} el       - Trigger element.
 * @param {boolean}                 expanded - Expanded state.
 */
function setTriggerExpanded( el: HTMLElement | undefined, expanded: boolean ): void {
	if ( ! el ) {
		return;
	}
	el.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
	const rowActions = el.closest( '.row-actions' );
	if ( rowActions ) {
		rowActions.classList.toggle( 'burst-row-actions-open', expanded );
	}
}

function isClickOutsideWrapper( targetEl: HTMLElement, wrapperEl: HTMLDivElement | null ): boolean {
	return targetEl.isConnected && Boolean( wrapperEl ) && ! wrapperEl!.contains( targetEl );
}

function resolveConnectedRowAction( postId: number ): HTMLElement | null {
	return document.querySelector<HTMLElement>( `.burst-campaign-row-action[data-post-id="${ postId }"]` );
}

/**
 * Root manager mounted on WP Posts list tables to display the Campaign link popover.
 *
 * @return {JSX.Element|null} Popover portal contents.
 */
const PostsCampaignOverlay: React.FC = () => {
	const [ active, setActive ] = useState<TriggerTarget | null>( null );
	const [ coords, setCoords ] = useState<PopoverCoords>({ top: 0, left: 0, arrowLeft: 44 });
	const wrapperRef = useRef<HTMLDivElement | null>( null );
	const activeRef = useRef<TriggerTarget | null>( null );
	const isLicensed = Boolean( window.burst_settings?.campaign_builder_enabled );

	const closePopover = useCallback( () => {
		setTriggerExpanded( activeRef.current?.anchorEl, false );
		activeRef.current = null;
		setActive( null );
	}, []);

	const updateAnchoredCoords = useCallback( ( trigger: HTMLElement ) => {
		const rect = trigger.getBoundingClientRect();
		if ( -5000 > rect.right || 50000 < rect.left ) {
			return;
		}
		const next = calculateAnchoredCoords( trigger, 'left', 'document' );
		setCoords( ( prev ) => reuseIfUnchangedCoords( prev, next ) );
	}, []);

	const openForTrigger = useCallback( ( trigger: HTMLElement, clickedId: number, prev: TriggerTarget | null ) => {
		setTriggerExpanded( prev ? prev.anchorEl : undefined, false );
		setTriggerExpanded( trigger, true );
		updateAnchoredCoords( trigger );
		const nextTarget = buildTriggerTarget( trigger, clickedId );
		activeRef.current = nextTarget;
		setActive( nextTarget );
	}, [ updateAnchoredCoords ]);

	const handleTriggerClick = useCallback( ( trigger: HTMLElement, event: MouseEvent ) => {
		event.preventDefault();
		event.stopPropagation();

		const clickedId = Number( trigger.dataset.postId );
		if ( 0 >= clickedId || Number.isNaN( clickedId ) ) {
			return;
		}

		const prev = activeRef.current;
		if ( prev && prev.anchorEl === trigger ) {
			closePopover();
			return;
		}

		openForTrigger( trigger, clickedId, prev );
	}, [ closePopover, openForTrigger ]);

	useEffect( () => {
		const onDocumentClick = ( event: MouseEvent ) => {
			const targetEl = event.target as HTMLElement | null;
			if ( ! targetEl ) {
				return;
			}

			const trigger = targetEl.closest<HTMLElement>( '.burst-campaign-link-trigger' );
			if ( trigger ) {
				handleTriggerClick( trigger, event );
				return;
			}

			if ( isClickOutsideWrapper( targetEl, wrapperRef.current ) ) {
				closePopover();
			}
		};

		const onReposition = () => {
			const current = activeRef.current;
			if ( ! current ) {
				return;
			}
			const rect = current.anchorEl.getBoundingClientRect();
			if ( ! current.anchorEl.isConnected || ( 0 === rect.width && 0 === rect.height ) ) {
				closePopover();
				return;
			}
			updateAnchoredCoords( current.anchorEl );
		};

		const onKeyDown = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key && activeRef.current ) {
				closePopover();
			}
		};

		document.addEventListener( 'click', onDocumentClick );
		window.addEventListener( 'resize', onReposition );
		window.addEventListener( 'scroll', onReposition, true );
		window.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'click', onDocumentClick );
			window.removeEventListener( 'resize', onReposition );
			window.removeEventListener( 'scroll', onReposition, true );
			window.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ closePopover, handleTriggerClick, updateAnchoredCoords ]);

	if ( ! active ) {
		return null;
	}

	const reanchorDetachedTrigger = () => {
		const current = activeRef.current;
		const fallbackTrigger = current && ! current.anchorEl.isConnected ?
			resolveConnectedRowAction( active.postId ) :
			null;
		if ( ! current || ! fallbackTrigger ) {
			return;
		}
		setTriggerExpanded( current.anchorEl, false );
		setTriggerExpanded( fallbackTrigger, true );
		const updated = { ...current, anchorEl: fallbackTrigger };
		activeRef.current = updated;
		setActive( updated );
		updateAnchoredCoords( fallbackTrigger );
	};

	const handleLinksCountChanged = ( response: SaveCampaignLinkResponse | DeleteCampaignLinkResponse ) => {
		if ( 'number' !== typeof response?.total_count || 0 > response.total_count ) {
			return;
		}
		syncPostRowBadge( active.postId, response.total_count );
		reanchorDetachedTrigger();
	};

	return (
		<div
			ref={ wrapperRef }
			className="burst burst-campaign-popover-portal"
			style={{
				position: 'absolute',
				top: `${ coords.top }px`,
				left: `${ coords.left }px`,
				zIndex: 100050,
				margin: 0
			}}
		>
			<div className="font-sans text-text-black">
				<CampaignLazyErrorBoundary fallback={ null }>
					<Suspense fallback={ null }>
						{ isLicensed ? (
							<LazyCampaignLinkPopover
								key={ active.postId }
								postId={ active.postId }
								postSlug={ active.postSlug }
								postTitle={ active.postTitle }
								permalink={ active.permalink }
								pageUrl={ active.pageUrl }
								initialLinksCount={ active.linksCount }
								arrowOffsetLeft={ coords.arrowLeft }
								onSaved={ handleLinksCountChanged }
								onDeleted={ handleLinksCountChanged }
								onClose={ closePopover }
							/>
						) : (
							<LazyCampaignLinksUpsellCard onClose={ closePopover } />
						) }
					</Suspense>
				</CampaignLazyErrorBoundary>
			</div>
		</div>
	);
};

const mountOverlay = () => {
	const existing = document.getElementById( 'burst-campaign-posts-root' );
	if ( existing ) {
		return;
	}

	const container = document.createElement( 'div' );
	container.id = 'burst-campaign-posts-root';
	document.body.appendChild( container );
	createRoot( container ).render( <PostsCampaignOverlay /> );
};

if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', mountOverlay );
} else {
	mountOverlay();
}
