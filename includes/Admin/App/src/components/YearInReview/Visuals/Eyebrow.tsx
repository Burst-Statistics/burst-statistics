import Rise from './Rise';

interface EyebrowProps {
	text: string;
	step: number;
}

/**
 * The small line above a card's headline.
 */
const Eyebrow = ({ text, step }: EyebrowProps ) => (
	<Rise step={step} className="mb-[clamp(10px,1.4vw,20px)] text-[clamp(14px,1.3vw,18px)] font-bold uppercase tracking-[.14em] text-(--yir-accent)">
		{text}
	</Rise>
);

export default Eyebrow;
