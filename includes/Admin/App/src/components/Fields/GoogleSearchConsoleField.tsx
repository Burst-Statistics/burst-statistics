import { __ } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';
import { useEffect, useState } from 'react';
import useGSCData from '@/hooks/useGSCData';
import ButtonInput from '@/components/Inputs/ButtonInput';
import { GoogleSearchConsoleIcon } from '@/components/Common/GoogleSearchConsoleIcon';
import Modal from '@/components/Common/Modal';
import DisconnectSearchConsoleModal from '@/components/Fields/DisconnectSearchConsoleModal';
import Icon from '@/utils/Icon';
import { formatUnixToDateTime } from '@/utils/formatting';
import { getSearchConsolePropertyMessage, getSearchConsoleReconnectMessage, SEARCH_CONSOLE_GUIDE_URL } from '@/utils/searchConsoleMessages';
import ServiceAccountPanel from '@/components/Fields/ServiceAccountPanel';

/**
 * Settings field that connects / disconnects Google Search Console.
 *
 * Renders the three connection states (connected, disconnected,
 * needs-reconnect). Connecting happens inside a modal so the loading and error
 * states stay visible for the whole popup round-trip. Token handling lives
 * entirely on the server; this only reflects state.
 *
 * @return {JSX.Element} The rendered field.
 */

// fallow-ignore-next-line complexity -- Manages OAuth connect/disconnect UI states with status-conditional rendering; branching is inherent to multi-step authorization flow.
const GoogleSearchConsoleField = () => {
	const {
		status,
		reconnectReason,
		connectMethod,
		property,
		propertyStatus,
		siteUrl,
		retryAt,
		isFetching,
		isConnecting,
		isSavingServiceAccount,
		isDisconnecting,
		error,
		serviceAccountError,
		connect,
		connectServiceAccount,
		clearServiceAccountError,
		cancelConnect,
		disconnect
	} = useGSCData();
	const [ connectOpen, setConnectOpen ] = useState( false );
	const [ disconnectOpen, setDisconnectOpen ] = useState( false );

	const isConnected = 'connected' === status;
	const needsReconnect = 'needs-reconnect' === status;
	const reconnectMessage = getSearchConsoleReconnectMessage( reconnectReason );
	const propertyMessage = getSearchConsolePropertyMessage(
		propertyStatus,
		property,
		siteUrl,
		'paused' === propertyStatus ? formatUnixToDateTime( retryAt ) : ''
	);
	const guideLink = (
		<a href={ SEARCH_CONSOLE_GUIDE_URL } target="_blank" rel="noopener noreferrer" className="text-primary hover:underline">
			{ __( 'Help with connecting', 'burst-statistics' ) }
		</a>
	);

	// Close the connect modal once the connection lands.
	useEffect( () => {
		if ( connectOpen && isConnected ) {
			setConnectOpen( false );
		}
	}, [ connectOpen, isConnected ]);

	const closeConnect = () => {
		cancelConnect();
		clearServiceAccountError();
		setConnectOpen( false );
	};

	return (
		<div className="w-full p-6">
			<div className="flex items-center justify-between gap-4">
				<div className="flex items-center gap-3">
					<GoogleSearchConsoleIcon size={ 24 } />
					<div>
						<p className="font-semibold text-text-black">
							{ __( 'Google Search Console', 'burst-statistics' ) }
						</p>
						<p className="text-sm text-text-gray">
							{ isConnected && __( 'Connected', 'burst-statistics' ) }
							{ needsReconnect && __( 'Reconnection required', 'burst-statistics' ) }
							{ 'disconnected' === status && __( 'Not connected', 'burst-statistics' ) }
						</p>
					</div>
				</div>

				<div className="flex items-center gap-2">
					{ isFetching && <Icon name="loading" size={ 20 } /> }
					{ ! isConnected && (
						<ButtonInput btnVariant="primary" onClick={ () => setConnectOpen( true ) }>
							{ needsReconnect ? __( 'Reconnect', 'burst-statistics' ) : __( 'Connect', 'burst-statistics' ) }
						</ButtonInput>
					) }
					{ ( isConnected || needsReconnect ) && (
						<ButtonInput
							btnVariant="tertiary"
							onClick={ () => setDisconnectOpen( true ) }
							disabled={ isDisconnecting }
						>
							{ __( 'Disconnect', 'burst-statistics' ) }
						</ButtonInput>
					) }
				</div>
			</div>

			<p className="mt-4 text-sm text-text-gray">
				{ createInterpolateElement(
					__( 'Burst shows your Search Console data using read-only access. Your authorization is stored only on this site and the data is fetched directly from Google. Nothing is stored on Burst’s servers. <a>Read our Search Console privacy policy</a>.', 'burst-statistics' ),
					{
						a: (
							<a
								href="https://burst-statistics.com/legal/search-console-integration-privacy-policy/"
								target="_blank"
								rel="noopener noreferrer"
								className="text-primary hover:underline"
							/>
						)
					}
				) }
			</p>

			{ isConnected && propertyMessage && (
				<p className={ `mt-4 text-sm ${ propertyMessage.isError ? 'text-red' : 'text-text-gray' }` } data-testid="gsc-property-status">
					{ propertyMessage.text }
					{ propertyMessage.isError && (
						<>
							{ ' ' }
							{ guideLink }
						</>
					) }
				</p>
			) }

			{ needsReconnect && reconnectMessage && (
				<p className="mt-4 text-sm text-red" data-testid="gsc-reconnect-reason">
					{ reconnectMessage }
					{ ' ' }
					{ guideLink }
				</p>
			) }

			<Modal
				title={ __( 'Connect Google Search Console', 'burst-statistics' ) }
				content={
					<div className="flex flex-col gap-4">
						<p className="text-text-gray">
							{ __( 'Burst will open a Google window where you can grant read-only access to your Search Console data. Keep this tab open while you authorize.', 'burst-statistics' ) }
						</p>
						<p className="text-text-gray">
							{ __( 'Sign in with a Google account that can see this site in Search Console. Any user role on the property works, you don’t need to be its owner.', 'burst-statistics' ) }
							{ ' ' }
							{ guideLink }
						</p>
						{ isConnecting && (
							<div className="flex items-center gap-2 text-text-gray">
								<Icon name="loading" size={ 20 } />
								<span>{ __( 'Waiting for authorization in the Google window…', 'burst-statistics' ) }</span>
							</div>
						) }
						{ error && ! isConnecting && (
							<p className="text-sm text-red">{ error }</p>
						) }
						<ServiceAccountPanel
							disabled={ isConnecting }
							isSaving={ isSavingServiceAccount }
							error={ serviceAccountError }
							onClearError={ clearServiceAccountError }
							onSubmit={ connectServiceAccount }
						/>
					</div>
				}
				isOpen={ connectOpen }
				onClose={ closeConnect }
				footer={
					<>
						<ButtonInput btnVariant="tertiary" onClick={ closeConnect }>
							{ __( 'Cancel', 'burst-statistics' ) }
						</ButtonInput>
						<ButtonInput btnVariant="primary" onClick={ connect } disabled={ isConnecting || isSavingServiceAccount }>
							<span className="inline-flex items-center gap-2">
								{ __( 'Connect with Google', 'burst-statistics' ) }
							</span>
						</ButtonInput>
					</>
				}
			/>

			<DisconnectSearchConsoleModal
				isServiceAccount={ 'service_account' === connectMethod }
				isOpen={ disconnectOpen }
				isDisconnecting={ isDisconnecting }
				onClose={ () => setDisconnectOpen( false ) }
				onDisconnect={ disconnect }
			/>
		</div>
	);
};

export default GoogleSearchConsoleField;
