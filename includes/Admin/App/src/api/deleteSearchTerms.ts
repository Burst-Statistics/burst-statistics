import { __ } from '@wordpress/i18n';
import { doAction } from '@/utils/api';

/**
 * Delete search terms with every search recorded for them, in all periods.
 *
 * The request is sent with keepalive, so it also completes while the page closes.
 *
 * @param {string[]} terms - The stored search terms.
 * @return {Promise<void>} Rejects when the terms were not all deleted.
 */
const deleteSearchTerms = async( terms: string[]): Promise<void> => {
	const response = await doAction( 'delete_search_terms', { terms }, { keepalive: true });
	if ( true !== response?.deleted ) {
		throw new Error( response?.message || __( 'Server error', 'burst-statistics' ) );
	}
};

export default deleteSearchTerms;
