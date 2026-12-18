import type { ReactNode } from 'react';
import { enterDelay } from '../yirThemes';

interface RiseProps {

	/** Place on the card; later elements come in later. */
	step: number;
	className?: string;
	children: ReactNode;
}

/**
 * Content that fades up into place when its card opens.
 */
const Rise = ({ step, className = '', children }: RiseProps ) => (
	<div className={`animate-yir-rise motion-reduce:animate-none ${className}`} style={enterDelay( step )}>
		{children}
	</div>
);

export default Rise;
