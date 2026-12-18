import type { ReactNode } from 'react';
import Rise from './Rise';

interface CalloutProps {
	label: string;
	step: number;
	children: ReactNode;
}

/**
 * A short aside under a card's headline, such as what caused the busiest day.
 */
const Callout = ({ label, step, children }: CalloutProps ) => (
	<Rise step={step} className="mt-[clamp(18px,2vw,30px)] max-w-[34em] border-l-[3px] border-(--yir-accent) pl-4 text-[clamp(15px,1.35vw,19px)] leading-snug text-(--yir-fg)">
		<small className="mb-1 block text-xs font-bold uppercase tracking-[.12em] text-(--yir-soft)">{label}</small>
		{children}
	</Rise>
);

export default Callout;
