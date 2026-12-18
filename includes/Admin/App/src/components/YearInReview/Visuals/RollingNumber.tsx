import { enterDelay } from '../yirThemes';

interface RollingNumberProps {

	/** The formatted number, such as "12,400" or "€3,100". */
	text: string;
	step: number;
}

/**
 * A number whose digits roll into place, left to right. Each digit is a short
 * column that slides, so nothing is laid out again while it moves. Screen
 * readers get the number as plain text.
 */
const RollingNumber = ({ text, step }: RollingNumberProps ) => {
	let digit = 0;
	return (
		<span className="relative">
			<span className="sr-only">{text}</span>
			<span aria-hidden="true" className="-my-[.1em] inline-flex items-baseline whitespace-pre leading-[1.1] tabular-nums">
				{[ ...text ].map( ( char, index ) => {
					if ( '0' > char || '9' < char ) {
						return <span key={index}>{char}</span>;
					}
					const value = Number( char );
					const column = [ 4, 3, 2, 1, 0 ].map( ( back ) => ( value - back + 10 ) % 10 ).join( '\n' );

					// The column rests on its last digit; the animation starts it at the first.
					const style = { ...enterDelay( step, 45 * digit++ ), transform: 'translate3d(0, -80%, 0)' };
					return (
						<span key={index} className="block h-[1.1em] overflow-y-clip">
							<span className="block animate-yir-roll motion-reduce:animate-none" style={style}>
								{column}
							</span>
						</span>
					);
				})}
			</span>
		</span>
	);
};

export default RollingNumber;
