import { Block } from '@/components/Blocks/Block';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { __, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';
import HelpTooltip from '@/components/Common/HelpTooltip';
import { points, smooth, direction, changeLabel } from './spark';
import { fullNumber, shortDate } from './format';
import type { Summary } from './api';

type Props = {
	summary: Summary;
	rangeLabel: string;
};

/**
 * The network totals card, with the network's daily visitors under it.
 *
 * The numbers and the chart come from the summary query, which covers the
 * whole network: adding up the rows on screen would change every time someone
 * turned a page.
 *
 * Visitors are a sum across sites by design, so a person who visits two of
 * them counts twice. The tooltip says so, which is what makes the sum honest.
 *
 * @param props            Component props.
 * @param props.summary    The network summary.
 * @param props.rangeLabel The range the numbers cover.
 */
// fallow-ignore-next-line complexity -- Totals card; the branches skip parts that have no data.
const Totals = ({ summary, rangeLabel }: Props ) => {
	const { totals, chart, range } = summary;
	const change = totals.change.visitors;
	const dir = direction( change );

	// Both lines share one scale, so a period that was quieter really draws lower.
	const peak = Math.max( 1, ...chart.current, ...chart.previous ) * 1.05;
	const current = 1 < chart.current.length ? smooth( points( chart.current, 0, 640, 4, 70, peak ), 4, 70 ) : '';
	const previous = 1 < chart.previous.length ? smooth( points( chart.previous, 0, 640, 4, 70, peak ), 4, 70 ) : '';

	const minor = [
		{ key: 'pageviews' as const, label: __( 'Pageviews', 'burst-statistics' ) },
		{ key: 'sessions' as const, label: __( 'Sessions', 'burst-statistics' ) }
	];

	return (
		<Block className="burst-network-card col-span-1! min-w-0" aria-label={__( 'Network totals', 'burst-statistics' )}>
			<BlockContent className="p-0 burst-network-totals grid grid-cols-[minmax(0,1fr)_auto] gap-x-8 gap-y-2 px-7 pt-6 pb-5 network-phone:grid-cols-1 network-phone:p-5">
				<div>
					<div className="burst-network-label flex items-center gap-1.5 text-sm font-medium text-text-gray">
						{__( 'Visitors', 'burst-statistics' )}
						<HelpTooltip
							content={<><b>{__( 'Sum of all sites', 'burst-statistics' )}</b><br />{__( 'Each site counts its own visitors, so someone who visits two of your sites counts twice here.', 'burst-statistics' )}</>}
						>
							<Icon name="info" size={14} color="currentColor" />
						</HelpTooltip>
					</div>

					<div className="burst-network-hero-num mt-2 text-[56px] leading-none font-semibold tracking-tight tabular-nums network-phone:text-[44px] num">{fullNumber( totals.visitors )}</div>

					<div className="burst-network-hero-chg mt-2.5 flex items-center gap-2 text-sm text-text-gray">
						{null !== change && (
							<span className={clsx( 'burst-network-chg inline-flex items-center gap-1 text-sm font-semibold whitespace-nowrap tabular-nums [&.small]:text-xs', dir )}>
								{'up' === dir && <Icon name="arrow-up" color="currentColor" className="burst-network-icon shrink-0" size={12} />}
								{'down' === dir && <Icon name="arrow-down" color="currentColor" className="burst-network-icon shrink-0" size={12} />}
								{changeLabel( change )}
							</span>
						)}
						<span>{__( 'compared with the previous period', 'burst-statistics' )}</span>
					</div>
				</div>

				<div className="burst-network-minor flex flex-col justify-center gap-4 border-l border-gray-100 pl-7 network-phone:mt-2 network-phone:flex-row network-phone:flex-wrap network-phone:gap-x-7 network-phone:border-t network-phone:border-l-0 network-phone:pt-4 network-phone:pl-0">
					{minor.map( ( item ) => {
						const itemChange = totals.change[item.key];

						return (
							<div key={item.key}>
								<div className="burst-network-label flex items-center gap-1.5 text-sm font-medium text-text-gray">{item.label}</div>
								<div className="burst-network-minor-num mt-0.5 flex items-baseline gap-2 text-xl font-semibold tracking-tight tabular-nums num">
									<span>{fullNumber( totals[item.key])}</span>
									{null !== itemChange && (
										<span className={clsx( 'burst-network-chg inline-flex items-center gap-1 text-sm font-semibold whitespace-nowrap tabular-nums [&.small]:text-xs', 'small', direction( itemChange ) )}>
											{changeLabel( itemChange )}
										</span>
									)}
								</div>
							</div>
						);
					})}
				</div>

				{'' !== current && (
					<div className="burst-network-netchart col-span-full mt-3 [&>svg]:block [&>svg]:h-18 [&>svg]:w-full" aria-hidden="true">
						<svg viewBox="0 0 640 72" preserveAspectRatio="none">
							{'' !== previous && (
								<path
									d={previous}
									fill="none"
									stroke="var(--color-gray-200)"
									strokeWidth="1.5"
									strokeDasharray="4 4"
									vectorEffect="non-scaling-stroke"
								/>
							)}
							<path d={current} fill="none" stroke="var(--color-primary)" strokeWidth="2" vectorEffect="non-scaling-stroke" />
						</svg>
						<div className="burst-network-netchart-legend mt-1.5 flex flex-wrap gap-4 text-xs text-text-gray-light">
							<span className="burst-network-key inline-flex items-center gap-1.5"><i />{rangeLabel}</span>
							{'' !== previous && (
								<span className="burst-network-key inline-flex items-center gap-1.5"><i className="prev" />{__( 'Previous period', 'burst-statistics' )}</span>
							)}
							{0 < range.start && (
								<span className="ml-auto">
									{sprintf(

										/* translators: %1$s: first day of the range. %2$s: last day of the range. */
										__( '%1$s to %2$s', 'burst-statistics' ),
										shortDate( range.start ),
										shortDate( range.end )
									)}
								</span>
							)}
						</div>
					</div>
				)}
			</BlockContent>
		</Block>
	);
};

export default Totals;
