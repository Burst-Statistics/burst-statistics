import React, { Suspense, useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { __ } from '@wordpress/i18n';
import { Link2 } from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import {
	calculateAnchoredCoords,
	type PopoverCoords,
	resolveSiteHomeBase,
	resolveSiteHomePathname,
	reuseIfUnchangedCoords
} from './popoverPosition';
import { LazyCampaignLinkPopover } from './lazyCampaignComponents';
import { CampaignLazyErrorBoundary } from './CampaignLazyErrorBoundary';

interface CampaignsCreateLinkButtonProps {
	activeCampaignFilter?: string;
	isInOverlay?: boolean;
}

/**
 * Only prefill simple single-campaign filter strings; exclude multi-value (,) or negated (!) expressions.
 *
 * @param {string} filterValue - Raw utm_campaign filter string.
 * @return {string} Prefill campaign name or empty string.
 */
function resolveSingleCampaignPrefill( filterValue: string ): string {
	const trimmed = filterValue.trim();
	if ( '' === trimmed || trimmed.includes( ',' ) || trimmed.startsWith( '!' ) ) {
		return '';
	}
	return trimmed;
}

const OVERLAY_POSITION = { mode: 'viewport' as const, cssPosition: 'fixed' as const };
const DOCUMENT_POSITION = { mode: 'document' as const, cssPosition: 'absolute' as const };

/**
 * Subscribe to viewport reposition and dismissal events while the popover is open.
 *
 * @param {boolean}                          isOpen         - Whether the popover is open.
 * @param {React.RefObject<HTMLElement|null>} buttonRef     - Trigger button ref.
 * @param {React.RefObject<HTMLElement|null>} popoverRef    - Popover container ref.
 * @param {Function}                         updatePosition - Callback to recompute coordinates.
 * @param {Function}                         onDismiss      - Callback to close the popover.
 */
function usePopoverListeners(
	isOpen: boolean,
	buttonRef: React.RefObject<HTMLElement | null>,
	popoverRef: React.RefObject<HTMLElement | null>,
	updatePosition: () => void,
	onDismiss: () => void
) {
	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		const onMouseDown = ( e: MouseEvent ) => {
			const target = e.target as HTMLElement | null;
			const inside = target && ( popoverRef.current?.contains( target ) || buttonRef.current?.contains( target ) );
			if ( target && ! inside ) {
				onDismiss();
			}
		};
		const onKeyDown = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key ) {
				e.stopPropagation();
				onDismiss();
			}
		};
		window.addEventListener( 'resize', updatePosition );
		window.addEventListener( 'scroll', updatePosition, true );

		// Register Escape capture on document (below CampaignPostPickerDropdown's window capture, ahead of SheetOverlay's document bubble).
		document.addEventListener( 'keydown', onKeyDown, true );
		document.addEventListener( 'mousedown', onMouseDown );
		return () => {
			window.removeEventListener( 'resize', updatePosition );
			window.removeEventListener( 'scroll', updatePosition, true );
			document.removeEventListener( 'keydown', onKeyDown, true );
			document.removeEventListener( 'mousedown', onMouseDown );
		};
	}, [ isOpen, buttonRef, popoverRef, updatePosition, onDismiss ]);
}

/**
 * Header CTA button on the Campaigns datatable block to open the Campaign URL Builder popover.
 *
 * @param {CampaignsCreateLinkButtonProps} props - Component props.
 * @return {JSX.Element} Create link button and portaled popover.
 */
const CampaignsCreateLinkButton: React.FC<CampaignsCreateLinkButtonProps> = ({
	activeCampaignFilter = '',
	isInOverlay = false
}) => {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ coords, setCoords ] = useState<PopoverCoords>({ top: 120, left: 400, arrowLeft: 340 });
	const buttonRef = useRef<HTMLButtonElement | null>( null );
	const popoverRef = useRef<HTMLDivElement | null>( null );
	const queryClient = useQueryClient();
	const positionConfig = isInOverlay ? OVERLAY_POSITION : DOCUMENT_POSITION;

	const updatePosition = useCallback( () => {
		const btn = buttonRef.current;
		if ( ! btn ) {
			return;
		}
		const next = calculateAnchoredCoords( btn, 'right', positionConfig.mode );
		setCoords( ( prev ) => reuseIfUnchangedCoords( prev, next ) );
	}, [ positionConfig.mode ]);

	const closePopover = useCallback( () => {
		setIsOpen( false );
	}, []);

	const handleToggle = () => {
		const nextOpen = ! isOpen;
		if ( nextOpen ) {
			updatePosition();
		}
		setIsOpen( nextOpen );
	};

	usePopoverListeners( isOpen, buttonRef, popoverRef, updatePosition, closePopover );

	const homeUrl = resolveSiteHomeBase();
	const defaultPageUrl = resolveSiteHomePathname();
	const initialCampaign = resolveSingleCampaignPrefill( activeCampaignFilter );

	return (
		<>
			<button
				ref={ buttonRef }
				type="button"
				onClick={ handleToggle }
				aria-expanded={ isOpen }
				className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-primary bg-white px-3 text-sm font-semibold text-green-800 transition-colors hover:bg-green-50 focus:outline-none focus:ring-2 focus:ring-primary/40"
			>
				<Link2 size={ 14 } />
				<span>{ __( 'Create link', 'burst-statistics' ) }</span>
			</button>

			{ isOpen && 'undefined' !== typeof document && createPortal(
				<div
					ref={ popoverRef }
					className="burst"
					style={{
						position: positionConfig.cssPosition,
						top: `${ coords.top }px`,
						left: `${ coords.left }px`,
						zIndex: 150000,
						margin: 0
					}}
				>
					<div className="font-sans text-text-black">
						<CampaignLazyErrorBoundary fallback={ null }>
							<Suspense fallback={ null }>
								<LazyCampaignLinkPopover
									postId={ 0 }
									postSlug=""
									postTitle=""
									permalink={ homeUrl }
									pageUrl={ defaultPageUrl }
									initialCampaign={ initialCampaign }
									allowPostSelect={ true }
									arrowOffsetLeft={ coords.arrowLeft }
									constrainHeight={ isInOverlay }
									maxHeight={ coords.maxHeight }
									showFooter={ false }
									onSaved={ () => {
										void queryClient.invalidateQueries({ queryKey: [ 'campaigns' ] });
									} }
									onDeleted={ () => {
										void queryClient.invalidateQueries({ queryKey: [ 'campaigns' ] });
									} }
									onClose={ closePopover }
								/>
							</Suspense>
						</CampaignLazyErrorBoundary>
					</div>
				</div>,
				document.body
			) }
		</>
	);
};

export default CampaignsCreateLinkButton;
