import React from 'react';

/**
 * Loading placeholder for a list of cards in the editor sidebar.
 *
 * @return Two pulsing card-sized blocks.
 */
export const CardListSkeleton: React.FC = () => (
	<div className="flex flex-col gap-3" style={{ gap: '12px' }} aria-hidden="true">
		<div className="h-32 w-full rounded-xl bg-gray-100 animate-pulse"></div>
		<div className="h-32 w-full rounded-xl bg-gray-100 animate-pulse"></div>
	</div>
);
