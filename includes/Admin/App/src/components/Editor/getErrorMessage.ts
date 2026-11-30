import { __ } from '@wordpress/i18n';

/**
 * Read the message of a failed REST request.
 *
 * @param error - The value a rejected apiFetch call or mutation carries.
 * @return The server message, or a generic one when there is none.
 */
export const getErrorMessage = ( error: unknown ): string => {
	const message = ( error as { message?: unknown } | null )?.message;

	return 'string' === typeof message && '' !== message ?
		message :
		__( 'Something went wrong. Try again.', 'burst-statistics' );
};
