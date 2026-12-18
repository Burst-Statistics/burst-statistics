interface OutroIconProps {
	name: 'link' | 'replay' | 'close';
}

/** Stroke paths per icon, drawn on a 24 by 24 grid. */
const PATHS: Record<OutroIconProps['name'], string[]> = {
	link: [ 'M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5', 'M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5' ],
	replay: [ 'M3 12a9 9 0 1 0 3-6.7', 'M3 4v5h5' ],
	close: [ 'M6 6l12 12', 'M18 6L6 18' ]
};

/**
 * A small line icon for the round buttons on the closing card. It takes the
 * button's text colour, so it reads in every story theme.
 */
const OutroIcon = ({ name }: OutroIconProps ) => (
	<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
		{PATHS[name].map( ( d ) => <path key={d} d={d} /> )}
	</svg>
);

export default OutroIcon;
