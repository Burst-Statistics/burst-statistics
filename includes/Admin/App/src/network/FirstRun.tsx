import { Block } from '@/components/Blocks/Block';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { __, sprintf, _n } from '@wordpress/i18n';

import Icon from '@/utils/Icon';

type Props = {
	attention: number;
};

/**
 * What the overview shows before any site has a day of history.
 *
 * Trends need a full day to compare, but the health checks do not, so the
 * card says what is already known and when the rest arrives instead of
 * showing an empty chart full of zeros.
 *
 * @param props           Component props.
 * @param props.attention How many sites need attention already.
 */
const FirstRun = ({ attention }: Props ) => (
	<Block className="burst-network-card col-span-1! min-w-0" aria-label={__( 'Getting started', 'burst-statistics' )}>
		<BlockContent className="p-0 burst-network-firstrun grid grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] gap-8 p-7 network-tablet:grid-cols-1 network-tablet:p-5 network-phone:grid-cols-1 network-phone:p-5">
			<div>
				<p className="burst-network-dsummary text-sm! leading-relaxed! text-text-gray! max-w-115">
					{__( 'Trends need a full day to compare, so this page fills in tomorrow morning. Health checks need no history and already run on every site.', 'burst-statistics' )}
				</p>
			</div>
			<div className="burst-network-fr-steps flex flex-col gap-3.5">
				<div className="burst-network-fr-step grid grid-cols-[24px_minmax(0,1fr)] gap-2.5 text-sm text-text-gray [&_b]:mb-0.5 [&_b]:block [&_b]:font-semibold [&_b]:text-text-black [&>.ok]:text-primary [&>.wait]:text-text-gray-light [&>.warn]:text-orange">
					{0 < attention ? (
						<span className="warn"><Icon name="warning-triangle" size={16} color="currentColor" className="burst-network-icon shrink-0" /></span>
					) : (
						<span className="ok"><Icon name="circle-check" size={16} color="currentColor" className="burst-network-icon shrink-0" /></span>
					)}
					<div>
						<b>
							{0 < attention ?
								sprintf(

									/* translators: %d: number of sites. */
									_n( '%d site needs attention', '%d sites need attention', attention, 'burst-statistics' ),
									attention
								) :
								__( 'Health checks pass', 'burst-statistics' )}
						</b>
						{0 < attention ?
							__( 'The list below says what is wrong on each.', 'burst-statistics' ) :
							__( 'Nothing to fix right now.', 'burst-statistics' )}
					</div>
				</div>
				<div className="burst-network-fr-step grid grid-cols-[24px_minmax(0,1fr)] gap-2.5 text-sm text-text-gray [&_b]:mb-0.5 [&_b]:block [&_b]:font-semibold [&_b]:text-text-black [&>.ok]:text-primary [&>.wait]:text-text-gray-light [&>.warn]:text-orange">
					<span className="wait"><Icon name="circle-dashed" size={16} color="currentColor" className="burst-network-icon shrink-0" /></span>
					<div>
						<b>{__( 'Trends start tomorrow', 'burst-statistics' )}</b>
						{__( 'Growth and drops need at least one full day.', 'burst-statistics' )}
					</div>
				</div>
			</div>
		</BlockContent>
	</Block>
);

export default FirstRun;
