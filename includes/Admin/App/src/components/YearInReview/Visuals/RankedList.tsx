import { enterDelay } from '../yirThemes';

interface RankedRow {
	key: string;
	label: string;
	value: string;

	/** Size of the bar, against the largest row. */
	weight: number;
}

interface RankedListProps {
	rows: RankedRow[];
	step: number;
}

/**
 * A short ranked list with a bar under each row.
 */
const RankedList = ({ rows, step }: RankedListProps ) => {
	const max = Math.max( ...rows.map( ( row ) => row.weight ), 0.0001 );
	return (
		<ol className="m-0 grid list-none gap-[clamp(10px,1.4vw,18px)] p-0">
			{rows.map( ( row, index ) => (
				<li
					key={row.key}
					className="grid grid-cols-[auto_minmax(0,1fr)_auto] items-baseline gap-x-3.5 gap-y-1.5 animate-yir-rise motion-reduce:animate-none"
					style={enterDelay( step + index )}
				>
					<span className="w-[1.6em] text-[clamp(15px,1.5vw,20px)] font-extrabold tabular-nums text-(--yir-accent)">{index + 1}</span>
					<span className="truncate text-[clamp(17px,1.9vw,27px)] font-bold tracking-[-0.02em] text-(--yir-fg)">{row.label}</span>
					<span className="text-[clamp(15px,1.5vw,20px)] font-bold tabular-nums text-(--yir-soft)">{row.value}</span>
					<span className="col-span-full h-1.5 overflow-hidden rounded-full bg-(--yir-line)">
						<b
							className="block h-full origin-left rounded-full bg-(--yir-accent) animate-yir-grow motion-reduce:animate-none"
							style={{ width: `${( ( row.weight / max ) * 100 ).toFixed( 1 )}%`, ...enterDelay( step + index + 2 ) }}
						/>
					</span>
				</li>
			) )}
		</ol>
	);
};

export default RankedList;
