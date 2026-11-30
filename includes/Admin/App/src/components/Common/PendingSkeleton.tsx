import { SkeletonBlock } from '@/components/Common/SkeletonBlock';

/**
 * The skeleton blocks of a loading page. Renders grid items only, so it must
 * be placed inside the root layout's 12-column grid.
 *
 * The blocks copy the placement of the dashboard's first row (OverviewBlock,
 * TodayBlock, GoalsBlock), the most common landing page, so the dashboard
 * replaces them without moving. The heights are those of the loaded blocks;
 * BlockHeadingStandard is 8px taller from md up. Keep the PHP skeleton in
 * App::dashboard() in sync.
 *
 * @return {JSX.Element} The PendingSkeleton component.
 */
export const PendingSkeleton = () => (
	<>
		<SkeletonBlock className="row-span-2 h-[418px] md:h-[426px] @xl:col-span-6" />

		{/* Stacked below lg, TodayBlock is shorter than the blocks around it. */}
		<SkeletonBlock className="row-span-2 h-[372px] md:h-[380px] @lg:h-[426px] @lg:col-span-6 @xl:col-span-3" />
		<SkeletonBlock className="row-span-2 h-[418px] md:h-[426px] @lg:col-span-6 @xl:col-span-3" />
	</>
);
