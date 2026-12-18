import { __ } from '@wordpress/i18n';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import LiveTraffic from '@/components/Dashboard/LiveTraffic';

/**
 * Live visitors as their own block, in the Goals block's place when essentials
 * mode hides it. With goals on, they stay a tab of the Overview block.
 *
 * @return {JSX.Element} The live visitors block.
 */
const LiveVisitorsBlock = () => (
	<Block className="row-span-2 @lg:col-span-6 @xl:col-span-3">
		<BlockHeading
			title={ __( 'Live visitors', 'burst-statistics' ) }
			className="border-b border-gray-200"
		/>
		<BlockContent className="bg-green-50 burst-scroll px-2.5 md:px-6 py-8 h-[305px] overflow-y-auto">
			<LiveTraffic />
		</BlockContent>
	</Block>
);

export default LiveVisitorsBlock;
