import { __, sprintf } from '@wordpress/i18n';
import { shareTiles } from './shareTiles';
import type { YirStory } from './types';

const WIDTH = 1080;
const HEIGHT = 1350;
const MARGIN = 80;

const font = ( weight: number, size: number ): string =>
	`${weight} ${size}px Inter, system-ui, -apple-system, "Segoe UI", sans-serif`;

/**
 * Shrinks the font until the text fits the width.
 *
 * @param context  The canvas context.
 * @param text     The text.
 * @param weight   Font weight.
 * @param size     Largest font size.
 * @param maxWidth Width the text must fit in.
 */
const fitText = ( context: CanvasRenderingContext2D, text: string, weight: number, size: number, maxWidth: number ): void => {
	let current = size;
	context.font = font( weight, current );
	while ( context.measureText( text ).width > maxWidth && 18 < current ) {
		current -= 2;
		context.font = font( weight, current );
	}
};

/**
 * Splits text into at most three lines that fit the width, ending in an
 * ellipsis when it was cut.
 *
 * @param context  The canvas context, with the font set.
 * @param text     The text.
 * @param maxWidth Width each line must fit in.
 */
const wrapText = ( context: CanvasRenderingContext2D, text: string, maxWidth: number ): string[] => {
	const lines = [ '' ];
	text.split( ' ' ).forEach( ( word ) => {
		const next = `${lines[lines.length - 1]} ${word}`.trim();
		if ( context.measureText( next ).width > maxWidth && lines[lines.length - 1]) {
			lines.push( word );
		} else {
			lines[lines.length - 1] = next;
		}
	});
	return 3 < lines.length ? [ ...lines.slice( 0, 2 ), `${lines[2]}…` ] : lines;
};

/**
 * Draws the image to post: the year, the site and six highlights. Drawn on a
 * canvas, so names show as plain text whatever they contain.
 *
 * @param story The ready story.
 * @return The canvas, 1080 by 1350.
 */
export function drawShareCard( story: YirStory ): HTMLCanvasElement {
	const canvas = document.createElement( 'canvas' );
	canvas.width = WIDTH;
	canvas.height = HEIGHT;
	const context = canvas.getContext( '2d' );
	if ( ! context ) {
		return canvas;
	}

	const background = context.createLinearGradient( 0, 0, WIDTH, HEIGHT );
	background.addColorStop( 0, '#23803a' );
	background.addColorStop( 1, '#0d2b1a' );
	context.fillStyle = background;
	context.fillRect( 0, 0, WIDTH, HEIGHT );

	context.save();
	context.translate( WIDTH * 0.82, HEIGHT * 0.16 );
	context.fillStyle = 'rgba(255, 255, 255, .06)';
	for ( let angle = 0; 360 > angle; angle += 12 ) {
		context.beginPath();
		context.moveTo( 0, 0 );
		context.arc( 0, 0, 1700, ( angle * Math.PI ) / 180, ( ( angle + 3 ) * Math.PI ) / 180 );
		context.closePath();
		context.fill();
	}
	context.restore();

	context.textBaseline = 'alphabetic';
	context.fillStyle = '#f6c443';
	const site = story.site.toUpperCase();
	fitText( context, site, 800, 30, WIDTH - MARGIN * 2 );
	context.fillText( site, MARGIN, 130 );
	context.fillStyle = '#ffffff';
	context.font = font( 800, 230 );
	context.fillText( String( story.year ), MARGIN - 10, 350 );
	context.font = font( 700, 44 );
	context.fillText( __( 'counted with Burst Statistics', 'burst-statistics' ), MARGIN, 420 );

	const tileWidth = ( WIDTH - MARGIN * 2 - 30 ) / 2;
	const tileHeight = 230;
	shareTiles( story.sections ).forEach( ( tile, index ) => {
		const x = MARGIN + ( index % 2 ) * ( tileWidth + 30 );
		const y = 500 + Math.floor( index / 2 ) * ( tileHeight + 30 );
		context.fillStyle = 'rgba(255, 255, 255, .09)';
		context.beginPath();
		context.roundRect( x, y, tileWidth, tileHeight, 28 );
		context.fill();
		context.fillStyle = '#f6c443';
		context.font = font( 800, 24 );
		context.fillText( tile.label.toUpperCase(), x + 34, y + 62 );
		context.fillStyle = '#ffffff';
		if ( ! tile.isText ) {
			fitText( context, tile.value, 800, 92, tileWidth - 68 );
			context.fillText( tile.value, x + 34, y + 172 );
			return;
		}
		context.font = font( 800, 38 );
		wrapText( context, tile.value, tileWidth - 68 ).forEach( ( line, row ) => context.fillText( line, x + 34, y + 112 + row * 44 ) );
	});

	context.fillStyle = 'rgba(255, 255, 255, .7)';
	context.font = font( 600, 26 );
	context.fillText( __( 'Privacy-friendly analytics, stored in our own WordPress database.', 'burst-statistics' ), MARGIN, HEIGHT - 70 );
	return canvas;
}

/**
 * Downloads the share image as a PNG.
 *
 * @param story The ready story.
 */
export function downloadShareCard( story: YirStory ): void {
	drawShareCard( story ).toBlob( ( blob ) => {
		if ( ! blob ) {
			return;
		}
		const link = document.createElement( 'a' );
		link.href = URL.createObjectURL( blob );

		// translators: %d is the year. The name of the downloaded image file.
		link.download = sprintf( __( 'burst-%d-year-in-review.png', 'burst-statistics' ), story.year );
		document.body.appendChild( link );
		link.click();
		link.remove();
		setTimeout( () => URL.revokeObjectURL( link.href ), 4000 );
	}, 'image/png' );
}
