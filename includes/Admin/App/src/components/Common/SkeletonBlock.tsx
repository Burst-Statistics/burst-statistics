type SkeletonBlockProps = {
	className: string;
};

/**
 * A placeholder block with pulsing lines, shown while a page loads. Styled
 * like Block, so the switch to the real block does not change its frame.
 *
 * @param {Object} props           - Component props.
 * @param {string} props.className - Grid placement and size classes for the block.
 * @return {JSX.Element} The SkeletonBlock component.
 */
export const SkeletonBlock = ({ className }: SkeletonBlockProps ) => (
	<div className={ `${ className } col-span-12 overflow-hidden rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-100 dark:bg-dashboard-dark-surface` }>
		<div className="h-6 w-1/2 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-4/5 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-full px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-5/6 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-4/5 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-5/6 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-full px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
		<div className="h-6 w-5/6 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
	</div>
);
