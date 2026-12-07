import { useCallback, useEffect, useState } from 'react';
import {
	calculateAnchoredCoords,
	POPOVER_WIDTH,
	resolveViewportMaxHeight,
	type PopoverCoords
} from '@/components/CampaignBuilder/popoverPosition';

/**
 * Compute anchored position beneath the toolbar button (or safe right edge fallback).
 *
 * @param {HTMLButtonElement|null} btn - Toolbar trigger element.
 * @return {PopoverCoords} Viewport coordinates.
 */
function resolveToolbarPopoverPosition( btn: HTMLButtonElement | null ): PopoverCoords {
	if ( ! btn ) {
		const viewportWidth = document.documentElement.clientWidth || window.innerWidth;
		const left = Math.max( 12, viewportWidth - POPOVER_WIDTH - 24 );
		const effectiveWidth = Math.max( 60, Math.min( POPOVER_WIDTH, viewportWidth - 24 ) );
		const arrowLeft = Math.min( 320, Math.max( 20, effectiveWidth - 34 ) );
		return {
			top: 72,
			left,
			arrowLeft,
			maxHeight: resolveViewportMaxHeight( 72 )
		};
	}
	return calculateAnchoredCoords( btn, 'right', 'viewport' );
}

/**
 * Check whether click target is contained inside any provided element ref.
 *
 * @param {HTMLElement}             target - Clicked DOM node.
 * @param {Array<HTMLElement|null>} nodes  - Candidate container nodes.
 * @return {boolean} True when target sits inside a container.
 */
function isClickInsideNodes( target: HTMLElement, nodes: Array<HTMLElement | null> ): boolean {
	return nodes.some( ( node ) => node && node.contains( target ) );
}

/**
 * Determine whether a click target belongs to an open editor popover or its triggers.
 *
 * @param {HTMLElement|null}       target  - Click target.
 * @param {HTMLDivElement|null}    popover - Popover container node.
 * @param {HTMLButtonElement|null} button  - Toolbar button node.
 * @return {boolean} True when popover should stay open.
 */
function shouldKeepPopoverOpen(
	target: HTMLElement | null,
	popover: HTMLDivElement | null,
	button: HTMLButtonElement | null
): boolean {
	if ( ! target ) {
		return true;
	}
	if ( isClickInsideNodes( target, [ popover, button ]) ) {
		return true;
	}
	return Boolean( target.closest( '.burst-editor-new-campaign-btn' ) );
}

/**
 * Manage editor popover coordinates, resize clamping, Escape, and outside-click dismissal listeners.
 *
 * @param {React.RefObject<HTMLButtonElement>} toolbarBtnRef  - Toolbar button ref.
 * @param {React.RefObject<HTMLDivElement>}    popoverWrapRef - Popover wrapper ref.
 * @return {{ isOpen: boolean; coords: PopoverCoords; openPopover: () => void; togglePopover: () => void; closePopover: () => void }} Popover controller.
 */
export function useEditorCampaignPopover(
	toolbarBtnRef: React.RefObject<HTMLButtonElement>,
	popoverWrapRef: React.RefObject<HTMLDivElement>
) {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ coords, setCoords ] = useState<PopoverCoords>({ top: 72, left: 582, arrowLeft: 375 });

	const reposition = useCallback( () => {
		setCoords( resolveToolbarPopoverPosition( toolbarBtnRef.current ) );
	}, [ toolbarBtnRef ]);

	const openPopover = useCallback( () => {
		reposition();
		setIsOpen( true );
	}, [ reposition ]);

	const togglePopover = useCallback( () => {
		if ( isOpen ) {
			setIsOpen( false );
			return;
		}
		reposition();
		setIsOpen( true );
	}, [ isOpen, reposition ]);

	const closePopover = useCallback( () => {
		setIsOpen( false );
	}, []);

	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}

		reposition();

		const onResize = () => reposition();
		const onKeyDown = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key ) {
				setIsOpen( false );
			}
		};

		const onPointerDown = ( e: PointerEvent ) => {
			const target = e.target as HTMLElement | null;
			if ( ! shouldKeepPopoverOpen( target, popoverWrapRef.current, toolbarBtnRef.current ) ) {
				setIsOpen( false );
			}
		};

		window.addEventListener( 'resize', onResize );
		window.addEventListener( 'keydown', onKeyDown );
		document.addEventListener( 'pointerdown', onPointerDown );

		return () => {
			window.removeEventListener( 'resize', onResize );
			window.removeEventListener( 'keydown', onKeyDown );
			document.removeEventListener( 'pointerdown', onPointerDown );
		};
	}, [ isOpen, reposition, toolbarBtnRef, popoverWrapRef ]);

	return {
		isOpen,
		coords,
		openPopover,
		togglePopover,
		closePopover
	};
}
