import { enterDelay } from '../yirThemes';

interface HeadlineProps {

	/** The headline, one entry per line. */
	lines: string[];
	step: number;
	size?: 'lg' | 'md' | 'sm';
	as?: 'h1' | 'h2' | 'p';
}

const SIZES = {
	lg: 'text-[clamp(56px,9vw,148px)]',
	md: 'text-[clamp(40px,6.4vw,104px)]',
	sm: 'text-[clamp(30px,4.4vw,68px)] break-words'
};

/**
 * A headline whose lines rise one by one from behind their own baseline.
 */
const Headline = ({ lines, step, size = 'lg', as: Tag = 'h2' }: HeadlineProps ) => (
	<Tag className={`m-0 font-extrabold leading-[1.02] tracking-[-0.04em] text-(--yir-fg) ${SIZES[size]}`}>
		{lines.map( ( line, index ) => (
			<span key={index} className="-my-[.24em] block overflow-y-clip py-[.24em]">
				<span className="block animate-yir-line motion-reduce:animate-none" style={enterDelay( step + index )}>
					{line}
				</span>
			</span>
		) )}
	</Tag>
);

export default Headline;
