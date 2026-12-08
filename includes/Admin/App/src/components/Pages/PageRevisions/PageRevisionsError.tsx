import React from 'react';
import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';

/**
 * Error state for when the revision figures could not be loaded, so a timeout is not mistaken for a page without revisions.
 *
 * @return {JSX.Element} Error state.
 */
const PageRevisionsError: React.FC = () => (
	<div className="flex h-44 flex-col items-center justify-center gap-2 text-center px-4 py-6" role="alert">
		<div className="flex size-10 items-center justify-center rounded-full bg-gray-100 mb-1">
			<Icon name="warning" size={20} color="gray" />
		</div>
		<p className="m-0 text-md font-semibold text-text-black">
			{__( 'Revision impact could not be loaded', 'burst-statistics' )}
		</p>
		<p className="m-0 text-sm text-text-gray max-w-md">
			{__( 'The request took too long or failed. Reload the page or select a shorter date range.', 'burst-statistics' )}
		</p>
	</div>
);

export default PageRevisionsError;
