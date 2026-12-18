import { __ } from '@wordpress/i18n';
import type { YirPersona } from './types';

/**
 * The title and line of each site personality, in the user's language.
 *
 * @param type The personality key the server chose.
 */
export const personaText = ( type: YirPersona['type']): { title: string; line: string } => {
	switch ( type ) {
		case 'answer':
			return { title: __( 'The answer', 'burst-statistics' ), line: __( 'People search, and they find you. Most visits started with a question.', 'burst-statistics' ) };
		case 'regular':
			return { title: __( 'The regular haunt', 'burst-statistics' ), line: __( 'People know the way. They typed your address or kept you as a bookmark.', 'burst-statistics' ) };
		case 'talk':
			return { title: __( 'The talk of the feed', 'burst-statistics' ), line: __( 'People share you. Social media sent a large part of your visits.', 'burst-statistics' ) };
		case 'inbox':
			return { title: __( 'The inbox favourite', 'burst-statistics' ), line: __( 'People open your emails and click through. Your list brings them here.', 'burst-statistics' ) };
		default:
			return { title: __( 'The all-rounder', 'burst-statistics' ), line: __( 'No single road leads here. Visitors arrive from everywhere.', 'burst-statistics' ) };
	}
};

/**
 * The label of a personality trait, or an empty string for an unknown key.
 *
 * @param trait The trait key the server chose.
 */
export const traitText = ( trait: string ): string => {
	const labels: Record<string, string> = {
		evening: __( 'Night owl', 'burst-statistics' ),
		early: __( 'Early bird', 'burst-statistics' ),
		daytime: __( 'Nine to five', 'burst-statistics' ),
		mobile: __( 'Lives on phones', 'burst-statistics' ),
		desktop: __( 'Desk-bound', 'burst-statistics' ),
		worldwide: __( 'Globetrotter', 'burst-statistics' ),
		second_page: __( 'Always one more page', 'burst-statistics' ),
		business: __( 'Means business', 'burst-statistics' )
	};
	return labels[trait] ?? '';
};
