import Rise from './Rise';
import RollingNumber from './RollingNumber';

interface BigNumberProps {
	value: string;
	unit?: string;
	step: number;
}

/**
 * A headline number that rolls into place, with its unit under it.
 */
const BigNumber = ({ value, unit, step }: BigNumberProps ) => (
	<>
		<Rise step={step} className="text-[clamp(64px,11vw,180px)] font-extrabold leading-none tracking-[-0.05em] text-(--yir-fg)">
			<RollingNumber text={value} step={step} />
		</Rise>
		{unit && (
			<Rise step={step + 1} className="mt-1 text-[clamp(20px,2.4vw,36px)] font-bold tracking-[-0.02em] text-(--yir-fg)">
				{unit}
			</Rise>
		)}
	</>
);

export default BigNumber;
