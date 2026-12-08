import { __ } from '@wordpress/i18n';
import { points, smooth } from './spark';
import { fullNumber, dayOf } from './format';

/**
 * The drawer's chart: this period and the previous one, on one scale.
 *
 * @param props          Component props.
 * @param props.current  This period's daily visitors.
 * @param props.previous The previous period's daily visitors.
 * @param props.start    The first day of this period, as a timestamp.
 */
const SiteDrawerChart = ({ current, previous, start }: { current: number[]; previous: number[]; start: number }) => {
	const top = Math.max( 1, ...current, ...previous );
	const nice = Math.max( 50, Math.ceil( ( top * 1.1 ) / 50 ) * 50 );
	const plotted = points( current, 40, 480, 10, 164, nice );
	const last = current.length - 1;
	const step = 440 / Math.max( 1, last );

	return (
		<svg viewBox="0 0 480 190" role="img" aria-label={__( 'Daily visitors, compared with the previous period', 'burst-statistics' )}>
			{[ 164, 87, 10 ].map( ( y ) => <line key={y} className="chart-grid" x1="40" x2="480" y1={y} y2={y} /> )}
			<text className="axis" x="0" y="168">0</text>
			<text className="axis" x="0" y="91">{fullNumber( nice / 2 )}</text>
			<text className="axis" x="0" y="14">{fullNumber( nice )}</text>
			{1 < previous.length && <path className="prev" d={smooth( points( previous, 40, 480, 10, 164, nice ), 10, 164 )} />}
			{1 < current.length && <path className="cur" d={smooth( plotted, 10, 164 )} />}
			{current.map( ( visitors, index ) => (
				<rect key={index} className="hit" x={( 40 + index * step - 7.5 ).toFixed( 1 )} y="6" width="15" height="158">
					<title>{`${dayOf( start, index )}: ${fullNumber( visitors )}`}</title>
				</rect>
			) )}
			<text className="axis" x="40" y="186">{dayOf( start, 0 )}</text>
			<text className="axis" x="260" y="186" textAnchor="middle">{dayOf( start, Math.round( last / 2 ) )}</text>
			<text className="axis" x="480" y="186" textAnchor="end">{dayOf( start, last )}</text>
		</svg>
	);
};


export default SiteDrawerChart;
