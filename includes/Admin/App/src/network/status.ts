import { __, sprintf } from '@wordpress/i18n';

import type { SiteRow } from './api';
import policy from '../../config/network-status.json';

const SIGNAL_RULES: Record<string, Record<string, { severity: number; tone: string; primary?: boolean }>> = policy.signals;

/**
 * How a site's state reads, shared by the list row, the grid card and the
 * phone row so the three can never disagree.
 *
 * The keys are the severities the read path returns, after staleness and the
 * traffic change have been applied to the stored signals.
 */
const STATUS = {
	0: { key: 'broken', label: __( 'Broken', 'burst-statistics' ) },
	1: { key: 'warning', label: __( 'Warning', 'burst-statistics' ) },
	3: { key: 'gray', label: __( 'Collecting data', 'burst-statistics' ) },
	4: { key: 'gray', label: __( 'Not active', 'burst-statistics' ) },
	5: { key: 'healthy', label: __( 'Healthy', 'burst-statistics' ) }
} as const;

/**
 * A site whose snapshot is too old to trust: its numbers are left out rather
 * than shown as if they were current.
 */
const FAILED = { key: 'failed', label: __( 'Not reporting', 'burst-statistics' ) } as const;

export type Status = ( typeof STATUS )[keyof typeof STATUS] | typeof FAILED;

/**
 * The status of one site.
 *
 * @param site The site's row.
 */
export const statusOf = ( site: SiteRow ): Status => {
	if ( site.is_active && site.is_stale ) {
		return FAILED;
	}

	return STATUS[site.severity as keyof typeof STATUS] ?? STATUS[5];
};

/**
 * Which stored signal values are bad, which only warn, and which are waiting
 * for history. Mirrors Network_Snapshot::severity_of() on the PHP side.
 */
export const SIGNAL_TONE: Record<string, Record<string, string>> = Object.fromEntries(
	Object.entries( SIGNAL_RULES ).map( ([ key, states ]) => [ key, Object.fromEntries(
		Object.entries( states ).map( ([ value, rule ]) => [ value, rule.tone ])
	) ])
);

/**
 * The signal behind a site's state, so the drawer can open on that check.
 *
 * @param site The site's row.
 */
export const signalOf = ( site: SiteRow ): string => {
	const signal = policy.signal_priority.find( ( key ) => SIGNAL_RULES[key][site.health[key]]?.primary );
	if ( signal ) {
		return signal;
	}

	// The server decides whether a drop counts, so the reason never names a
	// drop the list does not mark.
	return site.is_dropping ? 'trend' : '';
};

/**
 * The one-line reason under a site's status: the health fact behind it, or
 * the change. Nothing beyond what the snapshot holds — generated explanations
 * are out of v1.
 *
 * @param site The site's row.
 */
// fallow-ignore-next-line complexity -- One sentence per signal; covered by status.test.ts.
export const reasonOf = ( site: SiteRow ): string => {
	if ( ! site.is_active ) {
		return __( 'Burst is not active on this site', 'burst-statistics' );
	}
	if ( site.is_stale ) {
		return __( 'This site stopped reporting', 'burst-statistics' );
	}

	switch ( signalOf( site ) ) {
		case 'tracking':
			return __( 'Tracking stopped yesterday', 'burst-statistics' );
		case 'endpoint':
			return 'rest' === site.health?.endpoint ?
				__( 'Hits fall back to the REST API', 'burst-statistics' ) :
				__( 'The tracking endpoint does not respond', 'burst-statistics' );
		case 'setup':
			return __( 'An upgrade did not finish', 'burst-statistics' );
		case 'cron':
			return __( 'Cron has not run recently', 'burst-statistics' );
		case 'goals':
			return __( 'A goal stopped counting', 'burst-statistics' );
		case 'trend':
			return sprintf(

				/* translators: %d: how much visitors dropped, in percent. */
				__( 'Visitors down %d%%, tracking works', 'burst-statistics' ),
				Math.round( -( site.change as number ) * 100 )
			);
	}

	if ( 'nohistory' === site.health?.tracking ) {
		return __( 'Needs four weeks of history to compare', 'burst-statistics' );
	}

	return '';
};

/**
 * The next step the "Needs attention" view shows under a row.
 *
 * The button opens the drawer on the check concerned rather than promising an
 * action this page cannot run itself, such as a tracking test.
 *
 * @param site The site's row.
 */
// fallow-ignore-next-line complexity -- One sentence per signal; covered by status.test.ts.
export const nextStepOf = ( site: SiteRow ): string => {
	switch ( signalOf( site ) ) {
		case 'tracking':
			return __( 'A caching or security plugin may block the tracking script.', 'burst-statistics' );
		case 'endpoint':
			return __( 'Burst falls back to the REST API for now. Check the server firewall.', 'burst-statistics' );
		case 'setup':
			return __( 'Some database tables are missing. Finishing the upgrade takes a minute.', 'burst-statistics' );
		case 'cron':
			return __( 'Daily summaries and email reports wait until cron runs again.', 'burst-statistics' );
		case 'goals':
			return __( 'The page or button this goal tracks may have changed.', 'burst-statistics' );
		case 'trend':
			return __( 'Compare sources to see where visitors went.', 'burst-statistics' );
	}

	return site.is_stale ?
		__( 'This site’s cron has most likely stopped, so it no longer reports.', 'burst-statistics' ) :
		'';
};
