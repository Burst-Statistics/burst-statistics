import { useEffect, useRef } from 'react';

interface RaysProps {

	/** Whether the card behind has a dark background. */
	dark: boolean;

	/** Centre of the rays, in % of the screen. */
	at: [ number, number ];
}

const SIZE = 1200;

/**
 * Draws a sunburst once onto a canvas. It is then only moved and turned; a
 * CSS gradient this size would be painted again on every frame.
 *
 * @param canvas The canvas.
 * @param dark   Whether to draw for a dark background.
 */
// fallow-ignore-next-line complexity
const paint = ( canvas: HTMLCanvasElement, dark: boolean ): void => {
	const context = canvas.getContext( '2d' );
	if ( ! context ) {
		return;
	}
	const half = SIZE / 2;
	canvas.width = SIZE;
	canvas.height = SIZE;
	context.clearRect( 0, 0, SIZE, SIZE );
	context.globalCompositeOperation = 'source-over';
	context.fillStyle = dark ? 'rgba(244, 241, 230, .085)' : 'rgba(16, 36, 26, .07)';
	for ( let angle = 0; 360 > angle; angle += 12 ) {
		context.beginPath();
		context.moveTo( half, half );
		context.arc( half, half, half, ( angle * Math.PI ) / 180, ( ( angle + 3 ) * Math.PI ) / 180 );
		context.closePath();
		context.fill();
	}
	context.globalCompositeOperation = 'destination-in';
	const fade = context.createRadialGradient( half, half, 0, half, half, half );
	fade.addColorStop( 0, 'rgba(0, 0, 0, 1)' );
	fade.addColorStop( 0.36, 'rgba(0, 0, 0, .55)' );
	fade.addColorStop( 1, 'rgba(0, 0, 0, 0)' );
	context.fillStyle = fade;
	context.fillRect( 0, 0, SIZE, SIZE );
	context.globalCompositeOperation = 'destination-over';
	const glow = context.createRadialGradient( half, half, 0, half, half, half );
	glow.addColorStop( 0, dark ? 'rgba(126, 224, 148, .2)' : 'rgba(255, 255, 255, .5)' );
	glow.addColorStop( 0.5, dark ? 'rgba(126, 224, 148, .06)' : 'rgba(255, 255, 255, .16)' );
	glow.addColorStop( 1, 'rgba(255, 255, 255, 0)' );
	context.fillStyle = glow;
	context.fillRect( 0, 0, SIZE, SIZE );
};

/**
 * Slowly turning rays behind the cards, moved to each card's own spot.
 */
const Rays = ({ dark, at }: RaysProps ) => {
	const canvasRef = useRef<HTMLCanvasElement>( null );

	useEffect( () => {
		if ( canvasRef.current ) {
			paint( canvasRef.current, dark );
		}
	}, [ dark ]);

	return (
		<div className="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
			<div
				className="absolute size-[160vmax] -translate-1/2 transition-[left,top] duration-[1600ms] ease-yir-io motion-reduce:transition-none"
				style={{ left: `${at[0]}%`, top: `${at[1]}%` }}
			>
				<div className="size-full animate-yir-spin motion-reduce:animate-none">
					<canvas ref={canvasRef} className="size-full animate-yir-bloom motion-reduce:animate-none" />
				</div>
			</div>
		</div>
	);
};

export default Rays;
