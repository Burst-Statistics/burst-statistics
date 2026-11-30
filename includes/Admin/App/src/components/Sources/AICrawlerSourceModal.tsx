import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import Modal from '@/components/Common/Modal';
import ButtonInput from '@/components/Inputs/ButtonInput';
import Icon from '@/utils/Icon';
import { getRelativeTime } from '@/utils/formatting';
import { useAICrawlerData, type AICrawlerStatus, type AICrawlerSummary } from '@/hooks/useAICrawlerData';
import { ALERT_PANEL_CLASS } from '@/components/Common/alertPanelClass';

interface AICrawlerSourceModalProps {
	isOpen: boolean;
	onClose: () => void;
	onOpenWizard: () => void;
}

/**
 * AI Crawler Source Modal.
 *
 * Displays the currently active measurement source, provides source switching,
 * and allows disconnecting the source with honest confirmation dialog.
 */
// fallow-ignore-next-line complexity
export const AICrawlerSourceModal: React.FC<AICrawlerSourceModalProps> = ({
	isOpen,
	onClose,
	onOpenWizard
}) => {
	const {
		status,
		summary,
		disconnectSource,
		refetch
	} = useAICrawlerData();

	const [ isConfirmingDisconnect, setIsConfirmingDisconnect ] = useState( false );
	const [ isDisconnecting, setIsDisconnecting ] = useState( false );

	const crawlerStatus = status as AICrawlerStatus | undefined;
	const crawlerSummary = summary as AICrawlerSummary | undefined;

	const activeSource = crawlerStatus?.active_source ?? 'php';
	const lastSync = crawlerSummary?.last_sync ?? 0;
	const domain = crawlerStatus?.detection?.domain || ( 'undefined' !== typeof window ? window.location.hostname : 'example.com' );

	const handleDisconnect = async() => {
		setIsDisconnecting( true );
		try {
			await disconnectSource({ source: activeSource });
			await refetch();
			setIsConfirmingDisconnect( false );
			onClose();
		} finally {
			setIsDisconnecting( false );
		}
	};

	// fallow-ignore-next-line complexity
	const sourceDetails = ( () => {
		switch ( activeSource ) {
			case 'cf':
				return {
					name: __( 'Cloudflare', 'burst-statistics' ),
					badge: __( 'Complete', 'burst-statistics' ),
					badgeClass: 'bg-green-100 text-green-800',
					description: sprintf(

						/* translators: 1: domain name, 2: relative time */
						__( 'Connected to %1$s · Last synced %2$s', 'burst-statistics' ),
						crawlerStatus?.cloudflare?.zone_name || domain,
						0 < lastSync ? getRelativeTime( lastSync * 1000 ) : __( 'recently', 'burst-statistics' )
					)
				};
			case 'log':
				return {
					name: __( 'Server log', 'burst-statistics' ),
					badge: __( 'Complete', 'burst-statistics' ),
					badgeClass: 'bg-green-100 text-green-800',
					description: sprintf(

						/* translators: 1: log path, 2: relative time */
						__( 'Reading %1$s · Last read %2$s', 'burst-statistics' ),
						crawlerStatus?.log_reader?.path || '/var/log/nginx/access.log',
						0 < lastSync ? getRelativeTime( lastSync * 1000 ) : __( 'recently', 'burst-statistics' )
					)
				};
			case 'php':
			default:
				return {
					name: __( 'Minimum', 'burst-statistics' ),
					badge: __( 'Minimum', 'burst-statistics' ),
					badgeClass: 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
					description: __( 'Counts WordPress requests and crawler image requests. Cached visits can still be missed when crawlers skip the image.', 'burst-statistics' )
				};
		}
	})();

	return (
		<Modal
			isOpen={ isOpen }
			onClose={ () => {
				setIsConfirmingDisconnect( false );
				onClose();
			} }
			title={ __( 'AI crawler source', 'burst-statistics' ) }
			subtitle={ __( 'Where Burst gets its AI bot numbers from.', 'burst-statistics' ) }
			content={
				<div className="flex flex-col gap-6 py-2">
					{ isConfirmingDisconnect ? (
						<div className={ `flex flex-col gap-4 rounded-lg border p-4 ${ ALERT_PANEL_CLASS }` }>
							<div className="flex items-center gap-2 text-red-900">
								<Icon name="warning" size={ 18 } className="text-red-700" />
								<h4 className="text-sm font-semibold">
									{ sprintf(

										/* translators: %s: source name */
										__( 'Disconnect %s?', 'burst-statistics' ),
										sourceDetails.name
									) }
								</h4>
							</div>
							<p className="text-xs text-red-800">
								{ __( 'Burst switches to Minimum and removes credentials from your site. Numbers you already have stay. To be thorough, also delete the token in Cloudflare if applicable.', 'burst-statistics' ) }
							</p>
							<div className="flex items-center gap-2 pt-2">
								<ButtonInput
									btnVariant="danger"
									size="sm"
									onClick={ handleDisconnect }
									disabled={ isDisconnecting }
								>
									{ isDisconnecting ? __( 'Disconnecting…', 'burst-statistics' ) : __( 'Disconnect', 'burst-statistics' ) }
								</ButtonInput>
								<ButtonInput
									btnVariant="tertiary"
									size="sm"
									onClick={() => setIsConfirmingDisconnect( false )}
								>
									{ __( 'Keep connected', 'burst-statistics' ) }
								</ButtonInput>
							</div>
						</div>
					) : (
						<div className="flex flex-col gap-4">
							<div>
								<h4 className="text-xs font-semibold uppercase tracking-wider text-text-gray">
									{ __( 'Your current source', 'burst-statistics' ) }
								</h4>
								<div className="mt-2 flex flex-col gap-2 rounded-lg border border-gray-200 bg-gray-50/50 p-4">
									<div className="flex items-center justify-between">
										<div className="flex items-center gap-2">
											<span className="text-sm font-bold text-text-black">{ sourceDetails.name }</span>
											<span className={ `rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ${sourceDetails.badgeClass}` }>
												{ sourceDetails.badge }
											</span>
										</div>
									</div>
									<p className="text-xs text-text-gray">
										{ sourceDetails.description }
									</p>
								</div>
							</div>

							<div className="flex items-center justify-between border-t border-gray-100 pt-4">
								<p className="text-[11px] text-text-gray-light max-w-xs">
									{ __( 'Switching keeps your current source active until the new source works.', 'burst-statistics' ) }
								</p>
								<div className="flex items-center gap-2">
									{ 'php' !== activeSource && (
										<ButtonInput
											btnVariant="tertiary"
											size="sm"
											onClick={() => setIsConfirmingDisconnect( true )}
										>
											{ __( 'Disconnect', 'burst-statistics' ) }
										</ButtonInput>
									)}
									<ButtonInput
										btnVariant="secondary"
										size="sm"
										onClick={() => {
											onClose();
											onOpenWizard();
										}}
									>
										{ __( 'Switch source', 'burst-statistics' ) }
									</ButtonInput>
								</div>
							</div>
						</div>
					)}
				</div>
			}
			footer={
				<div className="flex w-full justify-end border-t border-gray-100 pt-4">
					<ButtonInput
						btnVariant="tertiary"
						onClick={ onClose }
					>
						{ __( 'Close', 'burst-statistics' ) }
					</ButtonInput>
				</div>
			}
		/>
	);
};
