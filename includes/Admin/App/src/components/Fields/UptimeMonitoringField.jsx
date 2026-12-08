import { memo, useState, useEffect, useMemo, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useController } from 'react-hook-form';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import SwitchInput from '@/components/Inputs/SwitchInput';
import useLicenseData from '@/hooks/useLicenseData';
import useSettingsData from '@/hooks/useSettingsData';
import { getChipState } from './getUptimeChipState';
import UptimeStatusBlock from './UptimeStatusBlock';
import UptimeTestEmail from './UptimeTestEmail';
import { getUptimeStatusView } from './getUptimeStatusView';
import { hasPendingEmail } from './hasPendingEmail';
import { ALERT_PANEL_CLASS } from '@/components/Common/alertPanelClass';
import { isValidEmail } from '@/utils/emailList';

// A confirmation happens from a link in an email, so poll while an address waits for it.
const PENDING_POLL_MS = 15000;

// While the site is down, poll slowly, so a fix shows up here without a reload once the service sees it.
const DOWN_POLL_MS = 60000;

/**
 * How often to poll the status: fast while an address waits for confirmation, slowly while the site is down.
 *
 * @param {Object|undefined} status Last status from the API.
 * @return {number|false} Interval in milliseconds, or false to stop polling.
 */
const getStatusPollInterval = ( status ) => {
	if ( hasPendingEmail( status ) ) {
		return PENDING_POLL_MS;
	}
	return 'down' === status?.status ? DOWN_POLL_MS : false;
};

// fallow-ignore-next-line complexity
const UptimeMonitoringField = memo( ({ field, fieldState, control, setting, disabled = false }) => {
	const { isLicenseValid } = useLicenseData();
	const { getValue } = useSettingsData();
	const queryClient = useQueryClient();
	const [ draftEmail, setDraftEmail ] = useState( '' );
	const [ resentEmails, setResentEmails ] = useState([]);
	const [ testNote, setTestNote ] = useState( '' );
	const [ testNoteType, setTestNoteType ] = useState( 'success' );
	const [ testsSentCount, setTestsSentCount ] = useState( 0 );
	const [ isSendingTest, setIsSendingTest ] = useState( false );
	const [ localError, setLocalError ] = useState( '' );
	const [ isRetrying, setIsRetrying ] = useState( false );

	// Controller for uptime_email_recipients
	const {
		field: emailsField,
		fieldState: emailsFieldState
	} = useController({
		name: 'uptime_email_recipients',
		control,
		defaultValue: []
	});

	// Track initial state to detect when user turns off an active monitor
	const wasInitiallyEnabled = useRef( Boolean( setting?.value ) ).current;

	// Saved values, not the form's: the service only knows what was saved.
	const isSavedEnabled = Boolean( getValue( 'uptime_monitoring' ) );
	const savedRecipientsValue = getValue( 'uptime_email_recipients' );
	const savedKey = JSON.stringify([ isSavedEnabled, savedRecipientsValue ]);
	const savedRecipients = useMemo(
		() => ( Array.isArray( savedRecipientsValue ) ? savedRecipientsValue.map( ( e ) => String( e ).toLowerCase().trim() ) : []),
		[ savedRecipientsValue ]
	);
	const refreshedKeyRef = useRef( savedKey );

	// Query live status from WordPress REST API. A save changes the key, and the
	// status after a save is fetched fresh from the service instead of the cache.
	const { data: statusData } = useQuery({
		queryKey: [ 'burst_uptime_status', savedKey ],
		queryFn: async() => {

			// Only the first fetch after a save skips the cache; polls use it.
			const isFirstAfterSave = savedKey !== refreshedKeyRef.current;
			refreshedKeyRef.current = savedKey;
			try {
				return await apiFetch({ path: isFirstAfterSave ? '/burst/v1/uptime/status?refresh=1' : '/burst/v1/uptime/status' });
			} catch {
				return null;
			}
		},
		placeholderData: ( previous ) => previous,
		refetchInterval: ( query ) => getStatusPollInterval( query.state.data ),
		staleTime: 10000
	});

	useEffect( () => {
		if ( 'number' === typeof statusData?.testsSentToday ) {
			setTestsSentCount( ( prev ) => Math.max( prev, statusData.testsSentToday ) );
		}
	}, [ statusData?.testsSentToday ]);

	// The daily limit comes from the server, so it is unknown (and sending is blocked) until the status has loaded.
	const testEmailLimit = statusData?.testEmailLimit;
	const isTestLimitKnown = 'number' === typeof testEmailLimit;
	const isTestLimitReached = isTestLimitKnown && testEmailLimit <= testsSentCount;

	const isEnabled = Boolean( field.value );

	// Switched on in the form but not saved yet: nothing is registered with the service.
	const isDraft = isEnabled && ! isSavedEnabled;
	const notice = statusData?.notice || 'none';
	const isExpired = 'expired' === notice;
	const isClone = 'clone' === notice;
	const isPro = ( 'pro' === statusData?.tier || isLicenseValid ) && ! isExpired;
	const cap = isPro ? 10 : 1;
	const checkStatus = statusData?.status || 'checking';

	const rawEmails = useMemo( () => {
		if ( Array.isArray( emailsField.value ) ) {
			return emailsField.value.filter( Boolean );
		}
		if ( 'string' === typeof emailsField.value && emailsField.value ) {
			return [ emailsField.value ];
		}
		return [];
	}, [ emailsField.value ]);

	// Map raw emails to chip items with state
	const emailItems = useMemo( () => {
		const serverEmails = Array.isArray( statusData?.emails ) ? statusData.emails : [];
		const serverMap = new Map();
		serverEmails.forEach( ( item ) => {
			if ( item?.address ) {
				serverMap.set( item.address.toLowerCase().trim(), item.state );
			}
		});

		return rawEmails.map( ( address, index ) => ({
			address,
			state: getChipState( address, index, { serverMap, savedRecipients, isSavedEnabled, isExpired })
		}) );
	}, [ rawEmails, statusData?.emails, isExpired, savedRecipients, isSavedEnabled ]);

	// The service's list is only meaningful once it loaded for a registered site.
	const isServerListKnown = Boolean( statusData?.enabled ) && Array.isArray( statusData?.emails ) && ! statusData?.registerError;

	const confirmedCount = emailItems.filter( ( e ) => 'confirmed' === e.state ).length;
	const canSendTest = isTestLimitKnown && ! isTestLimitReached && 0 < confirmedCount && ! isSendingTest;

	// Add email handler
	const handleAddEmail = ( emailToAdd ) => {
		const trimmed = emailToAdd.trim();
		if ( ! trimmed ) {
			return;
		}

		if ( ! isValidEmail( trimmed ) ) {
			setLocalError( sprintf( __( 'Invalid email address: %s', 'burst-statistics' ), trimmed ) );
			return;
		}

		if ( rawEmails.some( ( e ) => e.toLowerCase() === trimmed.toLowerCase() ) ) {
			setLocalError( __( 'This email address is already added.', 'burst-statistics' ) );
			return;
		}

		if ( rawEmails.length >= cap ) {
			setLocalError( sprintf( __( 'Maximum %d addresses reached.', 'burst-statistics' ), cap ) );
			return;
		}

		setLocalError( '' );
		const next = [ ...rawEmails, trimmed ];
		emailsField.onChange( next );
		setDraftEmail( '' );
	};

	// Remove email handler
	const handleRemoveEmail = ( indexToRemove ) => {
		setLocalError( '' );
		const next = rawEmails.filter( ( _, index ) => index !== indexToRemove );
		emailsField.onChange( next );
	};

	// Resend confirmation email
	const handleResend = async( email ) => {
		try {
			await apiFetch({
				path: '/burst/v1/uptime/resend',
				method: 'POST',
				data: { email }
			});
			setResentEmails( ( prev ) => [ ...prev, email ]);
		} catch ( err ) {
			setLocalError( err?.message || __( 'Could not resend confirmation email.', 'burst-statistics' ) );
		}
	};

	// Register again after a failed registration; saving again sends no unchanged toggle.
	const handleRetry = async() => {
		setIsRetrying( true );
		setLocalError( '' );
		try {
			const fresh = await apiFetch({ path: '/burst/v1/uptime/register', method: 'POST' });
			queryClient.setQueryData([ 'burst_uptime_status', savedKey ], fresh );
		} catch ( err ) {
			setLocalError( err?.message || __( 'Could not reach the uptime service. Try again later.', 'burst-statistics' ) );
		} finally {
			setIsRetrying( false );
		}
	};

	// Send test email
	// fallow-ignore-next-line complexity
	const handleSendTest = async() => {
		if ( ! canSendTest ) {
			return;
		}

		setIsSendingTest( true );
		try {
			await apiFetch({
				path: '/burst/v1/uptime/test',
				method: 'POST'
			});

			const nextCount = testsSentCount + 1;
			setTestsSentCount( nextCount );
			const remaining = Math.max( 0, testEmailLimit - nextCount );
			setTestNote(
				sprintf(

					/* translators: 1: number of addresses, 2: "address" or "addresses", 3: remaining count */
					__( 'Test email sent to %1$d %2$s. %3$d left today.', 'burst-statistics' ),
					confirmedCount,
					1 === confirmedCount ? __( 'address', 'burst-statistics' ) : __( 'addresses', 'burst-statistics' ),
					remaining
				)
			);
			setTestNoteType( 'success' );
		} catch ( err ) {
			setTestNote( err?.message || __( 'Could not send test email.', 'burst-statistics' ) );
			setTestNoteType( 'error' );

			// A refused test can mean an address was unsubscribed; the server refreshed its status, so show it.
			queryClient.invalidateQueries({ queryKey: [ 'burst_uptime_status' ] });
		} finally {
			setIsSendingTest( false );
		}
	};

	const currentHost = window.location.hostname;
	const registeredUrl = statusData?.registeredUrl || ( window.burst_settings?.site_url || window.location.origin );

	// Error message to display
	const displayError = localError || fieldState?.error?.message || emailsFieldState?.error?.message || ( isDraft ? '' : statusData?.registerError ) || '';

	const hasUnsavedEmail = emailItems.some( ( e ) => 'unsaved' === e.state );

	// Help text under chips
	let fieldHelp = isPro ?
		sprintf(

			/* translators: %d: number of addresses */
			__( '%d of 10 addresses. Each new address gets an email to confirm it. Alerts only go to confirmed addresses.', 'burst-statistics' ),
			rawEmails.length
		) :
		__( 'Each new address gets an email to confirm it. Alerts only go to confirmed addresses.', 'burst-statistics' );
	if ( isDraft ) {
		fieldHelp = __( 'Save your settings to start monitoring. Each address then gets an email to confirm it.', 'burst-statistics' );
	} else if ( isServerListKnown && emailItems.some( ( e ) => 'unregistered' === e.state ) ) {
		fieldHelp = __( 'To get alerts there again, remove the address and save, then add it again and save.', 'burst-statistics' );
	} else if ( hasUnsavedEmail && ! statusData?.registerError ) {
		fieldHelp = __( 'Save your settings to send the new address an email to confirm it.', 'burst-statistics' );
	}

	const showWarning = wasInitiallyEnabled && ! isEnabled;
	const showStatus = isEnabled && isSavedEnabled;

	// After a failed check the status block shows a focused upsell; the general one would repeat it.
	const showGeneralUpsell = ! isPro && ! ( showStatus && getUptimeStatusView( statusData?.checkInterval, checkStatus, isPro ).showUpsell );

	return (
		<div className="w-full text-sm text-text-black">
			{/* Expired license notice */}
			{isExpired && (
				<div role="status" className="mx-6 my-2 rounded-md border border-yellow-200 bg-yellow-50 p-3 text-sm">
					<p className="m-0 font-semibold text-text-black">
						{__( 'Your Burst Pro licence has expired', 'burst-statistics' )}
					</p>
					<p className="mt-0.5 mb-0 text-text-gray">
						{__( 'Burst now checks every 20 minutes and only alerts the first address. The other addresses are paused until you renew.', 'burst-statistics' )}
					</p>
					<a
						href="https://burst-statistics.com/pricing/"
						target="_blank"
						rel="noopener noreferrer"
						className="mt-2 inline-block font-medium text-primary hover:underline"
					>
						{__( 'Renew Burst Pro', 'burst-statistics' )}
					</a>
				</div>
			)}

			{/* Staging clone notice */}
			{isClone && ! isEnabled && (
				<div role="status" className="mx-6 my-2 rounded-md border border-blue-200 bg-blue-50 p-3 text-sm">
					<p className="m-0 font-semibold text-text-black">
						{sprintf( __( 'This site is a copy of %s', 'burst-statistics' ), registeredUrl )}
					</p>
					<p className="mt-0.5 mb-0 text-text-gray">
						{sprintf( __( 'Monitoring stays on the original site. Turn it on below to monitor %s as a separate site.', 'burst-statistics' ), currentHost )}
					</p>
				</div>
			)}

			{/* Main toggle row */}
			<div className="px-6 py-4">
				<div className="flex items-center justify-between gap-4">
					<label htmlFor="uptime-monitoring-toggle" className="cursor-pointer text-base font-medium text-text-black">
						{__( 'Monitor this site', 'burst-statistics' )}
					</label>
					<SwitchInput
						id="uptime-monitoring-toggle"
						value={isEnabled}
						onChange={( val ) => field.onChange( val )}
						disabled={disabled}
					/>
				</div>
				{isEnabled && ! isDraft && (
					<p className="mt-1.5 mb-0 text-xs text-text-gray">
						{sprintf( __( 'Checking %s', 'burst-statistics' ), isClone ? `https://${currentHost}` : registeredUrl )}
					</p>
				)}
				{showWarning && (
					<p role="alert" className="mt-2 mb-0 text-xs font-semibold text-orange">
						{__( 'Saving stops monitoring and deletes your addresses and uptime history from Burst\'s servers.', 'burst-statistics' )}
					</p>
				)}
			</div>

			{/* Email recipients section */}
			{isEnabled && (
				<div className={`border-t px-6 py-4 ${displayError ? ALERT_PANEL_CLASS : 'border-gray-100 bg-transparent'}`}>
					<label htmlFor="uptime-email-input" className="block text-sm font-medium text-text-black">
						{__( 'Send alerts to', 'burst-statistics' )}
					</label>

					<div className="mt-2 flex min-h-[40px] flex-wrap items-center gap-1.5 rounded-md border border-gray-300 bg-white p-1.5 focus-within:border-primary">
						{/* fallow-ignore-next-line complexity */}
						{emailItems.map( ( item, index ) => {
							const isPending = 'pending' === item.state;
							const isPaused = 'paused' === item.state;
							const isUnsaved = 'unsaved' === item.state || 'unregistered' === item.state;
							const isResent = resentEmails.includes( item.address );

							let chipClass = 'bg-primary-50 text-primary-800 border border-primary-200';
							if ( isUnsaved ) {
								chipClass = 'bg-gray-100 text-text-black border border-gray-300';
							} else if ( isPending ) {
								chipClass = 'bg-gray-100 text-text-black border border-dashed border-gray-400';
							} else if ( isPaused ) {
								chipClass = 'bg-gray-100 text-text-gray border border-gray-300';
							}

							return (
								<span
									key={item.address}
									className={`inline-flex max-w-full flex-wrap items-center gap-1.5 rounded px-2 py-1 text-xs font-medium ${chipClass}`}
								>
									{isPending && (
										<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
											<circle cx="12" cy="12" r="10" />
											<path d="M12 7v5l3 2" />
										</svg>
									)}
									{isPaused && (
										<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true">
											<path d="M10 5v14M14 5v14" />
										</svg>
									)}
									<span className="truncate max-w-[220px]">{item.address}</span>

									{isPending && (
										<span className="text-[11px] text-text-gray">
											{isResent ? __( 'Sent again. Check your inbox.', 'burst-statistics' ) : __( 'Waiting for confirmation', 'burst-statistics' )}
										</span>
									)}
									{isPaused && (
										<span className="text-[11px] text-text-gray">
											{__( 'Paused, needs Pro', 'burst-statistics' )}
										</span>
									)}

									{/* Saved, but the service has no record of it: unsubscribed from an alert email. */}
									{'unregistered' === item.state && isServerListKnown && (
										<span className="text-[11px] text-text-gray">
											{__( 'No longer receives alerts', 'burst-statistics' )}
										</span>
									)}

									{isPending && ! isResent && (
										<button
											type="button"
											onClick={() => handleResend( item.address )}
											className="cursor-pointer border-0 bg-transparent p-0 text-[11px] text-primary underline hover:text-primary-800"
											aria-label={sprintf( __( 'Resend confirmation email to %s', 'burst-statistics' ), item.address )}
										>
											{__( 'Resend', 'burst-statistics' )}
										</button>
									)}

									<button
										type="button"
										onClick={() => handleRemoveEmail( index )}
										className="cursor-pointer rounded-full border-0 bg-transparent p-0.5 text-text-gray hover:text-text-black"
										aria-label={sprintf( __( 'Remove %s', 'burst-statistics' ), item.address )}
									>
										<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" aria-hidden="true">
											<path d="m6 6 12 12M18 6 6 18" />
										</svg>
									</button>
								</span>
							);
						})}

						{rawEmails.length < cap && (
							<input
								id="uptime-email-input"
								type="email"
								value={draftEmail}
								onChange={( e ) => setDraftEmail( e.target.value )}
								onKeyDown={( e ) => {
									if ( 'Enter' === e.key || ',' === e.key ) {
										e.preventDefault();
										handleAddEmail( draftEmail );
									}
								}}
								onBlur={() => {
									if ( draftEmail ) {
										handleAddEmail( draftEmail );
									}
								}}
								placeholder={0 === rawEmails.length ? __( 'Add email...', 'burst-statistics' ) : ''}
								className="min-w-[140px] flex-1 border-0 bg-transparent px-1 py-0.5 text-xs text-text-black outline-hidden focus:ring-0"
							/>
						)}
					</div>

					{displayError && (
						<p role="alert" className="mt-2 mb-0 text-xs font-semibold text-red">
							{displayError}
						</p>
					)}

					{! isDraft && statusData?.canRetry && (
						<button
							type="button"
							onClick={handleRetry}
							disabled={isRetrying}
							className={`mt-2 rounded border border-gray-300 bg-gray-50 px-3.5 py-1 text-xs font-medium text-text-black hover:bg-gray-100 transition-colors ${isRetrying ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer'}`}
						>
							{isRetrying ? __( 'Trying again...', 'burst-statistics' ) : __( 'Try again', 'burst-statistics' )}
						</button>
					)}

					{showStatus && (
						<UptimeTestEmail
							onSend={handleSendTest}
							canSendTest={canSendTest}
							isSendingTest={isSendingTest}
							isTestLimitReached={isTestLimitReached}
							testEmailLimit={testEmailLimit}
							confirmedCount={confirmedCount}
							testNote={testNote}
							testNoteType={testNoteType}
						/>
					)}

					<p className="mt-2 mb-0 text-xs text-text-gray">
						{fieldHelp}
					</p>

					{showGeneralUpsell && (
						<p className="mt-2 mb-0 text-xs text-text-gray">
							<a
								href="https://burst-statistics.com/pricing/"
								target="_blank"
								rel="noopener noreferrer"
								className="mr-1.5 inline-block rounded bg-primary px-2 py-0 text-[10px] font-medium leading-[18px] text-white no-underline hover:bg-primary-800"
							>
								{__( 'Burst Pro', 'burst-statistics' )}
							</a>
							{__( 'checks every 5 minutes, alerts up to 10 addresses, tells you what went wrong and emails you when your site is back up.', 'burst-statistics' )}
						</p>
					)}

					<p className="mt-2 mb-0 text-xs text-text-gray">
						{__( 'A site that is down can\'t send email, so your addresses are kept on Burst\'s servers in the EU and only used for these alerts.', 'burst-statistics' )}{' '}
						<a
							href="https://burst-statistics.com/legal/uptime-monitor-privacy-policy/"
							target="_blank"
							rel="noopener noreferrer"
							className="text-xs text-text-gray underline hover:text-text-black"
						>
							{__( 'Read our uptime privacy policy', 'burst-statistics' )}
						</a>
					</p>
				</div>
			)}

			{showStatus && (
				<UptimeStatusBlock statusData={statusData} checkStatus={checkStatus} isPro={isPro} />
			)}
		</div>
	);
});

UptimeMonitoringField.displayName = 'UptimeMonitoringField';

export default UptimeMonitoringField;
