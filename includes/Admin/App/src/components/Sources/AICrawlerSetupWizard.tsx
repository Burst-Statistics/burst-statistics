import React, { useState, useEffect, useMemo } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import Modal from '@/components/Common/Modal';
import ButtonInput from '@/components/Inputs/ButtonInput';
import TextInput from '@/components/Inputs/TextInput';
import SwitchInput from '@/components/Inputs/SwitchInput';
import Icon from '@/utils/Icon';
import { formatNumber } from '@/utils/formatting';
import { useAICrawlerData, type AICrawlerSummary, type AICrawlerLogUploadResult } from '@/hooks/useAICrawlerData';
import AICrawlerUploadSummary from '@/components/Sources/AICrawlerUploadSummary';
import AICrawlerUploadProgressLabel from '@/components/Sources/AICrawlerUploadProgressLabel';
import WizardStepBar from '@/components/Common/Wizard/WizardStepBar';
import { CollapsibleSection } from '@/components/Editor/CollapsibleSection';

interface AICrawlerSetupWizardProps {
	isOpen: boolean;
	onClose: () => void;
	initialStep?: 1 | '2a' | '2b' | '2c' | 3;
	onFinished?: () => void;
}

type WizardStep = 1 | '2a' | '2b' | '2c' | 3;

/**
 * AI Crawler Setup Wizard Modal.
 *
 * Implements the 3-step setup flow:
 * Step 1: What we found (Cloudflare, Server Log, Page cache detection & recommended source)
 * Step 2: Connect (2a: Cloudflare, 2b: Server log, 2c: Minimum)
 * Step 3: First data (Initial sync, metrics, and WP-Cron health status)
 */
// fallow-ignore-next-line complexity
export const AICrawlerSetupWizard: React.FC<AICrawlerSetupWizardProps> = ({
	isOpen,
	onClose,
	initialStep = 1,
	onFinished
}) => {
	const {
		status,
		summary,
		refetch,
		testAndSaveCf,
		testLog,
		saveLog,
		runLog,
		syncCf,
		saveMinimum,
		uploadLog,
		isUploadingLog,
		logUploadProgress
	} = useAICrawlerData();

	const [ step, setStep ] = useState<WizardStep>( initialStep );
	const [ selectedChoice, setSelectedChoice ] = useState<'cf' | 'log' | 'php'>( 'cf' );

	// Cloudflare state.
	const [ cfToken, setCfToken ] = useState( '' );
	const [ cfZoneId, setCfZoneId ] = useState( '' );
	const [ isConnectingCf, setIsConnectingCf ] = useState( false );
	const [ cfConnectedZone, setCfConnectedZone ] = useState<string | null>( null );
	const [ cfError, setCfError ] = useState<string | null>( null );
	const [ cfErrorType, setCfErrorType ] = useState<'required' | 'token' | 'permission' | 'zone' | 'rate' | 'other' | null>( null );
	const [ cfOwnership, setCfOwnership ] = useState<'own' | 'host' | 'unsure'>( 'own' );

	// Server log state.
	const [ logPath, setLogPath ] = useState( '' );
	const [ isEditingLogPath, setIsEditingLogPath ] = useState( false );
	const [ isTestingLog, setIsTestingLog ] = useState( false );
	const [ logReport, setLogReport ] = useState<{
		is_valid: boolean;
		format?: string;
		lines_sampled?: number;
		bots_seen?: number;
		sample_lines?: string[];
		error?: string | null;
	} | null>( null );

	// Log upload state.
	const [ uploadResult, setUploadResult ] = useState<AICrawlerLogUploadResult | null>( null );
	const [ uploadError, setUploadError ] = useState<string | null>( null );

	const handleUploadLogFile = async( file: File ) => {
		setUploadError( null );
		setUploadResult( null );
		try {
			const res = await uploadLog( file );
			if ( res?.success ) {
				setUploadResult( res );
				await refetch();
			} else {
				setUploadError( __( 'Failed to process log file.', 'burst-statistics' ) );
			}
		} catch ( err: unknown ) {
			const msg = err instanceof Error ? err.message : __( 'Upload failed.', 'burst-statistics' );
			setUploadError( msg );
		}
	};

	// Minimum state.
	const [ cacheExclude, setCacheExclude ] = useState( false );

	// Step 3 sync progress state.
	const [ isSyncingStep3, setIsSyncingStep3 ] = useState( false );
	const [ syncProgressStep, setSyncProgressStep ] = useState( 1 );

	// Detection properties from status.
	const detection = status?.detection;
	const domain = detection?.domain || ( 'undefined' !== typeof window ? window.location.hostname : 'example.com' );
	const hasCloudflare = Boolean( detection?.has_cloudflare );
	const readableLogs = useMemo( () => detection?.readable_logs || [], [ detection?.readable_logs ]);
	const detectedCache = detection?.detected_cache || null;
	const isCronRunning = detection?.cron_running ?? true;

	const recommendedSource = useMemo<'cf' | 'log' | 'php'>( () => {
		if ( detection?.recommended_source ) {
			return detection.recommended_source as 'cf' | 'log' | 'php';
		}
		if ( hasCloudflare ) {
			return 'cf';
		}
		if ( 0 < readableLogs.length ) {
			return 'log';
		}
		return 'php';
	}, [ detection, hasCloudflare, readableLogs ]);

	// Sync initial choice with recommendation.
	useEffect( () => {
		setSelectedChoice( recommendedSource );
	}, [ recommendedSource ]);

	// Sync initial log path candidate when available.
	useEffect( () => {
		if ( ! logPath && 0 < readableLogs.length ) {
			setLogPath( readableLogs[ 0 ]);
		}
	}, [ readableLogs, logPath ]);

	// Sync initial cache exclude state.
	useEffect( () => {
		if ( status?.cache_exclude !== undefined ) {
			setCacheExclude( status.cache_exclude );
		}
	}, [ status?.cache_exclude ]);

	// Sync Cloudflare ownership if host-managed.
	useEffect( () => {
		if ( detection?.cf_host_managed ) {
			setCfOwnership( 'host' );
		}
	}, [ detection?.cf_host_managed ]);

	// Reset errors on step change.
	useEffect( () => {
		setCfError( null );
		setCfErrorType( null );
	}, [ step ]);

	// Step navigation helpers.
	const currentStepNumber = useMemo( () => {
		if ( 1 === step ) {
			return 1;
		}
		if ( '2a' === step || '2b' === step || '2c' === step ) {
			return 2;
		}
		return 3;
	}, [ step ]);

	const stepBarItems = useMemo( () => [
		{ number: 1, label: __( 'What we found', 'burst-statistics' ) },
		{ number: 2, label: __( 'Connect', 'burst-statistics' ) },
		{ number: 3, label: __( 'First data', 'burst-statistics' ) }
	], []);

	// Cache explanation based on recommended source.
	const cacheExplanation = useMemo( () => {
		if ( ! detectedCache ) {
			return __( 'Requests reach WordPress directly.', 'burst-statistics' );
		}
		if ( 'log' === recommendedSource ) {
			return __( 'Server logs capture all requests that reach the server, including requests for pages cached in WordPress.', 'burst-statistics' );
		}
		if ( 'cf' === recommendedSource ) {
			return __( 'Cloudflare measures all requests at the edge, even when cached.', 'burst-statistics' );
		}
		return __( 'The tracking image can observe cached visits when crawlers load images. Other cached visits are missed.', 'burst-statistics' );
	}, [ detectedCache, recommendedSource ]);

	// Cloudflare is connected once the status says so, or the connection test of this session passed.
	const isCfConnected = Boolean( status?.cloudflare?.configured || cfConnectedZone );

	// Handle Cloudflare connection submit.
	// fallow-ignore-next-line complexity
	const handleConnectCf = async() => {
		if ( ! cfToken.trim() || ! cfZoneId.trim() ) {
			setCfErrorType( 'required' );
			setCfError( ! cfToken.trim() ? __( 'Enter your API token.', 'burst-statistics' ) : __( 'Enter the Zone ID of your domain.', 'burst-statistics' ) );
			return;
		}
		setIsConnectingCf( true );
		setCfError( null );
		setCfErrorType( null );

		try {
			const res = await testAndSaveCf({
				token: cfToken.trim(),
				zone_id: cfZoneId.trim()
			}) as { connected?: boolean; error_code?: string; error?: string; message?: string; zone_name?: string };

			if ( ! res.connected ) {
				const code = res.error_code;
				if ( 'rate_limited' === code ) {
					setCfErrorType( 'rate' );
					setCfConnectedZone( res.zone_name || cfZoneId.trim() );
				} else if ( 'invalid_token' === code || 'expired' === code ) {
					setCfErrorType( 'token' );
					setCfError( res.error || __( 'Token is invalid or expired.', 'burst-statistics' ) );
				} else if ( 'missing_permission' === code ) {
					setCfErrorType( 'permission' );
					setCfError( res.error || __( 'Token lacks Zone Analytics Read permission.', 'burst-statistics' ) );
				} else if ( 'zone_not_found' === code ) {
					setCfErrorType( 'zone' );
					setCfError( res.error || __( 'Zone ID not found or not in token scope.', 'burst-statistics' ) );
				} else {
					setCfErrorType( 'other' );
					setCfError( res.error || res.message || __( 'Connection error occurred.', 'burst-statistics' ) );
				}
			} else {
				setCfConnectedZone( res.zone_name || cfZoneId.trim() );
			}
		} catch ( err: unknown ) {
			const message = err instanceof Error ? err.message : __( 'Connection error occurred.', 'burst-statistics' );
			setCfError( message );
			setCfErrorType( 'other' );
		} finally {
			setIsConnectingCf( false );
		}
	};

	// Handle test log path. Always offers test even when log is detected.
	const handleTestLogFile = async( pathToTest?: string ) => {
		const targetPath = pathToTest || logPath;
		if ( ! targetPath ) {
			return;
		}
		setIsTestingLog( true );
		setLogReport( null );
		try {
			const report = await testLog({ path: targetPath }) as {
				is_valid: boolean;
				format?: string;
				lines_sampled?: number;
				bots_seen?: number;
				sample_lines?: string[];
				error?: string | null;
			};
			setLogReport( report );
		} catch ( err: unknown ) {
			const message = err instanceof Error ? err.message : __( 'Test failed.', 'burst-statistics' );
			setLogReport({
				is_valid: false,
				error: message
			});
		} finally {
			setIsTestingLog( false );
		}
	};

	// Handle use server log submit.
	// fallow-ignore-next-line complexity
	const handleUseLog = async() => {
		const targetPath = logPath || ( 0 < readableLogs.length ? readableLogs[ 0 ] : '' );
		if ( ! targetPath ) {
			return;
		}
		try {
			const res = await saveLog({ path: targetPath }) as { success?: boolean; message?: string };
			if ( false === res?.success ) {
				setLogReport({
					is_valid: false,
					error: res.message || __( 'Failed to save server log path.', 'burst-statistics' )
				});
				return;
			}
			startFirstDataSync( 'log' );
		} catch ( err: unknown ) {
			const message = err instanceof Error ? err.message : __( 'Failed to save server log path.', 'burst-statistics' );
			setLogReport({
				is_valid: false,
				error: message
			});
		}
	};

	// Handle Minimum submit.
	const handleUseMinimum = async() => {
		setStep( 3 );
		setIsSyncingStep3( true );
		setSyncProgressStep( 1 );
		try {
			await saveMinimum({ cache_exclude: cacheExclude });
		} catch {

			// Ignore error.
		}

		// Refetch only after the save. A status request sent before it can still report
		// tracking as off, and a refetch for the same URL reuses a request that is in flight,
		// so the block would show its setup prompt again after the wizard closes.
		await startFirstDataSync( 'php' );
	};

	// Start Step 3 first data synchronization: loops until caught up with progress.
	// fallow-ignore-next-line complexity
	const startFirstDataSync = async( source: 'cf' | 'log' | 'php' ) => {
		setStep( 3 );
		setIsSyncingStep3( true );
		setSyncProgressStep( 1 );

		try {
			if ( 'cf' === source ) {
				setSyncProgressStep( 2 );

				// Loop sync until caught up with backfill
				let keepSyncing = true;
				let syncAttempts = 0;
				while ( keepSyncing && 8 > syncAttempts ) {
					syncAttempts++;
					const syncRes = await syncCf() as { success?: boolean; synced?: boolean; records_count?: number } | undefined;
					if ( ! syncRes || false === syncRes.synced || 0 === ( syncRes.records_count ?? 0 ) ) {
						keepSyncing = false;
					}
				}
			} else if ( 'log' === source ) {
				setSyncProgressStep( 2 );
				await runLog();
			}
			setSyncProgressStep( 3 );
			await refetch();
		} catch {

			// Even if sync has partial data, display what we have.
		} finally {
			setIsSyncingStep3( false );
		}
	};

	const stepMap: Record<string, '2a' | '2b' | '2c'> = {
		cf: '2a',
		log: '2b'
	};

	const hasNoDirectAccess = ( ! hasCloudflare || 'own' !== cfOwnership ) && 0 === readableLogs.length;

	const handleStep1Continue = () => {
		if ( hasNoDirectAccess ) {
			if ( status?.enabled ) {
				onClose();
				return;
			}
			setStep( '2c' );
			return;
		}
		setStep( stepMap[ selectedChoice ] ?? '2c' );
	};

	const handleFinishAndClose = () => {
		refetch();
		onFinished?.();
		onClose();
	};

	// STEP 1: What we found
	// fallow-ignore-next-line complexity
	const renderStep1 = () => (
		<div className="flex flex-col gap-6 py-2">
			<div>
				<h3 className="text-base font-semibold text-text-black">
					{ __( 'We checked your hosting for data sources', 'burst-statistics' ) }
				</h3>
				<p className="mt-1 text-sm text-text-gray">
					{ __( 'AI bots like ChatGPT and Claude read your pages differently from human visitors. A complete source measures bots even on cached pages.', 'burst-statistics' ) }
				</p>
			</div>

			{ /* Detection Checklist */ }
			<div className="grid grid-cols-1 gap-4 rounded-lg border border-gray-200 bg-gray-50/70 p-4 sm:grid-cols-3">
				{ /* Cloudflare Detection */ }
				<div className="flex flex-col gap-1 text-xs">
					<div className="flex items-center gap-1.5 font-semibold text-text-black">
						<Icon name={ hasCloudflare ? 'circle-check' : 'error' } size={ 14 } className={ hasCloudflare ? 'text-green-700' : 'text-text-gray' } />
						<span>{ hasCloudflare ? __( 'Cloudflare detected', 'burst-statistics' ) : __( 'No Cloudflare detected', 'burst-statistics' ) }</span>
					</div>
					<p className="text-text-gray">
						{ hasCloudflare ? sprintf( __( 'DNS points through Cloudflare for %s.', 'burst-statistics' ), domain ) : __( 'Requests go straight to your origin server.', 'burst-statistics' ) }
					</p>
				</div>

				{ /* Server Log Detection */ }
				<div className="flex flex-col gap-1 text-xs">
					<div className="flex items-center gap-1.5 font-semibold text-text-black">
						<Icon name={ 0 < readableLogs.length ? 'circle-check' : 'error' } size={ 14 } className={ 0 < readableLogs.length ? 'text-green-700' : 'text-text-gray' } />
						<span>{ 0 < readableLogs.length ? __( 'Readable access log', 'burst-statistics' ) : __( 'No readable log found', 'burst-statistics' ) }</span>
					</div>
					<p className="font-mono text-[11px] text-text-gray truncate" title={ readableLogs[ 0 ] || detection?.server_log_blocked_reason || '' }>
						{ 0 < readableLogs.length ? readableLogs[ 0 ] : ( detection?.server_log_blocked_reason || __( 'Checked usual Apache and Nginx locations.', 'burst-statistics' ) ) }
					</p>
				</div>

				{ /* Page Cache Detection */ }
				<div className="flex flex-col gap-1 text-xs">
					<div className="flex items-center gap-1.5 font-semibold text-text-black">
						<Icon name={ detectedCache ? 'zap' : 'circle-check' } size={ 14 } className={ detectedCache ? 'text-amber-600' : 'text-text-gray' } />
						<span>{ detectedCache ? sprintf( __( 'Cache: %s', 'burst-statistics' ), detectedCache ) : __( 'No page cache detected', 'burst-statistics' ) }</span>
					</div>
					<p className="text-text-gray">
						{ cacheExplanation }
					</p>
				</div>
			</div>

			{ /* Direct Access Detection Results */ }
			<div className="flex flex-col gap-4">
				{ /* 1. Cloudflare Detection */ }
				{ hasCloudflare && (
					<div className="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
						<div className="flex items-center gap-2">
							<Icon name="world" size={ 18 } className="text-primary-700" />
							<span className="text-sm font-semibold text-text-black">
								{ __( 'Cloudflare detected', 'burst-statistics' ) }
							</span>
						</div>
						<p className="text-xs text-text-gray">
							{ sprintf( __( 'DNS points through Cloudflare for %s. Cloudflare measures bot visits at the edge before caching.', 'burst-statistics' ), domain ) }
						</p>

						<div className="flex flex-col gap-2 rounded-lg border border-gray-100 bg-gray-50/70 p-3">
							<span className="text-xs font-semibold text-text-black">
								{ __( 'Do you manage Cloudflare yourself?', 'burst-statistics' ) }
							</span>
							<div className="flex flex-col gap-2 text-xs">
								<label className="flex items-center gap-2 cursor-pointer">
									<input
										type="radio"
										name="cf-ownership-step1"
										checked={ 'own' === cfOwnership }
										onChange={ () => setCfOwnership( 'own' ) }
										className="text-primary-600 focus:ring-primary-500"
									/>
									<span>{ __( 'Yes, in my own Cloudflare account', 'burst-statistics' ) }</span>
								</label>
								<label className="flex items-center gap-2 cursor-pointer">
									<input
										type="radio"
										name="cf-ownership-step1"
										checked={ 'host' === cfOwnership }
										onChange={ () => setCfOwnership( 'host' ) }
										className="text-primary-600 focus:ring-primary-500"
									/>
									<span>{ __( 'No, my host provides it', 'burst-statistics' ) }</span>
								</label>
								<label className="flex items-center gap-2 cursor-pointer">
									<input
										type="radio"
										name="cf-ownership-step1"
										checked={ 'unsure' === cfOwnership }
										onChange={ () => setCfOwnership( 'unsure' ) }
										className="text-primary-600 focus:ring-primary-500"
									/>
									<span>{ __( 'Not sure', 'burst-statistics' ) }</span>
								</label>
							</div>
						</div>

						{ 'own' === cfOwnership ? (
							<div>
								<ButtonInput
									btnVariant="primary"
									size="sm"
									onClick={ () => {
										setSelectedChoice( 'cf' );
										setStep( '2a' );
									} }
								>
									{ __( 'Connect Cloudflare with API token', 'burst-statistics' ) }
								</ButtonInput>
							</div>
						) : (
							<div className="rounded border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
								<p className="font-semibold">{ __( 'Direct access is not available via Cloudflare', 'burst-statistics' ) }</p>
								<p className="mt-1 text-amber-800">
									{ __( 'Host-managed Cloudflare does not offer API tokens. You can upload an access log or continue with Minimum tracking.', 'burst-statistics' ) }
								</p>
							</div>
						) }
					</div>
				) }

				{ /* 2. Server Log Detection */ }
				{ 0 < readableLogs.length && (
					<div className="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
						<div className="flex items-center gap-2">
							<Icon name="file" size={ 18 } className="text-primary-700" />
							<span className="text-sm font-semibold text-text-black">
								{ __( 'Readable server log found', 'burst-statistics' ) }
							</span>
						</div>
						<p className="text-xs text-text-gray">
							{ sprintf( __( 'Burst can read your server access log directly at %s.', 'burst-statistics' ), readableLogs[ 0 ]) }
						</p>
						<div>
							<ButtonInput
								btnVariant="primary"
								size="sm"
								onClick={ () => {
									setSelectedChoice( 'log' );
									setStep( '2b' );
								} }
							>
								{ __( 'Connect server log', 'burst-statistics' ) }
							</ButtonInput>
						</div>
					</div>
				) }

				{ /* 3. Neither Available: Show not available + upload option */ }
				{ ( ( ! hasCloudflare || 'own' !== cfOwnership ) && 0 === readableLogs.length ) && (
					<div className="flex flex-col gap-4 rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
						<div className="flex items-start gap-2.5">
							<Icon name="error" size={ 18 } className="text-amber-600 shrink-0 mt-0.5" />
							<div className="flex flex-col gap-1">
								<h4 className="text-sm font-semibold text-text-black">
									{ __( 'Direct access is not available on this hosting', 'burst-statistics' ) }
								</h4>
								<p className="text-xs text-text-gray">
									{ status?.enabled ?
										__( 'Most managed and shared hosts do not allow WordPress to read server access logs or Cloudflare API tokens directly. Minimum tracking remains active, counting bots that reach WordPress.', 'burst-statistics' ) :
										__( 'Most managed and shared hosts do not allow WordPress to read server access logs or Cloudflare API tokens directly. Minimum tracking counts WordPress requests and crawler image requests without that access.', 'burst-statistics' ) }
								</p>
							</div>
						</div>

						{ /* Log Upload Box */ }
						<div className="flex flex-col gap-3 rounded-lg border border-dashed border-gray-300 bg-gray-50/70 p-4">
							<div className="flex flex-col gap-1">
								<span className="text-xs font-semibold text-text-black">
									{ __( 'AI crawler audit: Upload a server log', 'burst-statistics' ) }
								</span>
								<p className="text-xs text-text-gray">
									{ __( 'Download your access log (.log or .gz) from your hosting control panel (such as cPanel or Plesk) and upload it here. Burst aggregates bot requests and immediately deletes the raw log file.', 'burst-statistics' ) }
								</p>
							</div>

							{ uploadResult ? (
								<div className="flex flex-col gap-2 rounded border border-green-200 bg-green-50 p-3 text-xs text-green-900">
									<div className="flex items-center gap-2 font-semibold">
										<Icon name="circle-check" size={ 16 } className="text-green-700 shrink-0" />
										<span>{ __( 'Log parsed successfully!', 'burst-statistics' ) }</span>
									</div>
									<AICrawlerUploadSummary result={ uploadResult } />
									<div className="pt-1">
										<ButtonInput
											btnVariant="primary"
											size="sm"
											onClick={ handleFinishAndClose }
										>
											{ __( 'View in dashboard', 'burst-statistics' ) }
										</ButtonInput>
									</div>
								</div>
							) : (
								<div className="flex flex-wrap items-center gap-3">
									<label className="cursor-pointer">
										<input
											type="file"
											accept=".log,.txt,.gz"
											disabled={ isUploadingLog }
											onChange={ ( e ) => {
												const file = e.target.files?.[0];

												// Cleared, so picking the same file again to continue its upload fires a change.
												e.target.value = '';
												if ( file ) {
													handleUploadLogFile( file );
												}
											} }
											className="sr-only"
										/>
										<span className="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-text-black shadow-xs hover:bg-gray-50">
											{ isUploadingLog ? <AICrawlerUploadProgressLabel progress={ logUploadProgress } /> : __( 'Upload a server log', 'burst-statistics' ) }
										</span>
									</label>
									<span className="text-xs text-text-gray-light">
										{ __( 'Accepts .log and .gz files', 'burst-statistics' ) }
									</span>
								</div>
							) }

							{ Boolean( uploadError ) && (
								<p className="text-xs text-red-600 font-medium">
									{ uploadError }
								</p>
							) }
						</div>

						{ /* Keep / Continue Minimum tracking button */ }
						<div className="pt-2">
							{ status?.enabled ? (
								<ButtonInput
									btnVariant="secondary"
									size="sm"
									onClick={ onClose }
								>
									{ __( 'Keep Minimum tracking', 'burst-statistics' ) }
								</ButtonInput>
							) : (
								<ButtonInput
									btnVariant="primary"
									size="sm"
									onClick={ () => setStep( '2c' ) }
								>
									{ __( 'Continue with Minimum tracking', 'burst-statistics' ) }
								</ButtonInput>
							) }
						</div>
					</div>
				) }

				{ /* Advanced: Enter server log path manually */ }
				<CollapsibleSection title={ __( 'Advanced: Enter server log path manually', 'burst-statistics' ) }>
					<div className="flex flex-col gap-3 pt-2">
						<p className="text-xs text-text-gray">
							{ __( 'If your server configuration allows PHP to read access logs at a custom location, you can specify the path manually.', 'burst-statistics' ) }
						</p>
						<div>
							<ButtonInput
								btnVariant="secondary"
								size="sm"
								onClick={ () => {
									setSelectedChoice( 'log' );
									setStep( '2b' );
								} }
							>
								{ __( 'Configure manual path', 'burst-statistics' ) }
							</ButtonInput>
						</div>
					</div>
				</CollapsibleSection>
			</div>
		</div>
	);

	// STEP 2a: Connect Cloudflare
	// fallow-ignore-next-line complexity
	const renderStep2a = () => {
		const zoneName = cfConnectedZone || status?.cloudflare?.zone_name || domain;
		const zoneId = status?.cloudflare?.zone_id || cfZoneId;

		return (
			<div className="flex flex-col gap-5 py-2">
				<div>
					<h3 className="text-base font-semibold text-text-black">
						{ __( 'Connect Cloudflare', 'burst-statistics' ) }
					</h3>
					<p className="mt-1 text-sm text-text-gray">
						{ __( 'Create a read-only API token in Cloudflare and paste it below. Burst uses it only to fetch daily bot totals.', 'burst-statistics' ) }
					</p>
				</div>

				{ /* Rate limited: the credentials are saved, but the connection could not be tested yet. */ }
				{ isCfConnected && 'rate' === cfErrorType && (
					<div className="rounded-lg border border-gray-200 bg-gray-50 p-4 text-xs text-text-black">
						<p className="font-semibold">{ __( 'Cloudflare is rate limiting requests', 'burst-statistics' ) }</p>
						<p className="mt-0.5 text-text-gray">{ __( 'Credentials saved; sync will retry automatically in background.', 'burst-statistics' ) }</p>
					</div>
				)}

				{ /* Connected State card */ }
				{ isCfConnected && 'rate' !== cfErrorType && (
					<div className="flex flex-col gap-4 rounded-lg border border-green-200 bg-green-50/70 p-4 text-green-900">
						<div className="flex items-center gap-2">
							<Icon name="circle-check" size={ 18 } className="text-green-700 shrink-0" />
							<span className="text-sm font-semibold">
								{ sprintf( __( 'Connected to %s', 'burst-statistics' ), zoneName ) }
							</span>
						</div>
						<p className="text-xs text-green-800">
							{ __( 'The token works and can read analytics for this domain.', 'burst-statistics' ) }
						</p>
						<div className="flex items-center justify-between text-xs text-green-800">
							<span>{ __( 'Access: Read-only · Zone · Analytics · Read', 'burst-statistics' ) }</span>
							{ zoneId && <span className="font-mono text-[11px]">{ sprintf( __( 'Zone ID: %s', 'burst-statistics' ), `${zoneId.slice( 0, 4 )}••••••••${zoneId.slice( -4 )}` ) }</span> }
						</div>
					</div>
				)}

				{ ! isCfConnected && (
					<>
						{ /* Cloudflare Management Ownership Question */ }
						{ hasCloudflare && (
							<div className="flex flex-col gap-2 rounded-lg border border-gray-200 bg-gray-50/70 p-3.5">
								<span className="text-xs font-semibold text-text-black">
									{ __( 'Do you manage Cloudflare yourself?', 'burst-statistics' ) }
								</span>
								<div className="flex flex-col gap-2 text-xs">
									<label className="flex items-center gap-2 cursor-pointer">
										<input
											type="radio"
											name="cf-ownership"
											checked={ 'own' === cfOwnership }
											onChange={ () => setCfOwnership( 'own' ) }
											className="text-primary-600 focus:ring-primary-500"
										/>
										<span>{ __( 'Yes, in my own Cloudflare account', 'burst-statistics' ) }</span>
									</label>
									<label className="flex items-center gap-2 cursor-pointer">
										<input
											type="radio"
											name="cf-ownership"
											checked={ 'host' === cfOwnership }
											onChange={ () => setCfOwnership( 'host' ) }
											className="text-primary-600 focus:ring-primary-500"
										/>
										<span>{ __( 'No, my host provides it', 'burst-statistics' ) }</span>
									</label>
									<label className="flex items-center gap-2 cursor-pointer">
										<input
											type="radio"
											name="cf-ownership"
											checked={ 'unsure' === cfOwnership }
											onChange={ () => setCfOwnership( 'unsure' ) }
											className="text-primary-600 focus:ring-primary-500"
										/>
										<span>{ __( 'Not sure', 'burst-statistics' ) }</span>
									</label>
								</div>
							</div>
						)}

						{ hasCloudflare && ( 'host' === cfOwnership || 'unsure' === cfOwnership ) ? (
							<div className="flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50/80 p-4 text-xs text-amber-900">
								<div className="flex items-start gap-2.5">
									<Icon name="error" size={ 16 } className="text-amber-700 shrink-0 mt-0.5" />
									<div className="flex-1">
										<p className="font-semibold">{ __( 'Host-managed Cloudflare does not offer API tokens', 'burst-statistics' ) }</p>
										<p className="mt-1 text-amber-800">
											{ __( 'Minimum tracking counts WordPress requests and crawler image requests. Cached visits are still missed when crawlers skip the image or Cloudflare serves the image without contacting WordPress.', 'burst-statistics' ) }
										</p>
									</div>
								</div>
								<div className="pt-1">
									<ButtonInput
										btnVariant="primary"
										size="sm"
										onClick={ () => handleUseMinimum() }
									>
										{ __( 'Continue with Minimum tracking', 'burst-statistics' ) }
									</ButtonInput>
								</div>
							</div>
						) : (
							<>
								{ /* Instructions Collapsible */ }
								<CollapsibleSection title={ __( 'Instructions: Creating an API Token', 'burst-statistics' ) } initialOpen={ true }>
									<div className="flex flex-col gap-2.5 pt-2 text-xs text-text-gray">
										<div className="flex items-center justify-between">
											<span><strong>1.</strong> { __( 'Open API Tokens in Cloudflare:', 'burst-statistics' ) }</span>
											<a
												href="https://dash.cloudflare.com/profile/api-tokens"
												target="_blank"
												rel="noopener noreferrer"
												className="inline-flex items-center gap-1 font-semibold text-primary-700 hover:underline"
											>
												<span>dash.cloudflare.com</span>
												<Icon name="external-link" size={ 12 } />
											</a>
										</div>
										<p><strong>2.</strong> { __( 'Click Create Token and give the token a name, such as "Burst AI Crawler".', 'burst-statistics' ) }</p>
										<p><strong>3.</strong> { __( 'Under Policies, click Start from scratch and choose Start with a Zone policy.', 'burst-statistics' ) }</p>
										<p><strong>4.</strong> { sprintf( __( 'Choose Include, Specific zone, and select %s.', 'burst-statistics' ), domain ) }</p>
										<p><strong>5.</strong> { __( 'Open Analytics & Logs and check Read next to Analytics.', 'burst-statistics' ) }</p>
										<p><strong>6.</strong> { __( 'Leave Token expiration on No expiration, so tracking is not interrupted.', 'burst-statistics' ) }</p>
										<p><strong>7.</strong> { __( 'Click Continue to summary, then Create Token, and copy the token here.', 'burst-statistics' ) }</p>
									</div>
								</CollapsibleSection>

								{ /* Cloudflare Credentials Form */ }
								<div className="flex flex-col gap-4">
									<div>
										<label className="block text-xs font-semibold text-text-black" htmlFor="cf-token-input">
											{ __( 'API Token', 'burst-statistics' ) }
										</label>
										<TextInput
											id="cf-token-input"
											type="password"
											value={ cfToken }
											onChange={( e ) => setCfToken( e.target.value )}
											placeholder={ __( 'Paste your API token', 'burst-statistics' ) }
										/>
									</div>

									<div>
										<label className="block text-xs font-semibold text-text-black" htmlFor="cf-zone-input">
											{ __( 'Zone ID', 'burst-statistics' ) }
										</label>
										<p className="mb-1 mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-text-gray">
											<span>{ sprintf( __( 'In Cloudflare, open Domains, click the three dots next to %s and choose Copy zone ID.', 'burst-statistics' ), domain ) }</span>
											<a
												href="https://dash.cloudflare.com/"
												target="_blank"
												rel="noopener noreferrer"
												className="inline-flex items-center gap-1 font-semibold text-primary-700 hover:underline"
											>
												<span>{ __( 'Open Cloudflare', 'burst-statistics' ) }</span>
												<Icon name="external-link" size={ 12 } />
											</a>
										</p>
										<TextInput
											id="cf-zone-input"
											type="text"
											value={ cfZoneId }
											onChange={( e ) => setCfZoneId( e.target.value )}
											placeholder={ __( 'Paste your Zone ID', 'burst-statistics' ) }
										/>
									</div>

									{ /* Error Notice */ }
									{ Boolean( cfError ) && (
										<div className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 p-3.5 text-xs text-red-900">
											<Icon name="error" size={ 16 } className="text-red-700 shrink-0 mt-0.5" />
											<div className="flex-1">
												{ 'required' === cfErrorType && (
													<p className="font-semibold">{ cfError }</p>
												)}
												{ 'token' === cfErrorType && (
													<div>
														<p className="font-semibold">{ __( 'This token doesn\'t work', 'burst-statistics' ) }</p>
														<p className="mt-0.5">{ __( 'Check that the whole token was copied and hasn\'t expired.', 'burst-statistics' ) }</p>
													</div>
												)}
												{ 'permission' === cfErrorType && (
													<div>
														<p className="font-semibold">{ __( 'This token can\'t read analytics', 'burst-statistics' ) }</p>
														<p className="mt-0.5">{ __( 'Edit the token in Cloudflare and add the permission Zone · Analytics · Read. You do not need a new token.', 'burst-statistics' ) }</p>
													</div>
												)}
												{ 'zone' === cfErrorType && (
													<div>
														<p className="font-semibold">{ __( 'We can\'t find this Zone ID', 'burst-statistics' ) }</p>
														<p className="mt-0.5">{ sprintf( __( 'This domain is not in your Cloudflare account, it\'s probably managed by your host, or your API token lacks Analytics:Read permission for %s.', 'burst-statistics' ), domain ) }</p>
													</div>
												)}
												{ 'other' === cfErrorType && (
													<div>
														<p className="font-semibold">{ __( 'Connection failed', 'burst-statistics' ) }</p>
														<p className="mt-0.5">{ cfError }</p>
													</div>
												)}
											</div>
										</div>
									)}
								</div>
							</>
						)}
					</>
				)}
			</div>
		);
	};

	// STEP 2b: Use server log
	// fallow-ignore-next-line complexity
	const renderStep2b = () => (
		<div className="flex flex-col gap-5 py-2">
			<div>
				<h3 className="text-base font-semibold text-text-black">
					{ __( 'Use your server log', 'burst-statistics' ) }
				</h3>
				<p className="mt-1 text-sm text-text-gray">
					{ __( 'Burst reads your web server\'s access log directly. It works with Apache and Nginx combined log formats, including log rotation.', 'burst-statistics' ) }
				</p>
			</div>

			{ Boolean( detection?.server_log_blocked_reason ) && (
				<div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
					<p className="font-semibold">{ detection?.server_log_blocked_reason }</p>
					<p className="mt-0.5 text-amber-800">
						{ __( 'If your server configuration allows PHP to read access logs, you can test a custom path below.', 'burst-statistics' ) }
					</p>
				</div>
			)}

			{ /* Log Path Input with always-present Test button */ }
			<div className="flex flex-col gap-2">
				<label className="block text-xs font-semibold text-text-black" htmlFor="burst-log-path">
					{ __( 'Access log location', 'burst-statistics' ) }
				</label>
				<div className="flex gap-2">
					<div className="flex-1">
						<TextInput
							id="burst-log-path"
							type="text"
							value={ logPath }
							onChange={( e ) => setLogPath( e.target.value )}
							disabled={ ! isEditingLogPath && 0 < readableLogs.length }
							placeholder="/var/log/nginx/access.log"
						/>
					</div>
					<ButtonInput
						btnVariant="secondary"
						size="md"
						onClick={ () => handleTestLogFile() }
						disabled={ isTestingLog || ! logPath }
					>
						{ isTestingLog ? __( 'Testing…', 'burst-statistics' ) : __( 'Test', 'burst-statistics' ) }
					</ButtonInput>
					{ ! isEditingLogPath && 0 < readableLogs.length && (
						<ButtonInput
							btnVariant="tertiary"
							size="md"
							onClick={ () => setIsEditingLogPath( true ) }
						>
							{ __( 'Change', 'burst-statistics' ) }
						</ButtonInput>
					)}
				</div>
				{ 0 < readableLogs.length && ! isEditingLogPath && (
					<p className="text-[11px] text-text-gray">
						{ __( 'Auto-detected readable log on your server.', 'burst-statistics' ) }
					</p>
				)}
			</div>

			{ /* Test Report Result */ }
			{ Boolean( logReport ) && (
				<div
					className={ `flex items-start gap-2.5 rounded-lg p-3.5 text-xs border ${
						logReport?.is_valid ?
							'bg-green-50/70 text-green-900 border-green-200' :
							'bg-red-50 text-red-900 border-red-200'
					}` }
				>
					<Icon
						name={ logReport?.is_valid ? 'circle-check' : 'error' }
						size={ 16 }
						className={ logReport?.is_valid ? 'text-green-700 shrink-0 mt-0.5' : 'text-red-700 shrink-0 mt-0.5' }
					/>
					<div className="flex-1">
						{ logReport?.is_valid ? (
							<div className="flex flex-col gap-1">
								<p className="font-semibold">
									{ sprintf(

										/* translators: 1: lines sampled, 2: bots seen, 3: format */
										__( 'Log format looks good (%3$s). Sampled %1$d lines, matched %2$d AI bot visits.', 'burst-statistics' ),
										logReport.lines_sampled ?? 0,
										logReport.bots_seen ?? 0,
										logReport.format ?? 'combined'
									) }
								</p>
								<p className="text-[11px] text-green-800">
									{ __( 'Burst will read from this log file every 5 minutes and store daily totals.', 'burst-statistics' ) }
								</p>
							</div>
						) : (
							<div>
								<p className="font-semibold">{ __( 'Could not read log file', 'burst-statistics' ) }</p>
								<p className="mt-0.5">{ logReport?.error || __( 'The file does not match a recognized access log format or is not readable.', 'burst-statistics' ) }</p>
							</div>
						) }
					</div>
				</div>
			)}

			{ /* Sample Log Lines Collapsible */ }
			{ Boolean( logReport?.sample_lines && 0 < logReport.sample_lines.length ) && (
				<CollapsibleSection title={ __( 'Sample log lines', 'burst-statistics' ) } initialOpen={ true }>
					<div className="mt-2 max-h-36 overflow-y-auto rounded-md bg-gray-900 p-2.5 font-mono text-[10px] text-gray-200">
						{ logReport?.sample_lines?.map( ( line, idx ) => (
							<p key={ idx } className="truncate">{ line }</p>
						) ) }
					</div>
				</CollapsibleSection>
			)}
		</div>
	);

	// STEP 2c: Minimum tracking
	// fallow-ignore-next-line complexity
	const renderStep2c = () => (
		<div className="flex flex-col gap-5 py-2">
			<div>
				<h3 className="text-base font-semibold text-text-black">
					{ __( 'Use Minimum tracking', 'burst-statistics' ) }
				</h3>
				<p className="mt-1 text-sm text-text-gray">
					{ __( 'Burst counts WordPress requests and crawler image requests without a third-party connection. The image does not slow down pages for visitors.', 'burst-statistics' ) }
				</p>
			</div>

			<div className="flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-50/70 p-4 text-xs text-text-gray">
				<p className="flex items-center gap-2">
					<span className="h-1.5 w-1.5 rounded-full bg-green-600" />
					<span><strong>{ __( 'Counted:', 'burst-statistics' ) }</strong> { __( 'The larger WordPress or image count for each crawler, day and page. Days with incomplete detail keep their daily estimate. Page details are kept for 90 days; daily totals stay available.', 'burst-statistics' ) }</span>
				</p>
				<p className="flex items-center gap-2">
					<span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
					<span><strong>{ __( 'Missing:', 'burst-statistics' ) }</strong> { __( 'Cached visits from crawlers that skip the tracking image.', 'burst-statistics' ) }</span>
				</p>
			</div>

			{ 'WP Rocket' === detectedCache && (
				<div className="rounded-lg border border-gray-200 bg-white p-4">
					<div className="flex items-start justify-between gap-4">
						<div>
							<h4 className="text-xs font-semibold text-text-black">
								{ __( 'Exclude AI bots from page cache (optional)', 'burst-statistics' ) }
							</h4>
							<p className="mt-1 text-xs text-text-gray">
								{ __( 'WP Rocket sends AI bots a fresh page, so Burst can count every visit.', 'burst-statistics' ) }
							</p>
							<p className="mt-1 text-[11px] text-text-gray-light">
								{ __( 'More server load: your server builds the page again for every AI bot visit. Only works with WP Rocket.', 'burst-statistics' ) }
							</p>
						</div>
						<SwitchInput
							value={ cacheExclude }
							onChange={( val ) => setCacheExclude( Boolean( val ) )}
						/>
					</div>
				</div>
			)}
		</div>
	);

	// STEP 3: First data
	// fallow-ignore-next-line complexity
	const renderStep3 = () => {
		const crawlerSummary = summary as AICrawlerSummary | undefined;
		const buckets = crawlerSummary?.buckets;
		const totalHits = ( buckets?.training.hits ?? 0 ) + ( buckets?.indexing.hits ?? 0 ) + ( buckets?.live_fetch.hits ?? 0 );

		return (
			<div className="flex flex-col gap-5 py-2">
				{ isSyncingStep3 ? (
					<div className="flex flex-col gap-4 py-6">
						<div>
							<h3 className="text-base font-semibold text-text-black">
								{ __( 'Getting your first data', 'burst-statistics' ) }
							</h3>
							<p className="mt-1 text-sm text-text-gray">
								{ __( 'This usually takes less than a minute. You can close this window: it keeps running in the background.', 'burst-statistics' ) }
							</p>
						</div>

						<div className="flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4 text-xs text-text-gray">
							<div className="flex items-center gap-2">
								<Icon name={ 1 <= syncProgressStep ? 'circle-check' : 'time' } size={ 14 } className={ 1 <= syncProgressStep ? 'text-green-700' : 'text-text-gray' } />
								<span>{ __( 'Connected data source', 'burst-statistics' ) }</span>
							</div>
							<div className="flex items-center gap-2">
								{ 2 === syncProgressStep ? (
									<span className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-primary-700 border-t-transparent" />
								) : (
									<Icon name={ 2 < syncProgressStep ? 'circle-check' : 'time' } size={ 14 } className={ 2 < syncProgressStep ? 'text-green-700' : 'text-text-gray' } />
								)}
								<span>{ __( 'Fetching recent bot visits', 'burst-statistics' ) }</span>
							</div>
							<div className="flex items-center gap-2">
								<Icon name={ 3 <= syncProgressStep ? 'circle-check' : 'time' } size={ 14 } className={ 3 <= syncProgressStep ? 'text-green-700' : 'text-text-gray' } />
								<span>{ __( 'Checking background tasks', 'burst-statistics' ) }</span>
							</div>
						</div>
					</div>
				) : (
					<div className="flex flex-col gap-5">
						<div>
							<h3 className="text-base font-semibold text-text-black">
								{ 0 === totalHits ? __( 'No AI bot visits yet', 'burst-statistics' ) : __( 'Your first data is in', 'burst-statistics' ) }
							</h3>
							<p className="mt-1 text-sm text-text-gray">
								{ 0 === totalHits ?
									__( 'Burst is listening. Bot visits will appear here as crawlers reach your site.', 'burst-statistics' ) :
									__( 'AI bot visits recorded across your site.', 'burst-statistics' ) }
							</p>
						</div>

						{ /* Three Bucket Stat Cards */ }
						<div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
							<div className="rounded-lg border border-gray-200 bg-white p-3 shadow-xs">
								<span className="text-xs font-semibold text-text-black">{ __( 'Training', 'burst-statistics' ) }</span>
								<p className="mt-1 text-xl font-bold text-text-black">
									{ formatNumber( buckets?.training.hits ?? 0, 0 ) }
								</p>
							</div>
							<div className="rounded-lg border border-gray-200 bg-white p-3 shadow-xs">
								<span className="text-xs font-semibold text-text-black">{ __( 'Answer indexing', 'burst-statistics' ) }</span>
								<p className="mt-1 text-xl font-bold text-text-black">
									{ formatNumber( buckets?.indexing.hits ?? 0, 0 ) }
								</p>
							</div>
							<div className="rounded-lg border border-gray-200 bg-white p-3 shadow-xs">
								<span className="text-xs font-semibold text-text-black">{ __( 'Live fetch', 'burst-statistics' ) }</span>
								<p className="mt-1 text-xl font-bold text-text-black">
									{ formatNumber( buckets?.live_fetch.hits ?? 0, 0 ) }
								</p>
							</div>
						</div>

						{ /* Background Cron Status */ }
						{ isCronRunning ? (
							<div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50/70 p-3 text-xs text-green-900">
								<Icon name="circle-check" size={ 16 } className="text-green-700 shrink-0" />
								<span>{ __( 'Background tasks are running. Burst checks for new visits every hour.', 'burst-statistics' ) }</span>
							</div>
						) : (
							<div className="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200">
								<div className="flex items-center justify-between">
									<div className="flex items-center gap-2 font-semibold text-amber-900 dark:text-amber-200">
										<Icon name="warning-triangle" size={ 16 } className="text-amber-700 dark:text-amber-400" />
										<span>{ __( 'Background tasks are delayed', 'burst-statistics' ) }</span>
									</div>
									<ButtonInput
										btnVariant="secondary"
										size="sm"
										onClick={ () => refetch() }
									>
										{ __( 'Check again', 'burst-statistics' ) }
									</ButtonInput>
								</div>
								<p className="text-text-gray">
									{ __( 'Burst uses WordPress cron to check for new bot visits every hour, but it hasn\'t run in the last 2 hours. This often happens on sites with few visitors or when cron is paused.', 'burst-statistics' ) }
								</p>

								<CollapsibleSection title={ __( 'Show what to send your host', 'burst-statistics' ) }>
									<div className="mt-2 rounded-md bg-white p-3 font-mono text-[11px] text-gray-800 border border-amber-200 dark:border-amber-700/60 dark:bg-black/30 dark:text-gray-200">
										<p>{ __( 'Hi support, please help configure a system cron job to call wp-cron.php every 10 minutes for our WordPress site so scheduled background tasks run reliably.', 'burst-statistics' ) }</p>
									</div>
								</CollapsibleSection>
							</div>
						)}

						{ /* Celebratory finish banner */ }
						<div className="rounded-lg border border-primary-200 bg-primary-50/60 p-4 text-xs">
							<p className="font-semibold text-text-black">{ __( 'Setup is complete!', 'burst-statistics' ) }</p>
							<p className="text-text-gray">{ __( 'You can now monitor bot requests in the Sources dashboard.', 'burst-statistics' ) }</p>
						</div>
					</div>
				)}
			</div>
		);
	};

	// Modal Footer
	// fallow-ignore-next-line complexity
	const renderFooter = () => (
		<div className="flex w-full items-center justify-between">
			<div>
				{ 1 !== step && 3 !== step && (
					<ButtonInput
						btnVariant="tertiary"
						onClick={ () => setStep( 1 ) }
					>
						{ __( 'Back', 'burst-statistics' ) }
					</ButtonInput>
				)}
			</div>

			<div className="flex items-center gap-2">
				{ 1 === step && (
					<ButtonInput
						btnVariant={ hasNoDirectAccess && status?.enabled ? 'tertiary' : 'primary' }
						onClick={ handleStep1Continue }
					>
						{ hasNoDirectAccess && status?.enabled ? __( 'Close', 'burst-statistics' ) : __( 'Continue', 'burst-statistics' ) }
					</ButtonInput>
				)}

				{ '2a' === step && ! isCfConnected && (
					<ButtonInput
						btnVariant="primary"
						onClick={ handleConnectCf }
						disabled={ isConnectingCf }
					>
						{ isConnectingCf ? __( 'Connecting…', 'burst-statistics' ) : __( 'Connect', 'burst-statistics' ) }
					</ButtonInput>
				)}

				{ '2a' === step && isCfConnected && (
					<ButtonInput
						btnVariant="primary"
						onClick={ () => startFirstDataSync( 'cf' ) }
					>
						{ __( 'Continue to first data', 'burst-statistics' ) }
					</ButtonInput>
				)}

				{ '2b' === step && (
					<ButtonInput
						btnVariant="primary"
						onClick={ handleUseLog }
					>
						{ __( 'Use this log', 'burst-statistics' ) }
					</ButtonInput>
				)}

				{ '2c' === step && (
					<ButtonInput
						btnVariant="primary"
						onClick={ handleUseMinimum }
					>
						{ __( 'Continue with Minimum', 'burst-statistics' ) }
					</ButtonInput>
				)}

				{ /* Closing refetches the status, which must not go out before the save has finished. */ }
				{ 3 === step && (
					<ButtonInput
						btnVariant="primary"
						onClick={ handleFinishAndClose }
						disabled={ isSyncingStep3 }
					>
						{ __( 'Finish setup', 'burst-statistics' ) }
					</ButtonInput>
				)}
			</div>
		</div>
	);

	return (
		<Modal
			isOpen={ isOpen }
			onClose={ onClose }
			title={ __( 'Set up AI crawler tracking', 'burst-statistics' ) }
			content={
				<div className="flex flex-col gap-4">
					<WizardStepBar
						steps={ stepBarItems }
						currentStep={ currentStepNumber }
						isClickable={ false }
						onSelect={ () => {} }
					/>
					{ 1 === step && renderStep1() }
					{ '2a' === step && renderStep2a() }
					{ '2b' === step && renderStep2b() }
					{ '2c' === step && renderStep2c() }
					{ 3 === step && renderStep3() }
				</div>
			}
			footer={ renderFooter() }
		/>
	);
};
