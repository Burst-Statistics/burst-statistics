/**
 * Parse newline-delimited settings values (IP blocklists, custom block rules)
 * consistently across fields.
 */
const parseLineList = ( value: string ): { normalized: string; list: string[] } => {
	const normalized = ( value || '' )
		.replace( /\r\n/g, '\n' )
		.replace( /\r/g, '\n' );
	const list = normalized
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => '' !== line );

	return { normalized, list };
};

/**
 * Check whether an entry already exists as its own non-empty line.
 */
export const hasLine = ( value: string, entry: string ): boolean => {
	const trimmed = entry.trim();
	if ( '' === trimmed ) {
		return true;
	}

	return parseLineList( value ).list.includes( trimmed );
};

/**
 * Append a line cleanly to a newline-delimited list unless it already exists.
 */
export const appendUniqueLine = ( value: string, entry: string ): string => {
	const trimmed = entry.trim();
	const { normalized, list } = parseLineList( value );

	if ( '' === trimmed || list.includes( trimmed ) ) {
		return normalized;
	}

	if ( 0 === list.length ) {
		return trimmed;
	}

	return `${normalized.replace( /\n+$/, '' )}\n${trimmed}`;
};
