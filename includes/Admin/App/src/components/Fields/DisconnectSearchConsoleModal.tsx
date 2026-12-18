import { __ } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';
import ButtonInput from '@/components/Inputs/ButtonInput';
import Modal from '@/components/Common/Modal';

interface DisconnectSearchConsoleModalProps {
	isOpen: boolean;
	isServiceAccount?: boolean;
	isDisconnecting: boolean;
	onClose: () => void;
	onDisconnect: ( revoke: boolean ) => void;
}

/**
 * Confirmation modal letting administrators choose between disconnecting only
 * the current WordPress site or revoking the shared Google OAuth grant across
 * every site connected with the same Google account. A service account
 * connection has no shared grant, so it only offers to delete the stored key.
 *
 * @param {DisconnectSearchConsoleModalProps} props - Modal state and callbacks.
 * @return {JSX.Element} The disconnect confirmation modal.
 */
const DisconnectSearchConsoleModal = ({
	isOpen,
	isServiceAccount = false,
	isDisconnecting,
	onClose,
	onDisconnect
}: DisconnectSearchConsoleModalProps ) => (
	<Modal
		title={ __( 'Disconnect Google Search Console?', 'burst-statistics' ) }
		content={ isServiceAccount ? (
			<p className="text-text-gray">
				{ __( 'Burst deletes the stored service account key from this site. You can reconnect at any time.', 'burst-statistics' ) }
			</p>
		) : (
			<div className="flex flex-col gap-3">
				<p className="text-text-gray">
					{ __( 'Google shares access across every site connected with the same Google account. Choose what you want to disconnect:', 'burst-statistics' ) }
				</p>
				<div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
					<div className="rounded-md border border-gray-200 bg-white p-3">
						<p className="font-semibold text-text-black">
							{ __( 'Disconnect this site', 'burst-statistics' ) }
						</p>
						<p className="mt-1 text-sm text-text-gray">
							{ __( 'Stops syncing Search Console data on this site only. Other sites using this Google account stay connected.', 'burst-statistics' ) }
						</p>
					</div>
					<div className="rounded-md border border-red-200 bg-red-50/40 p-3">
						<p className="font-semibold text-text-black">
							{ __( 'Disconnect all sites', 'burst-statistics' ) }
						</p>
						<p className="mt-1 text-sm text-text-gray">
							{ __( 'Revokes Burst’s access in Google. Every site connected with this Google account will stop syncing and need to reconnect.', 'burst-statistics' ) }
						</p>
					</div>
				</div>
				<p className="text-xs text-text-gray">
					{ createInterpolateElement(
						__( 'You can also manage connected apps in your <a>Google account permissions</a>.', 'burst-statistics' ),
						{
							a: (
								<a
									href="https://myaccount.google.com/permissions"
									target="_blank"
									rel="noopener noreferrer"
									className="text-primary hover:underline"
								/>
							)
						}
					) }
				</p>
			</div>
		) }
		isOpen={ isOpen }
		onClose={ onClose }
		footer={
			<>
				<ButtonInput btnVariant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'burst-statistics' ) }
				</ButtonInput>
				<ButtonInput
					btnVariant="primary"
					onClick={ () => {
						onDisconnect( false );
						onClose();
					} }
					disabled={ isDisconnecting }
				>
					{ isServiceAccount ?
						__( 'Disconnect', 'burst-statistics' ) :
						__( 'Disconnect this site', 'burst-statistics' ) }
				</ButtonInput>
				{ ! isServiceAccount && (
					<ButtonInput
					btnVariant="danger"
					onClick={ () => {
						onDisconnect( true );
						onClose();
					} }
					disabled={ isDisconnecting }
				>
					{ __( 'Disconnect all sites', 'burst-statistics' ) }
					</ButtonInput>
				) }
			</>
		}
	/>
);

export default DisconnectSearchConsoleModal;
