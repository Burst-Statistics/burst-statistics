import Rise from './Rise';

interface StatPairsProps {
	pairs: Array<{ value: string; label: string }>;
	step: number;
	centered?: boolean;
}

/**
 * A row of small figures with their labels.
 */
const StatPairs = ({ pairs, step, centered = false }: StatPairsProps ) => (
	<Rise step={step} className={`mt-[clamp(20px,2.6vw,40px)] flex flex-wrap gap-[clamp(18px,3vw,48px)] ${centered ? 'justify-center' : ''}`}>
		{pairs.map( ( pair ) => (
			<div key={pair.label}>
				<b className="block text-[clamp(24px,2.8vw,42px)] font-extrabold tracking-[-0.03em] tabular-nums text-(--yir-fg)">{pair.value}</b>
				<span className="text-sm font-semibold tracking-[.02em] text-(--yir-soft)">{pair.label}</span>
			</div>
		) )}
	</Rise>
);

export default StatPairs;
