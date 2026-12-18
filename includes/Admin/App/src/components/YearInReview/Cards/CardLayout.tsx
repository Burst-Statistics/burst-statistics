import type { ReactNode } from 'react';

interface CardLayoutProps {

	/** The words: eyebrow, headline, lines. */
	copy: ReactNode;

	/** A chart or list beside the words, on wide screens. */
	visual?: ReactNode;
	centered?: boolean;
}

/**
 * The frame of a card: words on the left and a visual on the right, or
 * everything centred.
 */
const CardLayout = ({ copy, visual, centered = false }: CardLayoutProps ) => {
	if ( centered ) {
		return (
			<div className="mx-auto flex h-full max-w-[1100px] flex-col items-center justify-center px-[clamp(18px,4vw,56px)] text-center">
				{copy}
			</div>
		);
	}
	return (
		<div className="mx-auto grid h-full max-w-[1400px] content-center items-center gap-[clamp(28px,5vw,96px)] px-[clamp(18px,4vw,56px)] py-24 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
			<div>{copy}</div>
			{visual && <div className="min-w-0">{visual}</div>}
		</div>
	);
};

export default CardLayout;
