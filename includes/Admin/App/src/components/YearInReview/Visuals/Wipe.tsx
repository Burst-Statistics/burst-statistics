import type { ReactNode } from 'react';
import { enterDelay } from '../yirThemes';

interface WipeProps {
	step: number;
	children: ReactNode;
}

/**
 * Uncovers a chart left to right: the frame slides in while its content
 * slides back by the same distance, so the chart itself stays still.
 */
const Wipe = ({ step, children }: WipeProps ) => (
	<div className="block w-full overflow-hidden animate-yir-wipe-frame motion-reduce:animate-none" style={enterDelay( step )}>
		<div className="block w-full animate-yir-wipe-content motion-reduce:animate-none" style={enterDelay( step )}>
			{children}
		</div>
	</div>
);

export default Wipe;
