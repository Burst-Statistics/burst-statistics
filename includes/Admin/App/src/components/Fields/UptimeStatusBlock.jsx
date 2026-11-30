import { __, sprintf } from '@wordpress/i18n';
import { formatUnixToTime } from '@/utils/formatting';
import UptimeAllowLink from './UptimeAllowLink';
import UptimeProUpsell from './UptimeProUpsell';
import UptimeStatusIcon from './UptimeStatusIcon';
import { getMinutesAgo, getNextCheckAt, parseCheckTime } from './uptimeCheckTimes';
import { getUptimeStatusView } from './getUptimeStatusView';
import { hasConfirmedEmail } from './hasConfirmedEmail';

/**
 * Title with the age of the last check, or without it when the age is unknown.
 *
 * @param {string}      withAge    Translated title with a %d placeholder for minutes.
 * @param {string}      withoutAge Translated title without the age.
 * @param {number|null} minutesAgo Minutes since the last check.
 * @return {string} The title.
 */
const titleWithAge = ( withAge, withoutAge, minutesAgo ) => ( null !== minutesAgo ? sprintf( withAge, Math.max( 1, minutesAgo ) ) : withoutAge );

/**
 * Uptime percentage line shared by the good, warn and bad states.
 *
 * @param {Object} statusData Status from the API.
 * @return {string} The line.
 */
const uptimeLine = ( statusData ) => sprintf(

	/* translators: %s: percentage string e.g. 99.8% */
	__( '%s uptime in the last 30 days', 'burst-statistics' ),
	statusData?.uptimePercent || '100%'
);

/**
 * Copy for a site that failed its last check.
 *
 * Says what was checked and when, so it does not read as "your email does not respond", and when
 * the message clears: whoever reads it in the admin has often already fixed the site.
 *
 * @param {Object}      times             Check times.
 * @param {number|null} times.checkedAt   Last check in milliseconds.
 * @param {number|null} times.nextCheckAt Next check in milliseconds.
 * @param {string}      cause             Failure cause from the service, such as "HTTP 500".
 * @param {boolean}     hasConfirmedAddress Whether an address can receive the alert.
 * @return {{title: string, text: string, tone: string}} The copy.
 */
const getDownCopy = ({ checkedAt, nextCheckAt }, cause, hasConfirmedAddress ) => {
	const sentences = [];
	if ( cause ) {

		/* translators: %s: failure cause from the uptime service, e.g. "HTTP 500" or "Connection timeout" */
		sentences.push( sprintf( __( 'Cause: %s.', 'burst-statistics' ), cause ) );
	}

	// The service may hold back an email (no confirmed address, or one already sent for a recent outage), so this
	// says where alerts go rather than claiming one was sent.
	sentences.push( hasConfirmedAddress ?
		__( 'Alerts go to your confirmed addresses.', 'burst-statistics' ) :
		__( 'No alert can be sent until an address is confirmed.', 'burst-statistics' )
	);
	if ( null !== nextCheckAt ) {

		/* translators: %s: time of the next check, e.g. 12:13 */
		sentences.push( sprintf( __( 'If the site works again, this clears at the next check, around %s.', 'burst-statistics' ), formatUnixToTime( nextCheckAt / 1000 ) ) );
	}

	return {
		title: null !== checkedAt ?

			/* translators: %s: local time of the last check, e.g. 11:53 */
			sprintf( __( 'Your homepage was down at the last check (%s)', 'burst-statistics' ), formatUnixToTime( checkedAt / 1000 ) ) :
			__( 'Your homepage was down at the last check', 'burst-statistics' ),
		text: sentences.join( ' ' ),
		tone: 'text-red'
	};
};

/**
 * Copy per check status; getUptimeStatusView() picks the key.
 *
 * Each entry takes the status data, the check times and the interval in minutes.
 */
const STATUS_COPY = {
	good: ( statusData, times ) => ({

		/* translators: %d: number of minutes */
		title: titleWithAge( __( 'Online, checked %d minutes ago', 'burst-statistics' ), __( 'Online', 'burst-statistics' ), times.minutesAgo ),
		text: uptimeLine( statusData ),
		tone: 'text-text-black'
	}),
	warn: ( statusData, times ) => ({

		/* translators: %d: number of minutes */
		title: titleWithAge( __( 'Degraded, checked %d minutes ago', 'burst-statistics' ), __( 'Degraded', 'burst-statistics' ), times.minutesAgo ),
		text: uptimeLine( statusData ),
		tone: 'text-orange'
	}),
	bad: ( statusData, times ) => ({

		/* translators: %d: number of minutes */
		title: titleWithAge( __( 'Frequent outages, checked %d minutes ago', 'burst-statistics' ), __( 'Frequent outages', 'burst-statistics' ), times.minutesAgo ),
		text: uptimeLine( statusData ),
		tone: 'text-red'
	}),
	down: ( statusData, times ) => getDownCopy( times, String( statusData?.lastCheckCause ?? '' ).trim(), hasConfirmedEmail( statusData ) ),
	blocked: () => ({
		title: __( 'We can\'t check your site', 'burst-statistics' ),
		text: __( 'Your host or firewall answers our checks with 403 Forbidden. Until it allows them, Burst can\'t send alerts. Ask your host to allow the user agent BurstUptime/1.0.', 'burst-statistics' ),
		tone: 'text-orange'
	}),
	checking: ( statusData, times, intervalMinutes ) => ({
		title: __( 'Waiting for the first check', 'burst-statistics' ),

		/* translators: %d: number of minutes */
		text: sprintf( __( 'The first result arrives within %d minutes.', 'burst-statistics' ), intervalMinutes ),
		tone: 'text-text-black'
	})
};

/**
 * Check times for the status copy.
 *
 * @param {Object} statusData      Status from the API.
 * @param {number} intervalMinutes Minutes between two checks.
 * @return {{checkedAt: number|null, nextCheckAt: number|null, minutesAgo: number|null}} The times.
 */
const getCheckTimes = ( statusData, intervalMinutes ) => {
	const now = Date.now();
	const checkedAt = parseCheckTime( statusData?.lastCheck );
	return {
		checkedAt,
		nextCheckAt: getNextCheckAt( checkedAt, intervalMinutes, now ),
		minutesAgo: getMinutesAgo( checkedAt, now )
	};
};

/**
 * The "Website status" block of the uptime field: what the last check of the homepage found.
 *
 * It has its own heading, apart from the alert addresses, so a failed check does not read as a
 * problem with an email address.
 *
 * @param {Object}  props             Component props.
 * @param {Object}  props.statusData  Status from the API.
 * @param {string}  props.checkStatus Check status: good, warn, bad, down, blocked or checking.
 * @param {boolean} props.isPro       Whether this site runs Burst Pro with a valid license.
 * @return {JSX.Element} The block.
 */
const UptimeStatusBlock = ({ statusData, checkStatus, isPro }) => {
	const { intervalMinutes, copyKey, showAllowLink, showUpsell } = getUptimeStatusView( statusData?.checkInterval, checkStatus, isPro );
	const copy = STATUS_COPY[ copyKey ]( statusData, getCheckTimes( statusData, intervalMinutes ), intervalMinutes );

	return (
		<div className="border-t border-gray-200 px-6 pt-4 pb-2">
			<p className="m-0 mb-2 text-xs text-text-gray">
				<span className="font-semibold text-text-black">{__( 'Website status', 'burst-statistics' )}</span>
				{' · '}
				{sprintf(

					/* translators: %d: number of minutes */
					__( 'Homepage checked every %d minutes', 'burst-statistics' ),
					intervalMinutes
				)}
			</p>

			<div className="flex min-w-0 items-start gap-2.5">
				<UptimeStatusIcon status={checkStatus} />
				<div className="min-w-0">
					<p className={`m-0 font-semibold ${copy.tone}`}>
						{copy.title}
					</p>
					<p className="mt-0.5 mb-0 text-xs text-text-gray">
						{copy.text}
					</p>
					{showAllowLink && <UptimeAllowLink />}
					{showUpsell && <UptimeProUpsell />}
				</div>
			</div>
		</div>
	);
};

export default UptimeStatusBlock;
