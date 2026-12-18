import type { ReactNode } from 'react';
import Rise from './Rise';

interface LineProps {
	step: number;
	children: ReactNode;

	/** A smaller, quieter line. */
	note?: boolean;
}

/**
 * A sentence under a card's headline. `strong` inside it takes the accent colour.
 */
const Line = ({ step, children, note = false }: LineProps ) => (
	<Rise
		step={step}
		className={note ?
			'mt-[clamp(14px,1.6vw,22px)] max-w-[34em] text-[clamp(14px,1.2vw,17px)] leading-[1.45] text-(--yir-soft) [&_strong]:text-(--yir-fg)' :
			'mt-[clamp(14px,1.8vw,26px)] max-w-[30em] text-[clamp(18px,1.8vw,26px)] font-medium leading-[1.35] text-(--yir-fg) [&_strong]:font-bold [&_strong]:text-(--yir-accent)'}
	>
		{children}
	</Rise>
);

export default Line;
