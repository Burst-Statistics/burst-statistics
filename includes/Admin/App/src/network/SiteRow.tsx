import { getButtonClasses } from '@/components/Inputs/buttonUtils';
import Tooltip from '@/components/Common/Tooltip';
import { __, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';
import { points, smooth, direction } from './spark';
import { statusOf, reasonOf, nextStepOf, signalOf, SIGNAL_TONE } from './status';
import { fullNumber } from './format';
import { CHECK_DEFINITIONS, describeCheck } from './checks';
import StatusIcon from './StatusIcon';
import ChangeChip from './ChangeChip';
import LicenseNotice from './LicenseNotice';
import SitePin from './SitePin';
import type { SiteRow as SiteRowType } from './api';

/**
 * The four signals a row shows, in the design's order.
 */
const SIGNALS = [ 'tracking', 'endpoint', 'cron', 'setup' ] as const;

type Props = {
	site: SiteRowType;
	gridCols: string;
	sparkWidth: number;
	showIcons: boolean;
	showNextStep: boolean;
	showPageviews: boolean;
	showSessions: boolean;
	pinned: boolean;
	isOpen: boolean;
	isPending: boolean;
	onOpen: ( blogId: number, focus?: string ) => void;
	onActivate: ( blogId: number ) => void;
	onRetry: ( blogId: number ) => void;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * One site in the list.
 *
 * @param props               Component props.
 * @param props.site          The site's row.
 * @param props.gridCols      The grid template, shared with the header.
 * @param props.sparkWidth    How wide the sparkline is at this layout.
 * @param props.showIcons     Whether there is room for the four health icons.
 * @param props.showNextStep  Whether to show the next step under the row.
 * @param props.showPageviews Whether the pageviews column is on.
 * @param props.showSessions  Whether the sessions column is on.
 * @param props.pinned        Whether this user pinned the site.
 * @param props.isOpen        Whether the drawer shows this site.
 * @param props.isPending     Whether an action on this site is running.
 * @param props.onOpen        Open the drawer, optionally on one check.
 * @param props.onActivate    Activate Burst on the site.
 * @param props.onRetry       Write the site's snapshot again.
 * @param props.onTogglePin   Pin or unpin the site.
 */
// fallow-ignore-next-line complexity -- One list row; the branches show or hide cells per layout and state.
const SiteRow = ({
	site,
	gridCols,
	sparkWidth,
	showIcons,
	showNextStep,
	showPageviews,
	showSessions,
	pinned,
	isOpen,
	isPending,
	onOpen,
	onActivate,
	onRetry,
	onTogglePin
}: Props ) => {
	const status = statusOf( site );
	const reason = reasonOf( site );
	const nextStep = showNextStep ? nextStepOf( site ) : '';
	const dir = direction( site.change );
	const hasData = null !== site.visitors;

	const plotted = 0 < site.series.length ? points( site.series, 3, sparkWidth - 4, 4, 25 ) : [];
	const last = plotted[plotted.length - 1];

	/**
	 * Run a row control without also opening the drawer the row click opens.
	 *
	 * @param handler What the control does.
	 */
	const only = ( handler: () => void ) => ( event: React.MouseEvent ) => {
		event.stopPropagation();
		handler();
	};

	return (
		<div
			className={clsx( 'burst-network-row relative grid cursor-pointer items-center gap-x-4 gap-y-1.5 border-b border-gray-100 px-5 py-3 transition-colors hover:bg-gray-50 network-compact:min-h-11 network-compact:py-1.5', isOpen && 'is-open' )}
			role="row"
			style={{ gridTemplateColumns: gridCols }}
			onClick={() => onOpen( site.blog_id )}
		>
			<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right" role="cell">
				<div className="burst-network-site flex min-w-0 items-center gap-2.5">
					<span className="burst-network-fav grid size-7 shrink-0 place-items-center rounded-lg text-sm font-semibold ring-1 ring-gray-200 ring-inset network-compact:size-5.5 network-compact:text-xs [&:where(.burst-network-dhead_*)]:size-9 [&:where(.burst-network-dhead_*)]:text-base" aria-hidden="true">{site.name.charAt( 0 )}</span>
					<div className="burst-network-site-txt flex min-w-0 flex-col network-compact:flex-row network-compact:flex-wrap network-compact:items-baseline network-compact:gap-x-2 [&:where(.burst-network-prow-top_*)]:flex-auto [&:where(.burst-network-gcard-top_*)]:flex-auto">
						<button className="burst-network-site-name max-w-full truncate text-left text-sm font-semibold text-text-black hover:underline hover:underline-offset-2" onClick={only( () => onOpen( site.blog_id ) )}>
							{site.name}
						</button>
						<span className="burst-network-domain truncate text-xs text-text-gray-light">{site.domain}</span>
						{site.is_active && <LicenseNotice status={site.health.license} dashboardUrl={site.dashboard_url} />}
					</div>
					<SitePin blogId={site.blog_id} pinned={pinned} onTogglePin={onTogglePin} />
				</div>
			</div>

			<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right" role="cell">
				<div className="burst-network-health flex w-full min-w-0 items-center gap-3">
					<div className="burst-network-status flex min-w-0 flex-auto flex-col network-compact:flex-row network-compact:items-center network-compact:gap-2">
						<span className="burst-network-status-top flex items-center gap-1.5 text-sm font-semibold whitespace-nowrap">
							<StatusIcon status={status} />
							<span className={clsx( 'burst-network-stl [&:where(.burst-network-prow-health_*)]:font-semibold [&:where(.burst-network-prow-health_*)]:whitespace-nowrap [&:where(.burst-network-gcard-health_*)]:whitespace-nowrap', status.key )}>{status.label}</span>
						</span>
						{'' !== reason && (
							<span className={clsx( 'burst-network-reason truncate pl-5.5 text-xs text-text-gray network-compact:pl-0 [&.quiet]:text-text-gray-light', 'healthy' === status.key && 'quiet' )} title={reason}>
								{reason}
							</span>
						)}
					</div>

					{showIcons && site.is_active && ! site.is_stale && (
						<div className="burst-network-icons flex shrink-0 gap-0.5">
							{/* fallow-ignore-next-line complexity -- One button per health signal. */}
							{SIGNALS.map( ( key ) => {
								const signal = CHECK_DEFINITIONS[key];
								const value = site.health?.[key] ?? 'ok';
								const state = describeCheck({ key: key, state: value, tone: '' });

								return (
									<Tooltip key={key} content={
										<>
											<strong className="block font-semibold">{signal.title}</strong>
											<span className="block">{signal.description}</span>
											<span className="mt-1 block">{state.text || state.state}</span>
										</>
									}>
										<button
											className={clsx( 'burst-network-hi relative grid size-7 place-items-center rounded-lg text-gray-500 transition-colors hover:bg-gray-100 hover:text-text-gray', SIGNAL_TONE[key]?.[value] ?? '' )}
											aria-label={sprintf(

												/* translators: %1$s: health check name. %2$s: current health check state. */
												__( '%1$s: %2$s', 'burst-statistics' ),
												signal.title,
												state.state
											)}
											onClick={only( () => onOpen( site.blog_id, key ) )}
										>
											<Icon name={signal.icon} color="currentColor" className="burst-network-icon shrink-0" size={16} />
										</button>
									</Tooltip>
								);
							})}
						</div>
					)}

					{! site.is_active && (
						<button className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm', className: 'burst-network-failbtn inline-flex items-center gap-1.5 [&:where(.burst-network-prow_*)]:min-h-9 [&:where(.burst-network-prow_*)]:self-start' })} disabled={isPending} onClick={only( () => onActivate( site.blog_id ) )}>
							{__( 'Activate Burst', 'burst-statistics' )}
						</button>
					)}

					{site.is_active && site.is_stale && (
						<button className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm', className: 'burst-network-failbtn inline-flex items-center gap-1.5 [&:where(.burst-network-prow_*)]:min-h-9 [&:where(.burst-network-prow_*)]:self-start' })} disabled={isPending} onClick={only( () => onRetry( site.blog_id ) )}>
							<Icon name="sync" color="currentColor" className="burst-network-icon shrink-0" size={14} />
							{__( 'Retry', 'burst-statistics' )}
						</button>
					)}
				</div>
			</div>

			<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right r" role="cell">
				{hasData ? (
					<div className="burst-network-num flex flex-col items-end gap-0.5 network-compact:flex-row network-compact:items-baseline network-compact:gap-2">
						<span className="burst-network-num-v text-sm font-semibold text-text-black tabular-nums">{fullNumber( site.visitors as number )}</span>
						<ChangeChip change={site.change} withArrow />
					</div>
				) : (
					<span className="burst-network-nodata text-xs text-text-gray-light">{__( 'No data', 'burst-statistics' )}</span>
				)}
			</div>

			<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right" role="cell">
				<svg
					className="burst-network-spark block overflow-visible"
					width={sparkWidth}
					height={28}
					viewBox={`0 0 ${sparkWidth} 28`}
					role="img"
					aria-label={__( 'Daily visitors', 'burst-statistics' )}
				>
					{last ? (
						<>
							<path className="ln" d={smooth( plotted, 3, 25 )} />
							<circle
								className={clsx( 'dot', 'down' === site.health?.tracking ? 'bad' : dir )}
								cx={last[0].toFixed( 1 )}
								cy={last[1].toFixed( 1 )}
								r="3"
							/>
						</>
					) : (
						<line className="base" x1="2" x2={sparkWidth} y1="24" y2="24" />
					)}
				</svg>
			</div>

			{showPageviews && (
				<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right r" role="cell">
					{hasData && <span className="burst-network-num-m text-sm text-text-gray tabular-nums">{fullNumber( site.pageviews as number )}</span>}
				</div>
			)}
			{showSessions && (
				<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right r" role="cell">
					{hasData && <span className="burst-network-num-m text-sm text-text-gray tabular-nums">{fullNumber( site.sessions as number )}</span>}
				</div>
			)}

			<div className="burst-network-cell flex min-w-0 items-center [&.r]:justify-end [&.r]:text-right r" role="cell">
				<Tooltip content={__( 'Open the Burst dashboard for this site.', 'burst-statistics' )}>
					<a
						className="burst-network-rowact grid size-7.5 place-items-center rounded-lg text-text-gray-light transition-colors hover:bg-gray-100 hover:text-text-black"
						href={site.dashboard_url}
						onClick={( event ) => event.stopPropagation()}
						aria-label={__( 'Open site dashboard', 'burst-statistics' )}
					>
						<Icon name="external-link" color="currentColor" className="burst-network-icon shrink-0" size={16} />
					</a>
				</Tooltip>
			</div>

			{'' !== nextStep && (
				<div className="burst-network-next col-start-2 col-end-[-1] mt-1 flex items-center gap-3 rounded-lg bg-gray-100 px-3 py-2.5 text-sm text-text-gray [&>span]:min-w-0 [&>span]:flex-auto">
					<Icon name="chevron-right" color="currentColor" className="burst-network-icon shrink-0" size={16} />
					<span>
						<b>{__( 'Next step:', 'burst-statistics' )}</b> {nextStep}
					</span>
					<button className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm', className: 'burst-network-btn inline-flex items-center gap-2' })} onClick={only( () => onOpen( site.blog_id, signalOf( site ) ) )}>
						{__( 'View details', 'burst-statistics' )}
					</button>
				</div>
			)}
		</div>
	);
};

export default SiteRow;
