import { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { Block } from '@/components/Blocks/Block';
import { BlockContent } from '@/components/Blocks/BlockContent';
import LicenseActivationForm from '@/components/Fields/LicenseActivationForm';
import LicenseStatusCard from '@/components/Fields/LicenseStatusCard';
import { burst_get_website_url } from '@/utils/lib';
import { completeNetworkLicenseAction, getNetworkLicenseStatus, settings, upgradeUrlOf, type NetworkLicenseData, type NetworkLicenseAction } from './api';

/**
 * Manage the Agency license shared by this network, without exposing its saved key.
 *
 * @return The network license form or a permission message.
 */
// fallow-ignore-next-line complexity -- The view switches between activation, managed status and permission feedback.
const NetworkLicense = () => {
	const [ license, setLicense ] = useState<NetworkLicenseData>( settings().license );
	const [ key, setKey ] = useState( '' );
	const [ isPending, setIsPending ] = useState( false );
	const [ error, setError ] = useState( '' );

	// Set while the last refusal was for a key that is not an Agency license.
	const [ upgradeUrl, setUpgradeUrl ] = useState<string | null>( null );
	const [ needsStatusRefresh, setNeedsStatusRefresh ] = useState( false );

	// Observe work already queued on the main site, including after a page reload.
	useEffect( () => {
		if ( ( ! license.cleanupPending && ! needsStatusRefresh ) || ! license.canManage || isPending ) {
			return;
		}
		let cancelled = false;
		let timer: ReturnType<typeof setTimeout>;

		/** Refresh progress until background work has completed or the page is left. */
		const poll = async() => {
			try {
				const current = await getNetworkLicenseStatus();
				if ( ! cancelled ) {
					setLicense( current );
					setNeedsStatusRefresh( false );
					if ( ! current.cleanupPending ) {
						setError( '' );
					}
				}
			} catch {

				// A failed status read must not cancel the queued server-side work.
			}
			if ( ! cancelled ) {
				timer = setTimeout( poll, 5000 );
			}
		};
		timer = setTimeout( poll, 5000 );
		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ license.cleanupPending, license.canManage, isPending, needsStatusRefresh ]);

	/**
	 * Submit an explicit activation or deactivation and replace safe display data.
	 *
	 * @param action The authorized network license action.
	 * @return Resolves after the action completes, retaining state on a failure.
	 */
	const submit = async( action: NetworkLicenseAction ) => {
		setIsPending( true );
		setError( '' );
		setUpgradeUrl( null );
		try {
			await completeNetworkLicenseAction( action, key, setLicense );
			setKey( '' );
		} catch ( error ) {
			setError( error instanceof Error && error.message ? error.message : __( 'The license settings could not be updated. Please try again.', 'burst-statistics' ) );
			setUpgradeUrl( upgradeUrlOf( error ) );
			try {

				// A failed first batch may already have queued work on the server.
				setLicense( await getNetworkLicenseStatus() );
				setNeedsStatusRefresh( false );
			} catch {

				// Retry status reads if the mutation's result is temporarily unknown.
				setNeedsStatusRefresh( true );
			}
		} finally {
			setIsPending( false );
		}
	};

	/**
	 * Build the same account and support links without a per-site localization global.
	 *
	 * @param path The Burst website path.
	 * @param params Campaign and link arguments.
	 * @return The attributed Burst website URL.
	 */
	const websiteUrl = ( path = '/', params = {}): string => burst_get_website_url( path, params, {
		is_pro: true,
		burst_version: settings().version,
		installed_by: ''
	});

	// The direct upgrade of the entered license, or the pricing page when the server named no license.
	const upgradeAction = null === upgradeUrl ? undefined : {
		label: __( 'Upgrade to Agency', 'burst-statistics' ),
		url: addQueryArgs( upgradeUrl || websiteUrl( 'pricing' ), {
			utm_source: 'network-license',
			utm_content: 'upgrade-to-agency'
		})
	};

	return (
		<div className="mx-auto max-w-[1240px] px-8 py-6 max-sm:px-4">
			<h1 className="mb-2 text-2xl font-semibold text-text-black">{__( 'Network license', 'burst-statistics' )}</h1>
			<p className="mb-6 text-sm text-text-gray">{__( 'An Agency license covers all current and future sites in this network with one network activation. Activation replaces individual site licenses and removes their saved keys. Network deactivation leaves all sites unlicensed.', 'burst-statistics' )}</p>
			<Block className="overflow-hidden">
				<BlockContent className="p-0">
					{! license.canManage ? (
						<p className="p-6">{__( 'Contact your network administrator to manage the license.', 'burst-statistics' )}</p>
					) : (
						<div aria-busy={isPending}>
							{! license.managed && (
								<form onSubmit={( event ) => {
									event.preventDefault();
									if ( ! isPending && key.trim() ) {
										submit( 'network_activate_license' );
									}
								}}>
									<LicenseActivationForm
									licenseKey={key}
									onLicenseKeyChange={setKey}
									onActivate={() => submit( 'network_activate_license' )}
									isLicenseMutationPending={isPending}
									fieldName="burst-network-license-key"
									errorMessage={error}
									errorAction={upgradeAction}
									scope="network"
									websiteUrl={websiteUrl}
									/>
								</form>
							)}
							{license.managed && (
								<>
									<LicenseStatusCard
										tier={license.tier}
										activationLimit={license.activationLimit}
										activationsLeft={license.activationsLeft}
										expiresDate={license.expires}
										isLifetime={license.isLifetime}
										isLicenseMutationPending={isPending}
										onDeactivate={() => submit( 'network_deactivate_license' )}
										upgrades={[]}
										subscriptionStatus={license.subscriptionStatus}
										hasSubscriptionInfo={license.hasSubscriptionInfo}
										isTrial={license.isTrial}
										trialRemainingDays={license.trialRemainingDays}
										licenseStatus={license.status}
										scope="network"
										websiteUrl={websiteUrl}
									/>
									{license.cleanupPending && (
										<div className="px-6 pb-6">
											<p role="status" className="text-sm text-text-gray">{__( 'Updating licenses automatically. You can leave this page.', 'burst-statistics' )}</p>
										</div>
									)}
									{error && <p role="alert" className="px-6 pb-6 text-red">{error}</p>}
								</>
							)}
						</div>
					)}
				</BlockContent>
			</Block>
		</div>
	);
};

export default NetworkLicense;
