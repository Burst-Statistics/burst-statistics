import { getButtonClasses } from '@/components/Inputs/buttonUtils';
import { __, sprintf } from '@wordpress/i18n';
import { useQuery } from '@tanstack/react-query';
import clsx from 'clsx';

import { getSiteDetail, type SiteRow } from './api';
import Icon from '@/utils/Icon';
import { direction, changeLabel } from './spark';
import SiteDrawerChart from './SiteDrawerChart';
import SiteDrawerBars from './SiteDrawerBars';
import { statusOf, reasonOf } from './status';
import { CHECK_DEFINITIONS, describeCheck } from './checks';
import { fullNumber } from './format';
import LicenseNotice from './LicenseNotice';

/**
 * The summary sentence: the change, then the health reason.
 *
 * @param site The site's row.
 */
// fallow-ignore-next-line complexity -- One sentence per state; the health facts come from status.ts.
const summaryOf = ( site: SiteRow ): string => {
	if ( ! site.is_active ) {
		return __( 'Burst is installed on the network but not active on this site.', 'burst-statistics' );
	}
	const reason = reasonOf( site );

	if ( null === site.change ) {
		return '' === reason ?
			__( 'This site is new. Trends appear after four weeks of history.', 'burst-statistics' ) :
			`${reason}.`;
	}

	const percent = Math.abs( Math.round( site.change * 100 ) );
	const dir = direction( site.change );
	const change = 'up' === dir ?
		sprintf( /* translators: %d: percent. */ __( 'Visitors up %d%% compared with the previous period.', 'burst-statistics' ), percent ) :
		( 'down' === dir ?
			sprintf( /* translators: %d: percent. */ __( 'Visitors down %d%% compared with the previous period.', 'burst-statistics' ), percent ) :
			__( 'Visitors steady compared with the previous period.', 'burst-statistics' ) );

	return '' === reason ? change : `${change} ${reason}.`;
};

type Props = {
	site: SiteRow | null;
	rangeKey: string;
	rangeLabel: string;
	focus: string;
	pinned: boolean;
	isPending: boolean;
	onClose: () => void;
	onActivate: ( blogId: number ) => void;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * The detail drawer of one site.
 *
 * The figures at the top come from the row the user clicked, so they match the
 * list exactly. The chart, pages, sources and checks are fetched for this one
 * site when the drawer opens.
 *
 * @param props             Component props.
 * @param props.site        The site to show, or null when closed.
 * @param props.rangeKey    The range the list is showing.
 * @param props.rangeLabel  That range's name.
 * @param props.focus       A check to highlight, when opened from one.
 * @param props.pinned      Whether this user pinned the site.
 * @param props.isPending   Whether an action on this site is running.
 * @param props.onClose     Close the drawer.
 * @param props.onActivate  Activate Burst on the site.
 * @param props.onTogglePin Pin or unpin the site.
 */
// fallow-ignore-next-line complexity -- Composes the drawer sections.
const SiteDrawer = ({ site, rangeKey, rangeLabel, focus, pinned, isPending, onClose, onActivate, onTogglePin }: Props ) => {
	const isOpen = null !== site;

	const { data: detail, isLoading } = useQuery({
		queryKey: [ 'burst-network-site', site?.blog_id, rangeKey ],
		queryFn: () => getSiteDetail( site?.blog_id as number, rangeKey ),
		enabled: isOpen && !! site?.is_active
	});

	const status = site ? statusOf( site ) : null;

	const metrics = site ? [
		{ label: __( 'Visitors', 'burst-statistics' ), value: site.visitors, change: site.change },
		{ label: __( 'Pageviews', 'burst-statistics' ), value: site.pageviews, change: site.pageviews_change },
		{ label: __( 'Sessions', 'burst-statistics' ), value: site.sessions, change: site.sessions_change }
	] : [];

	return (
		<>
			<div className={clsx( 'burst-network-scrim pointer-events-none fixed inset-x-0 top-8 bottom-0 z-overlay bg-black/15 opacity-0 transition-opacity duration-300 network-tablet:top-11.5 network-phone:top-11.5', isOpen && 'is-open' )} onClick={onClose} aria-hidden="true" />
			<aside className={clsx( 'burst-network-drawer fixed top-8 right-0 bottom-0 z-drawer flex w-135 max-w-full translate-x-[104%] flex-col overflow-y-auto overscroll-contain border-l border-gray-200 bg-white shadow-xl transition-transform duration-300 network-tablet:top-11.5 network-tablet:w-120 network-phone:top-11.5 network-phone:w-full network-phone:border-l-0', isOpen && 'is-open' )} aria-label={__( 'Site details', 'burst-statistics' )} aria-hidden={! isOpen}>
				{site && status && (
					<>
						<div className="burst-network-dhead sticky top-0 z-10 flex flex-col gap-3.5 border-b border-gray-100 bg-white px-6 pt-5 pb-4">
							<div className="burst-network-dhead-row flex items-center gap-3">
								<span className="burst-network-fav grid size-7 shrink-0 place-items-center rounded-lg text-sm font-semibold ring-1 ring-gray-200 ring-inset network-compact:size-5.5 network-compact:text-xs [&:where(.burst-network-dhead_*)]:size-9 [&:where(.burst-network-dhead_*)]:text-base" aria-hidden="true">{site.name.charAt( 0 )}</span>
								<div className="burst-network-site-txt flex min-w-0 flex-col network-compact:flex-row network-compact:flex-wrap network-compact:items-baseline network-compact:gap-x-2 [&:where(.burst-network-prow-top_*)]:flex-auto [&:where(.burst-network-gcard-top_*)]:flex-auto">
									<h2 className="burst-network-dtitle text-lg! font-semibold! tracking-tight! text-text-black">{site.name}</h2>
									<span className="burst-network-domain truncate text-sm text-text-gray-light">{site.domain}</span>
								</div>
								<button className="burst-network-dclose ml-auto grid size-8.5 shrink-0 place-items-center rounded-lg text-text-gray hover:bg-gray-100 hover:text-text-black" onClick={onClose} aria-label={__( 'Close details', 'burst-statistics' )}>
									<Icon name="close" color="currentColor" className="burst-network-icon shrink-0" size={16} />
								</button>
							</div>
							<div className="burst-network-dactions flex flex-wrap gap-2">
								<a className={getButtonClasses({ btnVariant: 'primary', size: 'sm', className: 'burst-network-btn inline-flex items-center gap-2' })} href={site.dashboard_url}>
									{__( 'Open site dashboard', 'burst-statistics' )}
									<Icon name="external-link" color="currentColor" className="burst-network-icon shrink-0" size={14} />
								</a>
								<a className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm' })} href={site.url}>{__( 'Visit site', 'burst-statistics' )}</a>
								<button className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm', className: 'burst-network-btn inline-flex items-center gap-2' })} aria-pressed={pinned} onClick={() => onTogglePin( site.blog_id, ! pinned )}>
									<Icon name="pin" color="currentColor" className="burst-network-icon shrink-0" size={14} />
									{pinned ? __( 'Pinned', 'burst-statistics' ) : __( 'Pin', 'burst-statistics' )}
								</button>
							</div>
						</div>

						<div className="burst-network-dbody flex flex-col gap-7 px-6 pt-5 pb-10">
							{site.is_active && detail && <LicenseNotice status={detail.license_status} dashboardUrl={detail.dashboard} />}
							<p className="burst-network-dsummary text-sm! leading-relaxed! text-text-gray!">
								<span className={clsx( 'burst-network-stl font-semibold [&:where(.burst-network-prow-health_*)]:font-semibold [&:where(.burst-network-prow-health_*)]:whitespace-nowrap [&:where(.burst-network-gcard-health_*)]:whitespace-nowrap', status.key )}>{status.label}.</span>{' '}
								{summaryOf( site )}
							</p>

							{site.is_active && null !== site.visitors && (
								<div>
									<div className="burst-network-dmetrics grid grid-cols-3 gap-4">
										{metrics.map( ( metric ) => (
											<div key={metric.label} className="burst-network-dmetric [&>.v]:my-0.5 [&>.v]:text-2xl [&>.v]:font-semibold [&>.v]:tracking-tight [&>.v]:tabular-nums first:[&>.v]:text-3xl">
												<div className="burst-network-label flex items-center gap-1.5 text-sm font-medium text-text-gray">{metric.label}</div>
												<div className="v">{fullNumber( metric.value ?? 0 )}</div>
												<span className={clsx( 'burst-network-chg inline-flex items-center gap-1 text-sm font-semibold whitespace-nowrap tabular-nums [&.small]:text-xs', 'small', direction( metric.change ) )}>
													{null === metric.change ? __( 'New', 'burst-statistics' ) : changeLabel( metric.change )}
												</span>
											</div>
										) )}
									</div>

									{detail && (
										<div className="burst-network-dchart mt-5 [&>svg]:block [&>svg]:h-auto [&>svg]:w-full [&>svg]:overflow-visible">
											<SiteDrawerChart current={detail.chart.current} previous={detail.chart.previous} start={detail.range.start} />
											<div className="burst-network-netchart-legend mt-1.5 flex flex-wrap gap-4 text-xs text-text-gray-light">
												<span className="burst-network-key inline-flex items-center gap-1.5"><i />{rangeLabel}</span>
												<span className="burst-network-key inline-flex items-center gap-1.5"><i className="prev" />{__( 'Previous period', 'burst-statistics' )}</span>
											</div>
										</div>
									)}
								</div>
							)}

							{site.is_active && detail && (
								<div className="burst-network-dlists grid grid-cols-2 gap-6 network-phone:grid-cols-1">
										<SiteDrawerBars
										title={__( 'Top pages', 'burst-statistics' )}
										unit={__( 'Pageviews', 'burst-statistics' )}
										rows={detail.top_pages.map( ( page ) => ({ label: page.label, n: page.pageviews }) )}
									/>
										<SiteDrawerBars
										title={__( 'Top sources', 'burst-statistics' )}
										unit={__( 'Visitors', 'burst-statistics' )}
										rows={detail.sources.map( ( source ) => ({ label: source.label, n: source.visitors }) )}
									/>
								</div>
							)}

							{! site.is_active && (
								<div className="burst-network-dinactive flex flex-col items-start gap-3 rounded-lg border border-dashed border-gray-200 p-6 text-text-gray">
									<b>{__( 'Burst is not active on this site', 'burst-statistics' )}</b>
									<span>{__( 'This site has no statistics yet. Activate Burst here, or network activate it to cover every site.', 'burst-statistics' )}</span>
									<button className={getButtonClasses({ btnVariant: 'primary', size: 'sm', className: 'burst-network-btn inline-flex items-center gap-2' })} disabled={isPending} onClick={() => onActivate( site.blog_id )}>
										{__( 'Activate Burst', 'burst-statistics' )}
									</button>
								</div>
							)}

							{site.is_active && (
								<section aria-label={__( 'Health checks', 'burst-statistics' )}>
									<div className="burst-network-dsec-h mb-3 flex items-baseline justify-between gap-3 [&>.s]:text-xs [&>.s]:text-text-gray-light">
										<h3 className="burst-network-h2 text-base! font-semibold! text-text-black">
											{'healthy' === status.key ? __( 'All checks pass', 'burst-statistics' ) : __( 'Health checks', 'burst-statistics' )}
										</h3>
									</div>

									{isLoading && <p className="burst-network-check-txt mt-1! text-sm! leading-normal! text-text-gray!">{__( 'Loading checks…', 'burst-statistics' )}</p>}

									<div className="burst-network-checks flex flex-col overflow-hidden rounded-lg border border-gray-200">
										{/* fallow-ignore-next-line complexity -- One row per health check; the branches pick the icon. */}
										{( detail?.checks ?? []).map( ( check ) => {
											const { state, text } = describeCheck( check );
											const definition = CHECK_DEFINITIONS[check.key];

											return (
												<div key={check.key} className={clsx( 'burst-network-check grid grid-cols-[32px_minmax(0,1fr)] gap-3 border-t border-gray-100 px-4 py-3.5 transition-colors first:border-t-0', focus === check.key && 'is-focus' )}>
													<span className={clsx( 'burst-network-check-ic grid size-8 place-items-center rounded-lg bg-gray-100 text-text-gray', check.tone )} aria-hidden="true">
														{definition && <Icon name={definition.icon} color="currentColor" className="burst-network-icon shrink-0" size={16} />}
													</span>
													<div>
														<div className="burst-network-check-top flex items-center justify-between gap-2">
															<span className="burst-network-check-name text-sm font-semibold">{definition?.title ?? check.key}</span>
															<span className={clsx( 'burst-network-pill inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', check.tone )}>{state}</span>
														</div>
														{'' !== text && <p className="burst-network-check-txt mt-1! text-sm! leading-normal! text-text-gray!">{text}</p>}
														{( 'bad' === check.tone || 'warn' === check.tone ) && (
															<div className="burst-network-check-act mt-2.5">
																<a className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm' })} href={site.dashboard_url}>{__( 'Open site dashboard', 'burst-statistics' )}</a>
															</div>
														)}
													</div>
												</div>
											);
										})}
									</div>
								</section>
							)}
						</div>
					</>
				)}
			</aside>
		</>
	);
};

export default SiteDrawer;
