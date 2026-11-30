import React from 'react';
import { getErrorMessage } from './getErrorMessage';

interface EditorErrorNoticeProps {

	/** The error of a failed request; nothing renders without one. */
	error: unknown;
}

/**
 * Inline error message for a failed request in the editor sidebar and its modals.
 *
 * @param props       - Component properties.
 * @param props.error - The error to show.
 * @return The notice, or null when there is no error.
 */
export const EditorErrorNotice: React.FC<EditorErrorNoticeProps> = ({ error }) => {
	if ( ! error ) {
		return null;
	}

	return (
		<p role="alert" className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
			{ getErrorMessage( error ) }
		</p>
	);
};
