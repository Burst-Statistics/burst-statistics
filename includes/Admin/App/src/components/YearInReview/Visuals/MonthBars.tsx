import { enterDelay } from '../yirThemes';
import { formatMonth } from '../yirFormat';

interface MonthBarsProps {

	/** Twelve values, January first. */
	values: number[];
	step: number;
}

/**
 * Twelve bars, one per month, with the best month in the accent colour.
 */
const MonthBars = ({ values, step }: MonthBarsProps ) => {
	const max = Math.max( ...values, 1 );
	const best = values.indexOf( Math.max( ...values ) );
	return (
		<div className="grid h-[clamp(180px,34vh,340px)] grid-cols-12 items-end gap-[clamp(4px,.8vw,12px)]" aria-hidden="true">
			{values.map( ( value, index ) => (
				<div key={index} className="flex h-full flex-col justify-end gap-2 text-center">
					<i
						className={`block origin-bottom rounded-t-lg rounded-b-sm animate-yir-up motion-reduce:animate-none ${index === best ? 'bg-(--yir-accent)' : 'bg-(--yir-line)'}`}
						style={{ height: `${Math.max( 2, ( value / max ) * 100 ).toFixed( 1 )}%`, ...enterDelay( step, index * 40 ) }}
					/>
					<span className={`text-xs font-bold tracking-[.04em] ${index === best ? 'text-(--yir-fg)' : 'text-(--yir-soft)'}`}>
						{formatMonth( index, 'narrow' )}
					</span>
				</div>
			) )}
		</div>
	);
};

export default MonthBars;
