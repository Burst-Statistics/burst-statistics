import { Block } from '@/components/Blocks/Block';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { __, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';
import { fullNumber } from './format';
import type { Insight } from './api';

/**
 * The sentence after a site's name.
 *
 * Each states the change or the health reason and stops there. Why a site grew
 * or dropped is the generated explanation the brief keeps out of v1.
 *
 * @param insight The insight.
 */
// fallow-ignore-next-line complexity -- One sentence per insight kind.
const textOf = ( insight: Insight ): string => {
	const percent = null === insight.change ? 0 : Math.abs( Math.round( insight.change * 100 ) );

	switch ( insight.kind ) {
		case 'grew':
			return sprintf(

				/* translators: %1$d: growth in percent. %2$s: number of extra visitors. */
				__( 'grew most, up %1$d%% with %2$s more visitors.', 'burst-statistics' ),
				percent,
				fullNumber( insight.gained ?? 0 )
			);
		case 'dropped':
			return sprintf(

				/* translators: %d: drop in percent. */
				__( 'dropped %d%%. Tracking works, so the drop is real.', 'burst-statistics' ),
				percent
			);
		case 'tracking':
			return __( 'recorded no hits yesterday. Its numbers are incomplete until tracking works again.', 'burst-statistics' );
		default:
			return __( 'has not run cron recently. Daily summaries and email reports are on hold.', 'burst-statistics' );
	}
};

/** The icon tone of each kind, as the stylesheet names them. */
const TONE: Record<Insight['kind'], string> = {
	grew: 'up',
	dropped: 'down',
	tracking: 'bad',
	cron: 'warn'
};

type Props = {
	insights: Insight[];
	onOpen: ( blogId: number, focus: string ) => void;
};

/**
 * "Worth a look today": the few sites that changed most, or need a hand.
 *
 * @param props          Component props.
 * @param props.insights What the summary found.
 * @param props.onOpen   Open a site's drawer on the check concerned.
 */
const Insights = ({ insights, onOpen }: Props ) => {
	if ( 0 === insights.length ) {
		return null;
	}

	const focusOf: Record<Insight['kind'], string> = {
		grew: 'trend',
		dropped: 'trend',
		tracking: 'tracking',
		cron: 'cron'
	};

	return (
		<Block className="burst-network-card col-span-1! min-w-0" aria-label={__( 'What changed', 'burst-statistics' )}>
			<div className="flex min-h-14 items-center px-6">
				<h2 className="text-lg! font-semibold!">{__( 'Worth a look today', 'burst-statistics' )}</h2>
			</div>
			<BlockContent className="p-0 burst-network-insights flex flex-col gap-3.5 px-6 pt-0 pb-6">
				{insights.map( ( insight ) => (
					<div key={`${insight.kind}-${insight.blog_id}`} className="burst-network-ins grid grid-cols-[28px_minmax(0,1fr)_auto] items-start gap-3 border-t border-gray-100 pt-3.5 first:border-t-0 first:pt-0">
						<span className={clsx( 'burst-network-ins-ic grid size-7 place-items-center rounded-lg', TONE[insight.kind])} aria-hidden="true">
							{'grew' === insight.kind && <Icon name="trending-up" color="currentColor" className="burst-network-icon shrink-0" size={16} />}
							{'dropped' === insight.kind && <Icon name="trending-down" color="currentColor" className="burst-network-icon shrink-0" size={16} />}
							{'tracking' === insight.kind && <Icon name="sync-error" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
							{'cron' === insight.kind && <Icon name="warning-triangle" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
						</span>
						<p className="burst-network-ins-txt text-sm! leading-normal! text-text-gray! [&>strong]:font-semibold [&>strong]:text-text-black">
							<strong>{insight.name}</strong> {textOf( insight )}
						</p>
						<button className="burst-network-link inline-flex items-center gap-1 text-sm font-medium whitespace-nowrap text-blue hover:underline hover:underline-offset-2" onClick={() => onOpen( insight.blog_id, focusOf[insight.kind])}>
							{__( 'View', 'burst-statistics' )}
							<Icon name="chevron-right" color="currentColor" className="burst-network-icon shrink-0" size={14} />
						</button>
					</div>
				) )}
			</BlockContent>
		</Block>
	);
};

export default Insights;
