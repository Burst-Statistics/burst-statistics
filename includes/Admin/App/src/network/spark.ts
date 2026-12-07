/**
 * The sparkline maths, as the design draws it.
 *
 * Ported rather than replaced: the row sparkline and the totals chart are the
 * same smoothed curve, and a different curve would read as a different design.
 */

type Point = [ number, number ];

/**
 * Lay a series out across a box.
 *
 * @param values The numbers to plot.
 * @param x0     Left edge.
 * @param x1     Right edge.
 * @param top    Top edge.
 * @param bottom Bottom edge.
 * @param max    The value the top edge represents; the series maximum by default.
 */
export const points = (
	values: number[],
	x0: number,
	x1: number,
	top: number,
	bottom: number,
	max?: number
): Point[] => {
	const peak = max || Math.max( ...values ) || 1;
	const count = values.length;

	if ( 1 > count ) {
		return [];
	}

	return values.map( ( value, index ): Point => [
		x0 + ( index * ( x1 - x0 ) ) / Math.max( 1, count - 1 ),
		bottom - ( value / peak ) * ( bottom - top )
	]);
};

/**
 * A catmull-rom style smoothed path through the points, clamped to the box.
 *
 * @param pts The points to join.
 * @param lo  The highest the curve may reach.
 * @param hi  The lowest the curve may reach.
 */
export const smooth = ( pts: Point[], lo: number, hi: number ): string => {
	if ( 0 === pts.length ) {
		return '';
	}

	const clamp = ( y: number ) => Math.min( hi, Math.max( lo, y ) );
	let d = `M${pts[0][0].toFixed( 1 )} ${pts[0][1].toFixed( 1 )}`;

	for ( let i = 0; i < pts.length - 1; i++ ) {
		const p0 = pts[i - 1] || pts[i];
		const p1 = pts[i];
		const p2 = pts[i + 1];
		const p3 = pts[i + 2] || p2;

		const c1x = ( p1[0] + ( p2[0] - p0[0]) / 6 ).toFixed( 1 );
		const c1y = clamp( p1[1] + ( p2[1] - p0[1]) / 6 ).toFixed( 1 );
		const c2x = ( p2[0] - ( p3[0] - p1[0]) / 6 ).toFixed( 1 );
		const c2y = clamp( p2[1] - ( p3[1] - p1[1]) / 6 ).toFixed( 1 );

		d += ` C${c1x} ${c1y} ${c2x} ${c2y} ${p2[0].toFixed( 1 )} ${p2[1].toFixed( 1 )}`;
	}

	return d;
};

/**
 * Which way a change reads, on the design's 3% deadband.
 *
 * @param change The ratio, or null when there is nothing to compare with.
 */
export const direction = ( change: number | null ): 'up' | 'down' | 'flat' => {
	if ( null === change ) {
		return 'flat';
	}

	const percent = Math.round( change * 100 );

	if ( 3 <= percent ) {
		return 'up';
	}

	return -3 >= percent ? 'down' : 'flat';
};

/**
 * A change as the design writes it, with a real minus sign.
 *
 * @param change The ratio.
 */
export const changeLabel = ( change: number ): string => {
	const percent = Math.round( change * 100 );
	const sign = 0 < percent ? '+' : ( 0 > percent ? '−' : '' );

	return `${sign}${Math.abs( percent )}%`;
};
