import React from 'react';
import { __ } from '@wordpress/i18n';

/**
 * Skeleton loader shown while AI crawler data is loading.
 *
 * Renders pulsing placeholders for the summary metric cards,
 * stacked chart area, and top live pages table.
 *
 * @return {JSX.Element} Loading skeleton placeholder.
 */
export const AICrawlerSkeleton: React.FC = () => (
	<div
		className="flex flex-col gap-6 animate-pulse"
		aria-label={ __( 'Loading AI crawler data', 'burst-statistics' ) }
	>
		{ /* Summary metric cards */ }
		<div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
			{ Array.from({ length: 3 }).map( ( _, i ) => (
				<div
					key={ i }
					className="flex flex-col justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-xs"
				>
					<div className="flex items-center justify-between">
						<div className="h-4 w-28 rounded bg-gray-200" />
						<div className="h-3 w-3 rounded-full bg-gray-200" />
					</div>
					<div className="mt-4 h-7 w-20 rounded bg-gray-200" />
					<div className="mt-4 border-t border-gray-100 pt-2">
						<div className="h-3 w-32 rounded bg-gray-200" />
					</div>
				</div>
			) ) }
		</div>

		{ /* Stacked chart area */ }
		<div className="rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
			<div className="flex items-center justify-between mb-4">
				<div className="h-4 w-36 rounded bg-gray-200" />
				<div className="flex gap-2">
					<div className="h-4 w-16 rounded bg-gray-200" />
					<div className="h-4 w-16 rounded bg-gray-200" />
				</div>
			</div>
			<div className="h-64 rounded-md bg-gray-100 flex items-end gap-3 p-4">
				{ [ 35, 60, 45, 80, 50, 65, 85, 40, 70, 75, 45, 55 ].map( ( h, idx ) => (
					<div
						key={ idx }
						className="flex-1 rounded-t bg-gray-200"
						style={{ height: `${ h }%` }}
					/>
				) ) }
			</div>
		</div>

		{ /* Top live pages table */ }
		<div className="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
			<div className="h-4 w-40 rounded bg-gray-200" />
			{ Array.from({ length: 3 }).map( ( _, i ) => (
				<div
					key={ i }
					className="flex items-center justify-between border-t border-gray-100 pt-3"
				>
					<div className="flex flex-col gap-1.5 flex-1">
						<div className="h-3.5 w-3/5 rounded bg-gray-200" />
						<div className="h-2.5 w-1/4 rounded bg-gray-200" />
					</div>
					<div className="h-4 w-12 rounded bg-gray-200" />
				</div>
			) ) }
		</div>
	</div>
);
