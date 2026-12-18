export interface PopoverCoords {
	top: number;
	left: number;
	arrowLeft: number;
	maxHeight?: number;
}

export type PopoverPositionMode = 'document' | 'viewport';

export const POPOVER_WIDTH = 400;
const VIEWPORT_PADDING = 12;
const TRIGGER_GAP = 10;

// Smallest left offset of the caret inside the popover, and half the caret's width.
const ARROW_MIN_LEFT = 20;
const ARROW_HALF_WIDTH = 7;

/**
 * Trim leading '/' characters in linear time without regex backtracking.
 *
 * @param {string} value - Input string.
 * @return {string} Trimmed string.
 */
export function trimLeadingSlashes( value: string ): string {
	let start = 0;
	while ( start < value.length && '/' === value[ start ]) {
		start++;
	}
	return value.slice( start );
}

/**
 * Trim trailing '/' characters in linear time without regex backtracking.
 *
 * @param {string} value - Input string.
 * @return {string} Trimmed string.
 */
export function trimTrailingSlashes( value: string ): string {
	let end = value.length;
	while ( 0 < end && '/' === value[ end - 1 ]) {
		end--;
	}
	return value.slice( 0, end );
}

/**
 * Resolve normalized site home base URL with trailing slash.
 *
 * @return {string} Base site URL ending with '/'.
 */
export function resolveSiteHomeBase(): string {
	const raw = ( 'undefined' !== typeof window && window.burst_settings?.home_url ) ||
		( 'undefined' !== typeof window ? window.location.origin : '' );
	return `${ trimTrailingSlashes( String( raw ) ) }/`;
}

/**
 * Resolve normalized root pathname from home URL (preserves subdirectory installs).
 *
 * @return {string} Normalized pathname (e.g. '/' or '/blog/').
 */
export function resolveSiteHomePathname(): string {
	try {
		return new URL( resolveSiteHomeBase() ).pathname || '/';
	} catch {
		return '/';
	}
}

/**
 * Resolve offset of a positioned containing block element when body/html is non-static.
 *
 * @param {HTMLElement} el - Candidate body or documentElement node.
 * @return {{ top: number; left: number }|null} Origin offset or null when element is static.
 */
function readPositionedOrigin( el: HTMLElement ): { top: number; left: number } | null {
	if ( 'static' === window.getComputedStyle( el ).position ) {
		return null;
	}
	const rect = el.getBoundingClientRect();
	return {
		top: rect.top + el.clientTop,
		left: rect.left + el.clientLeft
	};
}

/**
 * Read current viewport dimensions safely outside SSR contexts.
 *
 * @return {{ width: number; height: number }|null} Viewport dimensions or null when DOM is unavailable.
 */
function getViewportSize(): { width: number; height: number } | null {
	if ( 'undefined' === typeof window || 'undefined' === typeof document ) {
		return null;
	}
	return {
		width: document.documentElement.clientWidth || window.innerWidth,
		height: document.documentElement.clientHeight || window.innerHeight
	};
}

/**
 * Compute horizontal caret offset clamped inside the dialog bounds.
 *
 * @param {DOMRect} rect          - Trigger bounding rect.
 * @param {number}  clampedLeft   - Clamped popover left in viewport pixels.
 * @param {number}  viewportWidth - Viewport width in pixels.
 * @return {number} Rounded caret offset in pixels.
 */
function computeArrowLeft( rect: DOMRect, clampedLeft: number, viewportWidth: number ): number {
	const triggerCenter = rect.left + rect.width / 2;
	const effectiveWidth = Math.max( 60, Math.min( POPOVER_WIDTH, viewportWidth - VIEWPORT_PADDING * 2 ) );
	return Math.round( Math.min( Math.max( ARROW_MIN_LEFT, triggerCenter - clampedLeft - ARROW_HALF_WIDTH ), Math.max( ARROW_MIN_LEFT, effectiveWidth - 34 ) ) );
}

/**
 * Resolve available height inside the viewport below a fixed-position top offset.
 *
 * @param {number} top            - Fixed viewport top offset in pixels.
 * @param {number} [heightOverride] - Pre-read viewport height to avoid extra layout reads.
 * @return {number|undefined} Maximum dialog height in pixels, or undefined outside a browser DOM.
 */
export function resolveViewportMaxHeight( top: number, heightOverride?: number ): number | undefined {
	const viewportHeight = heightOverride ?? getViewportSize()?.height;
	if ( ! viewportHeight || 0 >= viewportHeight ) {
		return undefined;
	}
	return Math.max( 180, Math.floor( viewportHeight - top - VIEWPORT_PADDING ) );
}

/**
 * Resolve origin of the containing block used by `position: absolute` children of `document.body`.
 *
 * @return {{ top: number; left: number }} Document origin offset in viewport coordinates.
 */
function resolveDocumentOrigin(): { top: number; left: number } {
	return readPositionedOrigin( document.body ) ??
		readPositionedOrigin( document.documentElement ) ?? {
			top: -window.scrollY,
			left: -window.scrollX
		};
}

/**
 * Return existing coordinates object if pixel values match, preventing needless re-renders on scroll.
 *
 * @param {PopoverCoords} prev - Previous coordinates.
 * @param {PopoverCoords} next - Newly computed coordinates.
 * @return {PopoverCoords} Reused or updated coordinates.
 */
export function reuseIfUnchangedCoords( prev: PopoverCoords, next: PopoverCoords ): PopoverCoords {
	const samePos = prev.top === next.top && prev.left === next.left;
	if ( samePos && prev.arrowLeft === next.arrowLeft && prev.maxHeight === next.maxHeight ) {
		return prev;
	}
	return next;
}

/**
 * Resolve the popover's unclamped left edge for an anchor alignment.
 *
 * @param {DOMRect}                    rect  - Trigger bounding rect.
 * @param {'left'|'right'|'center'}   align - Horizontal anchor relative to the trigger.
 * @return {number} Left edge in viewport pixels, before clamping.
 */
function resolveDesiredLeft( rect: DOMRect, align: 'left' | 'right' | 'center' ): number {
	if ( 'right' === align ) {
		return rect.right - POPOVER_WIDTH + 16;
	}
	if ( 'center' === align ) {
		return rect.left + rect.width / 2 - ARROW_MIN_LEFT - ARROW_HALF_WIDTH;
	}
	return rect.left;
}

/**
 * Calculate coordinates strictly anchored directly underneath a trigger element.
 * Keeps the dialog attached under its trigger button rather than sliding over it;
 * in `document` mode, extends normal document flow so users scroll the viewport to view long popovers.
 *
 * @param {HTMLElement}         el    - Trigger button element.
 * @param {'left'|'right'|'center'} align - Horizontal anchor edge relative to trigger; `'center'` opens rightwards with the caret on the trigger's centre, for triggers narrower than the caret's minimum offset.
 * @param {PopoverPositionMode} mode  - `'document'` for `position: absolute` (body-scrolled pages) or `'viewport'` for `position: fixed`.
 * @return {PopoverCoords} Rounded screen or document coordinates, caret offset, and optional viewport height cap.
 */
export function calculateAnchoredCoords(
	el: HTMLElement,
	align: 'left' | 'right' | 'center' = 'left',
	mode: PopoverPositionMode = 'document'
): PopoverCoords {
	const viewport = getViewportSize();
	if ( ! viewport ) {
		return {
			top: VIEWPORT_PADDING,
			left: VIEWPORT_PADDING,
			arrowLeft: ARROW_MIN_LEFT
		};
	}

	const rect = el.getBoundingClientRect();
	const desiredLeft = resolveDesiredLeft( rect, align );
	const maxLeft = Math.max( VIEWPORT_PADDING, viewport.width - POPOVER_WIDTH - VIEWPORT_PADDING );
	const clampedViewportLeft = Math.min( Math.max( VIEWPORT_PADDING, desiredLeft ), maxLeft );
	const arrowLeft = computeArrowLeft( rect, clampedViewportLeft, viewport.width );

	if ( 'viewport' === mode ) {
		const top = Math.round( Math.max( VIEWPORT_PADDING, rect.bottom + TRIGGER_GAP ) );
		return {
			top,
			left: Math.round( clampedViewportLeft ),
			arrowLeft,
			maxHeight: resolveViewportMaxHeight( top, viewport.height )
		};
	}

	const origin = resolveDocumentOrigin();
	return {
		top: Math.round( Math.max( VIEWPORT_PADDING, rect.bottom - origin.top + TRIGGER_GAP ) ),
		left: Math.round( clampedViewportLeft - origin.left ),
		arrowLeft
	};
}
