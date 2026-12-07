import { memo, useMemo } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNavigate } from '@tanstack/react-router';
import useLicenseData from '@/hooks/useLicenseData';
import Tooltip from '@/components/Common/Tooltip';
import { getBarEnd, getDowntimeMinutesForTick, getDowntimeTick } from './getDowntimeTick';
import { shouldShowRecoveryTick } from './shouldShowRecoveryTick';
import { needsUptimeAction } from './needsUptimeAction';
import { getUptimeStatusView } from '@/components/Fields/getUptimeStatusView';
import { hasConfirmedEmail } from '@/components/Fields/hasConfirmedEmail';
import { hasPendingEmail } from '@/components/Fields/hasPendingEmail';
import { ALERT_PANEL_CLASS } from '@/components/Common/alertPanelClass';
import CommunityComparisonIndicator from '@/components/Common/CommunityComparisonIndicator';
import useIsCommunitySharingEnabled from '@/hooks/useIsCommunitySharingEnabled';
import { getUptimeComparison } from '@/utils/communityComparison';

const formatIncidentDate = ( ts ) => {
	if ( ! ts ) {
		return '';
	}
	const date = new Date( 'number' === typeof ts && 1e11 > ts ? ts * 1000 : ts );
	const month = date.toLocaleDateString( undefined, { month: 'short', day: 'numeric' });
	const time = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false });
	return `${month}, ${time}`;
};

const formatIncidentTime = ( ts ) => {
	if ( ! ts ) {
		return '';
	}
	const date = new Date( 'number' === typeof ts && 1e11 > ts ? ts * 1000 : ts );
	return date.toLocaleTimeString([], {
		hour: '2-digit',
		minute: '2-digit'
	});
};

const formatFullDateTime = ( ts ) => {
	if ( ! ts ) {
		return '';
	}
	const date = new Date( 'number' === typeof ts && 1e11 > ts ? ts * 1000 : ts );
	return date.toLocaleString( undefined, {
		month: 'short',
		day: 'numeric',
		year: 'numeric',
		hour: '2-digit',
		minute: '2-digit'
	});
};

// fallow-ignore-next-line complexity
const getIncidentMinutes = ( inc ) => {
	if ( inc?.durationMinutes && 0 < inc.durationMinutes ) {
		return inc.durationMinutes;
	}
	if ( inc?.start ) {
		const startMs = 'number' === typeof inc.start && 1e11 > inc.start ? inc.start * 1000 : new Date( inc.start ).getTime();
		const endMs = inc.end ? ( 'number' === typeof inc.end && 1e11 > inc.end ? inc.end * 1000 : new Date( inc.end ).getTime() ) : Date.now();
		if ( endMs > startMs ) {
			return Math.round( ( endMs - startMs ) / 60000 );
		}
	}
	return 0;
};

// fallow-ignore-next-line complexity
const formatIncidentDuration = ( minutes ) => {
	if ( ! minutes || 0 >= minutes ) {
		return '';
	}
	if ( 60 > minutes ) {
		return `${minutes} min`;
	}
	const hours = Math.floor( minutes / 60 );
	const remainingMinutes = minutes % 60;
	if ( 24 > hours ) {
		return remainingMinutes ? `${hours} h ${remainingMinutes} min` : `${hours} h`;
	}
	const days = Math.floor( hours / 24 );
	const remainingHours = hours % 24;
	return remainingHours ? `${days} d ${remainingHours} h` : `${days} d`;
};

// fallow-ignore-next-line complexity
const renderIncidentTooltip = ( inc ) => {
	const minutes = getIncidentMinutes( inc );
	const durationText = formatIncidentDuration( minutes );
	const causeText = inc.cause || __( 'Outage', 'burst-statistics' );
	const isOngoing = ! inc.end;
	const isMajor = ( minutes && 60 <= minutes ) || isOngoing;

	return (
		<div className="flex flex-col gap-1.5 p-1 text-xs text-left min-w-[200px]">
			<div className="flex items-center gap-1.5 font-semibold text-text-black">
				<span
					className={`inline-block h-2 w-2 rounded-full shrink-0 ${
						isMajor ? 'bg-red' : 'bg-orange'
					}`}
					aria-hidden="true"
				/>
				<span className="truncate">{causeText}</span>
			</div>
			<div className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-[11px] text-text-gray">
				{durationText && (
					<>
						<span className="font-medium text-text-black">{__( 'Duration:', 'burst-statistics' )}</span>
						<span className="font-semibold text-text-black">{durationText}</span>
					</>
				)}
				{inc.start && (
					<>
						<span className="font-medium text-text-black">{__( 'Started:', 'burst-statistics' )}</span>
						<span>{formatFullDateTime( inc.start )}</span>
					</>
				)}
				{inc.end ? (
					<>
						<span className="font-medium text-text-black">{__( 'Resolved:', 'burst-statistics' )}</span>
						<span>{formatFullDateTime( inc.end )}</span>
					</>
				) : (
					<>
						<span className="font-medium text-text-black">{__( 'Status:', 'burst-statistics' )}</span>
						<span className="text-red font-semibold">{__( 'Ongoing', 'burst-statistics' )}</span>
					</>
				)}
			</div>
		</div>
	);
};

/**
 * Tooltip for a day the service reports downtime for, as one translated sentence.
 *
 * @param {string} dateLabel Date of the day.
 * @param {number} minutes   Whole minutes of downtime.
 * @return {string} The tooltip.
 */
const getDowntimeTooltip = ( dateLabel, minutes ) => {
	if ( 60 > minutes ) {
		return sprintf(

			/* translators: 1: date, 2: number of minutes */
			_n( '%1$s: down for %2$d minute', '%1$s: down for %2$d minutes', minutes, 'burst-statistics' ),
			dateLabel,
			minutes
		);
	}
	const hours = Math.round( minutes / 60 );
	return sprintf(

		/* translators: 1: date, 2: number of hours */
		_n( '%1$s: down for about %2$d hour', '%1$s: down for about %2$d hours', hours, 'burst-statistics' ),
		dateLabel,
		hours
	);
};

const UptimeFooter = memo(

	/**
	 * Uptime state at the bottom of the Today block: status line, 30-day bar and recent outages.
	 *
	 * @param {Object}                  props        Component props.
	 * @param {Object<string, unknown>} props.uptime Uptime status from the today endpoint (`Uptime::get_status()`).
	 * @return {JSX.Element|null} The footer, or null when there is nothing to show.
	 */
	// fallow-ignore-next-line complexity
	({ uptime }) => {
	const navigate = useNavigate();
	const { isLicenseValid } = useLicenseData();
	const isSharingEnabled = useIsCommunitySharingEnabled();

	const status = uptime?.status ?? 'off';
	const isPro = Boolean( 'pro' === uptime?.tier || isLicenseValid );
	const canManage = uptime?.canManage ?? true;
	const incidents = useMemo( () => ( Array.isArray( uptime?.incidents ) ? uptime.incidents : []), [ uptime?.incidents ]);
	const dailyDowntime = useMemo( () => ( Array.isArray( uptime?.dailyDowntime ) ? uptime.dailyDowntime : []), [ uptime?.dailyDowntime ]);

	const handleGoSettings = () => {
		navigate({ to: '/settings/notifications' });
	};

	// 30 days ticks calculation
	const ticks = useMemo( () => {
		const showsHistory = [ 'good', 'warn', 'bad', 'down' ].includes( status );
		if ( ! showsHistory ) {
			return Array.from({ length: 30 }, () => ({ h: 6, bgClass: 'bg-gray-300', tooltip: '' }) );
		}

		const now = Date.now();
		const oneDayMs = 86400 * 1000;
		const barEnd = getBarEnd( uptime?.dailyDowntimeAt, now );

		// fallow-ignore-next-line complexity
		const days = Array.from({ length: 30 }, ( _, index ) => {

			// 24-hour periods ending at the service's day boundary, oldest first, so incidents and the daily summary
			// share their days. Starting a period at now had put today's outages under yesterday's date.
			const dayEnd = barEnd - ( 29 - index ) * oneDayMs;
			const dayStart = dayEnd - oneDayMs;
			const dayDate = new Date( dayEnd );
			const dateLabel = dayDate.toLocaleDateString( undefined, { month: 'short', day: 'numeric' });

			if ( 'down' === status && 29 === index ) {
				return {
					h: 16,
					bgClass: 'bg-red',
					tooltip: `${dateLabel}: ${__( 'Site currently not responding', 'burst-statistics' )}`
				};
			}

			// fallow-ignore-next-line complexity
			const dayIncidents = incidents.filter( ( inc ) => {
				const incStart = 'number' === typeof inc?.start && 1e11 > inc.start ? inc.start * 1000 : ( inc?.start ? new Date( inc.start ).getTime() : 0 );
				const incEnd = inc?.end ? ( 'number' === typeof inc.end && 1e11 > inc.end ? inc.end * 1000 : new Date( inc.end ).getTime() ) : now;
				return incStart <= dayEnd && incEnd >= dayStart;
			});

			if ( 0 < dayIncidents.length ) {

				// The service sends a duration text, not minutes, so read it through getIncidentMinutes() as the tooltip does.
				const hasMajor = dayIncidents.some( ( inc ) => 60 <= ( getIncidentMinutes( inc ) || 0 ) || ! inc.end );
				const totalMinutes = dayIncidents.reduce( ( sum, inc ) => sum + ( getIncidentMinutes( inc ) || 0 ), 0 );
				const durationLabel = formatIncidentDuration( totalMinutes ) || sprintf(

					/* translators: %d: number of minutes */
					__( '%d min', 'burst-statistics' ),
					totalMinutes
				);
				const tooltip = `${dateLabel}: ${dayIncidents.length} ${1 === dayIncidents.length ? __( 'outage', 'burst-statistics' ) : __( 'outages', 'burst-statistics' )} (${durationLabel})`;
				return {
					h: 16,
					bgClass: hasMajor ? 'bg-red' : 'bg-orange',
					tooltip,
					hasDowntime: true
				};
			}

			// The incident list is Pro-only; the daily summary covers both tiers, so a Free bar shows outages too.
			const downtimeTick = getDowntimeTick( getDowntimeMinutesForTick( dailyDowntime, uptime?.dailyDowntimeAt, index, now ) );
			if ( downtimeTick ) {
				return { h: 16, bgClass: downtimeTick.bgClass, tooltip: getDowntimeTooltip( dateLabel, downtimeTick.minutes ), hasDowntime: true };
			}

			if ( 'bad' === status ) {
				return { h: 16, bgClass: 'bg-red', tooltip: `${dateLabel}: ${__( 'Major downtime', 'burst-statistics' )}` };
			}

			if ( 'warn' === status ) {
				return { h: 16, bgClass: 'bg-orange', tooltip: `${dateLabel}: ${__( 'Degraded uptime', 'burst-statistics' )}` };
			}

			// The dark theme maps primary-200 to a dim green that disappears on the dark card, so it steps up to 400.
			return { h: 6, bgClass: 'bg-primary-200 dark:bg-primary-400', tooltip: `${dateLabel}: 100% uptime` };
		});

		// A warn or bad status colours every day, so only a tick built from real downtime counts.
		if ( ! shouldShowRecoveryTick( status, Boolean( days[ days.length - 1 ]?.hasDowntime ) ) ) {
			return days;
		}
		return [ ...days, { h: 16, bgClass: 'bg-primary', tooltip: __( 'Online again', 'burst-statistics' ) } ];
	}, [ status, incidents, dailyDowntime, uptime?.dailyDowntimeAt ]);

	// If prompt state (off or clone)
	if ( 'off' === status || 'clone' === status ) {
		if ( ! canManage && 'off' === status ) {
			return null;
		}

		const isClone = 'clone' === status;
		const promptTitle = isClone ?
			sprintf(

				/* translators: %s: original site URL */
				__( 'This is a copy of %s', 'burst-statistics' ),
				uptime?.registeredUrl || 'original site'
			) :
			__( 'Uptime', 'burst-statistics' );

		let promptText = isPro ?
			__( 'Get an email when your site goes down. Checked every 5 minutes.', 'burst-statistics' ) :
			__( 'Get an email when your site goes down. Free, checked every 20 minutes.', 'burst-statistics' );
		if ( isClone ) {
			promptText = canManage ?
				__( 'Monitoring stays on the original site.', 'burst-statistics' ) :
				__( 'Monitoring runs on the original site.', 'burst-statistics' );
		}

		const promptBtn = isClone ?
			__( 'Enable again', 'burst-statistics' ) :
			__( 'Enable', 'burst-statistics' );

		// Same layout as the active footer, with an empty 30-day bar, so the
		// prompt previews the feature and the card keeps its height on enable.
		return (
			<footer className="flex flex-col gap-1.5 border-t border-gray-200 dark:border-gray-700/60 px-5 py-2.5 text-xs text-text-black">
				<div className="flex items-center gap-2">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" className="text-text-gray shrink-0" aria-hidden="true">
						<circle cx="12" cy="12" r="10" />
						<path d="M12 7v5l3 2" />
					</svg>
					<span className="min-w-0 truncate font-semibold">{promptTitle}</span>
					{! isClone && (
						<span className="text-text-gray">{__( 'Off', 'burst-statistics' )}</span>
					)}
					{canManage && (
						<button
							type="button"
							onClick={handleGoSettings}
							className="ml-auto shrink-0 cursor-pointer rounded bg-primary-700 px-3 py-1 font-medium text-white hover:bg-primary-800 transition-colors"
						>
							{promptBtn}
						</button>
					)}
				</div>
				<div aria-hidden="true" className="flex h-4 items-end gap-[2px]">
					{ticks.map( ( t, i ) => (
						<span
							key={i}
							className={`min-w-0 flex-1 rounded-[1px] ${t.bgClass}`}

							// Fade in from the left: history that has yet to be recorded.
							style={{ height: `${t.h}px`, opacity: 0.35 + ( 0.65 * i ) / ( ticks.length - 1 ) }}
						/>
					) )}
				</div>
				<p className="m-0 text-text-gray">{promptText}</p>
			</footer>
		);
	}

	// Active status configurations
	const title = 'down' === status ?
		__( 'Not responding', 'burst-statistics' ) :
		( 'checking' === status ?
			__( 'Checking your site', 'burst-statistics' ) :
			( 'blocked' === status ?
				__( 'Can\'t check your site', 'burst-statistics' ) :
				__( 'Uptime', 'burst-statistics' ) ) );

	const titleClass = 'down' === status ? 'text-red' : 'text-text-black';
	const hasMeasuredUptime = [ 'good', 'warn', 'bad' ].includes( status );
	const range = hasMeasuredUptime ? '30 days' : '';

	// Only next to a percentage that can be compared: the other states show a duration, and a monitor
	// younger than 30 days is measured since it started, so the server sends no percentage for it.
	const communityComparison = hasMeasuredUptime && 'number' === typeof uptime?.benchmarkPercent ?
		getUptimeComparison( isSharingEnabled, window.burst_settings?.community_data, uptime.benchmarkPercent ) :
		null;

	const latestIncident = incidents[0] || {};
	let value = uptime?.uptimePercent || '';
	if ( 'down' === status ) {
		value = latestIncident.durationMinutes ? formatIncidentDuration( latestIncident.durationMinutes ) : '';
	}

	let valueClass = 'text-primary';
	if ( 'warn' === status ) {
		valueClass = 'text-orange';
	} else if ( 'bad' === status || 'down' === status ) {
		valueClass = 'text-red';
	} else if ( 'checking' === status || 'blocked' === status ) {
		valueClass = 'text-text-gray';
	}

	let detail = '';
	if ( 'checking' === status ) {
		const { intervalMinutes } = getUptimeStatusView( uptime?.checkInterval, status, isPro );
		const firstResult = sprintf(

			/* translators: %d: minutes until the first check result */
			_n( 'First result within %d minute.', 'First result within %d minutes.', intervalMinutes, 'burst-statistics' ),
			intervalMinutes
		);

		// Only while an address waits for its link: the settings page shows the same state.
		detail = hasPendingEmail( uptime ) ?
			`${firstResult} ${__( 'Confirm your address from the email we sent.', 'burst-statistics' )}` :
			firstResult;
	} else if ( 'blocked' === status ) {
		detail = __( 'Your host or firewall blocks our checks, so no alerts can go out.', 'burst-statistics' );
	} else if ( 'down' === status ) {
		const startTimeStr = formatIncidentTime( latestIncident.start );
		const sinceText = startTimeStr ? sprintf(

			/* translators: %s: formatted start time */
			__( 'Since %s.', 'burst-statistics' ),
			startTimeStr
		) : '';
		const causeText = latestIncident.cause ? `${latestIncident.cause}.` : '';

		// The service may hold back an email (no confirmed address, or one already sent for a recent outage), so this
		// says where alerts go rather than claiming one was sent, as the Website status block does. Users who cannot
		// manage the monitor get no address list, so for them it says nothing about addresses.
		let alertText = '';
		if ( canManage ) {
			alertText = hasConfirmedEmail( uptime ) ?
				__( 'Alerts go to your confirmed addresses.', 'burst-statistics' ) :
				__( 'No alert can be sent until an address is confirmed.', 'burst-statistics' );
		}
		detail = [ sinceText, causeText, alertText ].filter( Boolean ).join( ' ' );
	} else if ( ! isPro ) {
		detail = __( 'Checked every 20 minutes', 'burst-statistics' );
	}

	// A healthy monitor gets no settings link: the menu reaches the settings, and a link on every state is clutter.
	const showAction = canManage && needsUptimeAction( status, uptime );

	// The link needs a reason next to it. A failed registration replaces the "first result" promise, which would
	// never come true, and sits beside the outage or blocked text otherwise; a monitor with results but no confirmed
	// address says why no alert would go out. Every sentence carries its own period, so translations join cleanly.
	if ( showAction && uptime?.registerError ) {
		detail = 'checking' === status ? uptime.registerError : [ detail, uptime.registerError ].filter( Boolean ).join( ' ' );
	} else if ( showAction && [ 'good', 'warn', 'bad' ].includes( status ) ) {
		const interval = isPro ? '' : __( 'Checked every 20 minutes.', 'burst-statistics' );
		detail = [ interval, __( 'No alert can be sent until an address is confirmed.', 'burst-statistics' ) ].filter( Boolean ).join( ' ' );
	}
	const proIncidents = ( isPro && 'down' !== status ) ? incidents : [];
	const bgColor = 'down' === status ? ALERT_PANEL_CLASS : 'border-gray-200 dark:border-gray-700/60 bg-transparent';

	return (
		<footer className={`flex flex-col gap-1.5 border-t px-5 py-2.5 text-xs text-text-black ${bgColor}`}>
			<div className="flex items-center gap-2">
				{'good' === status && (
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" className="text-primary shrink-0" aria-hidden="true">
						<circle cx="12" cy="12" r="10" />
						<path d="m8 12 3 3 5-6" />
					</svg>
				)}
				{'warn' === status && (
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" className="text-orange shrink-0" aria-hidden="true">
						<path d="M12 3 2 21h20L12 3Z" />
						<path d="M12 10v5" />
						<path d="M12 18h.01" />
					</svg>
				)}
				{( 'bad' === status || 'down' === status ) && (
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" className="text-red shrink-0" aria-hidden="true">
						<circle cx="12" cy="12" r="10" />
						<path d="m9 9 6 6" />
						<path d="m15 9-6 6" />
					</svg>
				)}
				{( 'checking' === status || 'blocked' === status ) && (
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" className="text-text-gray shrink-0" aria-hidden="true">
						<circle cx="12" cy="12" r="10" />
						<path d="M12 7v5l3 2" />
					</svg>
				)}

				<span className={`font-semibold ${titleClass}`}>
					{title}
				</span>

				{range && (
					<span className="text-text-gray">{range}</span>
				)}

				{( value || communityComparison ) && (
					<span className="ml-auto flex items-center gap-1.5">
						{communityComparison && (
							<CommunityComparisonIndicator comparison={ communityComparison } />
						)}
						{value && (
							<strong className={`font-bold ${valueClass}`}>
								{value}
							</strong>
						)}
					</span>
				)}

			</div>

			{'blocked' !== status && (
				<div role="img" aria-label={__( 'Uptime per day for the last 30 days', 'burst-statistics' )} className="flex h-4 items-end gap-[2px]">
					{ticks.map( ( t, i ) => (
						<Tooltip key={i} content={t.tooltip} delayDuration={100}>
							<span
								className={`min-w-0 flex-1 rounded-[1px] cursor-pointer transition-opacity hover:opacity-80 ${t.bgClass}`}
								style={{ height: `${t.h}px` }}
							/>
						</Tooltip>
					) )}
				</div>
			)}

			{( detail || showAction ) && (
				<p className="m-0 text-text-gray">
					{detail}
					{showAction && (
						<>
							{detail && ' '}
							<button
								type="button"
								onClick={handleGoSettings}
								className="cursor-pointer border-0 bg-transparent p-0 font-semibold text-primary-700 underline hover:text-primary-800"
							>
								{__( 'Fix in settings', 'burst-statistics' )}
							</button>
						</>
					)}
				</p>
			)}

			{0 < proIncidents.length && (

				// A visible label: without it a past outage under the bar reads as the current state of the site.
				<section aria-labelledby="burst-uptime-recent-outages" className="mt-1">
					<p id="burst-uptime-recent-outages" className="m-0 text-text-gray-light">{__( 'Recent outages', 'burst-statistics' )}</p>
					<ul className="m-0 list-none p-0 text-text-gray">
						{proIncidents.slice( 0, 2 ).map( ( inc, idx ) => (
							<li key={idx} className="group cursor-pointer rounded px-1 -mx-1 transition-colors hover:bg-gray-100/60 dark:hover:bg-gray-800/40">
								<Tooltip content={renderIncidentTooltip( inc )} delayDuration={150}>
									<div className="grid grid-cols-[auto_auto_minmax(0,1fr)] items-center gap-2 py-0.5">
										<span className="whitespace-nowrap">{formatIncidentDate( inc.start )}</span>
										<span className="font-semibold text-text-black whitespace-nowrap">
											{formatIncidentDuration( getIncidentMinutes( inc ) )}
										</span>
										<span className="truncate group-hover:text-text-black">{inc.cause || __( 'Outage', 'burst-statistics' )}</span>
									</div>
								</Tooltip>
							</li>
						) )}
					</ul>
				</section>
			)}
		</footer>
	);
});

UptimeFooter.displayName = 'UptimeFooter';

export default UptimeFooter;
