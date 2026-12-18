import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import getPortalContainer from '@/utils/getPortalContainer';

/** Corner radius of a Block (rounded-xl), so the cutout matches its shape. */
const BLOCK_RADIUS = 12;

interface SpotlightRect {
	x: number;
	y: number;
	width: number;
	height: number;
	viewportWidth: number;
	viewportHeight: number;
}

/**
 * Follow the element's position in the viewport through scrolling and resizing.
 *
 * @param element The element to follow.
 * @return Its rect and the viewport size, or null before the first measurement.
 */
const useViewportRect = ( element: HTMLElement ): SpotlightRect | null => {
	const [ rect, setRect ] = useState<SpotlightRect | null>( null );

	useEffect( () => {
		let frame = 0;
		const measure = () => {
			cancelAnimationFrame( frame );
			frame = requestAnimationFrame( () => {
				const { x, y, width, height } = element.getBoundingClientRect();
				setRect({ x, y, width, height, viewportWidth: window.innerWidth, viewportHeight: window.innerHeight });
			});
		};

		measure();
		const resizeObserver = new ResizeObserver( measure );
		resizeObserver.observe( element );
		window.addEventListener( 'scroll', measure, true );
		window.addEventListener( 'resize', measure );

		return () => {
			cancelAnimationFrame( frame );
			resizeObserver.disconnect();
			window.removeEventListener( 'scroll', measure, true );
			window.removeEventListener( 'resize', measure );
		};
	}, [ element ]);

	return rect;
};

/**
 * The viewport with a rounded hole where the block is, for an even-odd clip path.
 *
 * @param rect The block rect and viewport size.
 * @return The SVG path data.
 */
const getCutoutPath = ({ x, y, width, height, viewportWidth, viewportHeight }: SpotlightRect ): string => {
	const r = Math.min( BLOCK_RADIUS, width / 2, height / 2 );
	const right = x + width;
	const bottom = y + height;

	return `M0 0H${ viewportWidth }V${ viewportHeight }H0Z` +
		`M${ x + r } ${ y }H${ right - r }A${ r } ${ r } 0 0 1 ${ right } ${ y + r }` +
		`V${ bottom - r }A${ r } ${ r } 0 0 1 ${ right - r } ${ bottom }` +
		`H${ x + r }A${ r } ${ r } 0 0 1 ${ x } ${ bottom - r }` +
		`V${ y + r }A${ r } ${ r } 0 0 1 ${ x + r } ${ y }Z`;
};

interface BlockSpotlightProps {

	/** The block that stays visible. */
	anchor: HTMLElement;
}

/**
 * Dims the page like the modal backdrop, except the block the feedback is
 * about. The block stays usable through the cutout, so chart tooltips still
 * work; clicks on the dimmed area do nothing.
 *
 * @param {BlockSpotlightProps} props - Component props.
 * @return {JSX.Element|null} The backdrop, or null before the block is measured.
 */
const BlockSpotlight = ({ anchor }: BlockSpotlightProps ) => {
	const rect = useViewportRect( anchor );
	const container = getPortalContainer();

	if ( ! rect || ! container ) {
		return null;
	}

	// Below the panel (z-modal), above the WordPress admin bar.
	return createPortal(
		<div
			aria-hidden="true"
			className="fixed inset-0 z-overlay bg-black/50"
			style={ { clipPath: `path(evenodd, '${ getCutoutPath( rect ) }')` } }
		/>,
		container
	);
};

export default BlockSpotlight;
