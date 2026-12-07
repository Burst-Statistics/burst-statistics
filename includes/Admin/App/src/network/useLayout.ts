import { useEffect, useState, type RefObject } from 'react';

export type Layout = 'desktop' | 'tablet' | 'phone';

/**
 * Which of the design's three layouts fits the overview's own width.
 *
 * Measured on the element, not the window: the admin menu beside it takes a
 * different share of the screen depending on whether it is folded, so the
 * window width says little about the room the overview actually has.
 *
 * @param ref The overview's root element.
 */
const useLayout = ( ref: RefObject<HTMLElement | null> ): Layout => {
	const [ layout, setLayout ] = useState<Layout>( 'desktop' );

	useEffect( () => {
		const element = ref.current;
		if ( ! element || 'undefined' === typeof ResizeObserver ) {
			return;
		}

		const observer = new ResizeObserver( ( entries ) => {
			const width = entries[0]?.contentRect.width ?? 0;

			if ( 640 > width ) {
				setLayout( 'phone' );
			} else if ( 1000 > width ) {
				setLayout( 'tablet' );
			} else {
				setLayout( 'desktop' );
			}
		});

		observer.observe( element );

		return () => observer.disconnect();
	}, [ ref ]);

	return layout;
};

export default useLayout;
