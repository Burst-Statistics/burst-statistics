import Wipe from './Wipe';
import { formatHour, formatWeekday } from '../yirFormat';

interface HeatmapProps {

	/** Visits per weekday (0 is Sunday) and hour. */
	grid: number[][];
	peak: { weekday: number; hour: number };
	step: number;
}

/** Monday first, as most of the world reads a week. */
const WEEKDAY_ORDER = [ 1, 2, 3, 4, 5, 6, 0 ];

/**
 * Visits per hour of the week, with the busiest hour marked.
 */
const Heatmap = ({ grid, peak, step }: HeatmapProps ) => {
	const max = Math.max( ...grid.flat(), 1 );
	return (
		<Wipe step={step}>
			<div className="grid grid-cols-[auto_repeat(24,1fr)] items-center gap-[3px]" aria-hidden="true">
				{WEEKDAY_ORDER.map( ( weekday ) => [
					<span key={`d${weekday}`} className="pr-2 text-xs font-bold tracking-[.04em] text-(--yir-soft)">
						{formatWeekday( weekday, 'short' )}
					</span>,

					// fallow-ignore-next-line complexity
					...Array.from({ length: 24 }, ( _, hour ) => {
						const isPeak = weekday === peak.weekday && hour === peak.hour;
						const opacity = 0.08 + 0.92 * Math.pow( ( grid[weekday]?.[hour] ?? 0 ) / max, 1.4 );
						return (
							<span
								key={`${weekday}-${hour}`}
								className={`aspect-square rounded-[3px] ${isPeak ? 'bg-(--yir-accent) outline-2 outline-offset-2 outline-(--yir-accent)' : 'bg-(--yir-fg)'}`}
								style={{ opacity: isPeak ? 1 : opacity }}
							/>
						);
					})
				])}
				<span />
				{[ 0, 6, 12, 18 ].map( ( hour ) => (
					<span key={hour} className="col-span-6 pt-1 text-left text-[11px] font-semibold text-(--yir-soft)">{formatHour( hour )}</span>
				) )}
			</div>
		</Wipe>
	);
};

export default Heatmap;
