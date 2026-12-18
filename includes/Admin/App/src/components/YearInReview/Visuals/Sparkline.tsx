import { useId } from 'react';
import Wipe from './Wipe';
import { enterDelay } from '../yirThemes';
import { formatMonth, parseDay } from '../yirFormat';

interface SparklineProps {

	/** One value per day. */
	values: number[];

	/** The first day, Y-m-d, for the month axis. */
	firstDay: string;
	step: number;

	/** Index of a day to mark, with its label. */
	mark?: { index: number; label: string } | null;
}

const WIDTH = 1000;
const HEIGHT = 300;

/**
 * Daily values as a line over the year, uncovered left to right, with an
 * optional marker on one day.
 */
const Sparkline = ({ values, firstDay, step, mark = null }: SparklineProps ) => {
	const gradientId = useId();
	const max = Math.max( ...values, 1 );
	const points = values.map( ( value, index ) => [
		( index / Math.max( 1, values.length - 1 ) ) * WIDTH,
		HEIGHT - ( value / max ) * ( HEIGHT - 8 ) - 4
	]);
	const line = points.map( ( point, index ) => `${index ? 'L' : 'M'}${point[0].toFixed( 1 )} ${point[1].toFixed( 1 )}` ).join( '' );
	const marked = mark && points[mark.index] ? points[mark.index] : null;
	const first = parseDay( firstDay );
	const last = new Date( first.getFullYear(), first.getMonth(), first.getDate() + values.length - 1 );
	const middle = new Date( ( first.getTime() + last.getTime() ) / 2 );

	return (
		<div>
			<div className="relative" style={{ aspectRatio: `${WIDTH} / ${HEIGHT}` }}>
				<Wipe step={step}>
					<svg className="block h-auto w-full" viewBox={`0 0 ${WIDTH} ${HEIGHT}`} preserveAspectRatio="none" aria-hidden="true">
						<defs>
							<linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
								<stop offset="0" style={{ stopColor: 'var(--yir-accent)', stopOpacity: 0.34 }} />
								<stop offset="1" style={{ stopColor: 'var(--yir-accent)', stopOpacity: 0 }} />
							</linearGradient>
						</defs>
						<path fill={`url(#${gradientId})`} d={`${line}L${WIDTH} ${HEIGHT}L0 ${HEIGHT}Z`} />
						<path d={line} fill="none" stroke="var(--yir-accent)" strokeWidth="2.5" strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
					</svg>
				</Wipe>
				{marked && mark && (
					<>
						<span
							className="absolute size-3.5 -translate-1/2 rounded-full bg-(--yir-fg) animate-yir-pop motion-reduce:animate-none"
							style={{ left: `${( marked[0] / WIDTH ) * 100}%`, top: `${( marked[1] / HEIGHT ) * 100}%`, ...enterDelay( step + 6 ) }}
						>
							<span className="absolute inset-0 rounded-full bg-(--yir-fg) animate-yir-ping motion-reduce:hidden" />
						</span>
						<span
							className="absolute -translate-x-1/2 -translate-y-[calc(100%+14px)] whitespace-nowrap rounded-full bg-(--yir-fg) px-2.5 py-1 text-xs font-bold text-(--yir-bg) animate-yir-rise motion-reduce:animate-none"
							style={{ left: `${Math.min( 88, Math.max( 12, ( marked[0] / WIDTH ) * 100 ) )}%`, top: `${( marked[1] / HEIGHT ) * 100}%`, ...enterDelay( step + 7 ) }}
						>
							{mark.label}
						</span>
					</>
				)}
			</div>
			<div className="mt-2 flex justify-between text-xs font-semibold uppercase tracking-[.06em] text-(--yir-soft)">
				<span>{formatMonth( first.getMonth(), 'short' )}</span>
				<span>{formatMonth( middle.getMonth(), 'short' )}</span>
				<span>{formatMonth( last.getMonth(), 'short' )}</span>
			</div>
		</div>
	);
};

export default Sparkline;
