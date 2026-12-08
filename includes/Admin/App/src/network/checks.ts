import { __, sprintf } from '@wordpress/i18n';

import type { Check } from './api';

/** Shared names, explanations and icons for the row and drawer checks. */
export const CHECK_DEFINITIONS: Record<string, { title: string; description: string; icon: string }> = {
	tracking: { title: __( 'Tracking', 'burst-statistics' ), description: __( 'Checks whether this site is recording visits as expected.', 'burst-statistics' ), icon: 'live' },
	endpoint: { title: __( 'Endpoint', 'burst-statistics' ), description: __( 'Checks whether the tracking endpoint can receive visits.', 'burst-statistics' ), icon: 'plug' },
	cron: { title: __( 'Cron', 'burst-statistics' ), description: __( 'Checks whether scheduled WordPress tasks are running.', 'burst-statistics' ), icon: 'time' },
	setup: { title: __( 'Setup', 'burst-statistics' ), description: __( 'Checks whether database setup and upgrades have finished.', 'burst-statistics' ), icon: 'database' },
	trend: { title: __( 'Trend', 'burst-statistics' ), description: '', icon: 'trending-up' },
	goals: { title: __( 'Goals', 'burst-statistics' ), description: '', icon: 'check' },
	unusual: { title: __( 'Unusual traffic', 'burst-statistics' ), description: '', icon: 'warning-triangle' }
};

/**
 * What a check's state is called, and the sentence under it.
 *
 * Each sentence says what the check found and stops: no inferred cause, which
 * the brief keeps out of v1.
 *
 * @param check The check as the server returned it.
 * @return The check's state label and explanation.
 */
// fallow-ignore-next-line complexity -- A lookup of text per check state; no logic beyond the table.
export const describeCheck = ( check: Check ): { state: string; text: string } => {
	const percent = 'number' === typeof check.change ? Math.abs( Math.round( check.change * 100 ) ) : 0;
	const days = ( check.days ?? []).join( ', ' );

	const table: Record<string, Record<string, { state: string; text: string }>> = {
		trend: {
			no_history: { state: __( 'Not enough history', 'burst-statistics' ), text: __( 'Growth and drops show after four weeks of data.', 'burst-statistics' ) },
			measured: {
				state: 0 < ( check.change ?? 0 ) ?
					sprintf( /* translators: %d: percent. */ __( 'Up %d%%', 'burst-statistics' ), percent ) :
					( 0 > ( check.change ?? 0 ) ? sprintf( /* translators: %d: percent. */ __( 'Down %d%%', 'burst-statistics' ), percent ) : __( 'Steady', 'burst-statistics' ) ),
				text: __( 'Visitors compared with the previous period of the same length.', 'burst-statistics' )
			}
		},
		tracking: {
			ok: { state: __( 'Working', 'burst-statistics' ), text: __( 'Hits arrive in line with the same weekday in earlier weeks.', 'burst-statistics' ) },
			down: { state: __( 'Stopped', 'burst-statistics' ), text: __( 'No hits yesterday, so the tracking script is most likely blocked.', 'burst-statistics' ) },
			suspect: { state: __( 'Low', 'burst-statistics' ), text: __( 'Fewer hits than usual for this weekday.', 'burst-statistics' ) },
			nohistory: { state: __( 'Learning', 'burst-statistics' ), text: __( 'Burst compares hits against the same weekday once it has four weeks of history.', 'burst-statistics' ) }
		},
		endpoint: {
			beacon: { state: __( 'Responding', 'burst-statistics' ), text: __( 'The tracking endpoint responds.', 'burst-statistics' ) },
			rest: { state: __( 'Fallback', 'burst-statistics' ), text: __( 'The tracking endpoint does not respond, so hits go through the slower REST API.', 'burst-statistics' ) },
			error: { state: __( 'Not responding', 'burst-statistics' ), text: __( 'Neither the tracking endpoint nor the REST API responds.', 'burst-statistics' ) }
		},
		cron: {
			ok: { state: __( 'Running', 'burst-statistics' ), text: __( 'WordPress cron runs on schedule.', 'burst-statistics' ) },
			down: { state: __( 'Not running', 'burst-statistics' ), text: __( 'Cron has not run recently. Daily summaries and email reports are on hold.', 'burst-statistics' ) }
		},
		goals: {
			ok: { state: __( 'Counting', 'burst-statistics' ), text: __( 'Goals record conversions.', 'burst-statistics' ) },
			warning: { state: __( 'Stopped counting', 'burst-statistics' ), text: __( 'A goal stopped recording conversions.', 'burst-statistics' ) }
		},
		setup: {
			ok: { state: __( 'Complete', 'burst-statistics' ), text: __( 'Database tables and upgrades are up to date.', 'burst-statistics' ) },
			action: { state: __( 'Action needed', 'burst-statistics' ), text: __( 'An upgrade did not finish or database tables are missing.', 'burst-statistics' ) }
		},
		unusual: {
			none: { state: __( 'Nothing unusual', 'burst-statistics' ), text: __( 'No spikes or dips in this period.', 'burst-statistics' ) },
			spike: { state: __( 'Spike', 'burst-statistics' ), text: sprintf( /* translators: %s: dates. */ __( 'Visits spiked on %s.', 'burst-statistics' ), days ) },
			dip: { state: __( 'Dip', 'burst-statistics' ), text: sprintf( /* translators: %s: dates. */ __( 'Visits dipped on %s.', 'burst-statistics' ), days ) }
		}
	};

	return table[check.key]?.[check.state] ?? { state: check.state, text: '' };
};
