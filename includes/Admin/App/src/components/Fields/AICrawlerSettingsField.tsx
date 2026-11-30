import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import { useAICrawlerStatus, type AICrawlerStatus } from '@/hooks/useAICrawlerData';
import { AICrawlerModals } from '@/components/Sources/AICrawlerModals';
import useLicenseData from '@/hooks/useLicenseData';

/**
 * Settings field for configuring AI Crawler sources (Source Summary Card).
 */
// fallow-ignore-next-line complexity
const AICrawlerSettingsField: React.FC = () => {

	// AI crawler detection is a Pro feature: without a valid license there is nothing to configure.
	const { isLicenseValidFor } = useLicenseData();
	const isUnlocked = isLicenseValidFor( 'sources' );
	const { data: status, isLoading } = useAICrawlerStatus( isUnlocked );

	const crawlerStatus = status as AICrawlerStatus | undefined;

	// Wizard and modal state.
	const [ isWizardOpen, setIsWizardOpen ] = useState( false );
	const [ isSourceModalOpen, setIsSourceModalOpen ] = useState( false );

	const activeSource = crawlerStatus?.active_source ?? 'php';

	if ( ! isUnlocked ) {
		return null;
	}

	if ( isLoading ) {
		return (
			<div className="p-6 text-sm text-text-gray-light">
				{ __( 'Loading crawler data sources…', 'burst-statistics' ) }
			</div>
		);
	}

	const getSourceDescription = () => {
		if ( 'cf' === activeSource ) {
			return __( 'Counts all bot requests at Cloudflare edge, including cached pages and assets.', 'burst-statistics' );
		}
		if ( 'log' === activeSource ) {
			return __( 'Counts all bot requests reaching the web server, including cached pages.', 'burst-statistics' );
		}
		return __( 'Counts WordPress requests and crawler image requests, including some cached visits. Totals are a minimum.', 'burst-statistics' );
	};

	return (
		<div className="p-6">
			{ /* Data Source Summary Card */ }
			<div className="flex flex-col items-start justify-between gap-4 rounded-lg border border-gray-200 bg-gray-50/70 p-4 sm:flex-row sm:items-center">
				<div className="flex flex-col gap-1">
					<div className="flex items-center gap-2">
						<span className="text-xs font-semibold text-text-gray">{ __( 'Data source:', 'burst-statistics' ) }</span>
						{ 'cf' === activeSource && (
							<span className="inline-flex items-center gap-1 rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-semibold text-green-900 border border-green-200">
								<span className="h-1.5 w-1.5 rounded-full bg-current" />
								{ __( 'Cloudflare Complete', 'burst-statistics' ) }
							</span>
						)}
						{ 'log' === activeSource && (
							<span className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-900 border border-blue-200">
								<span className="h-1.5 w-1.5 rounded-full bg-current" />
								{ __( 'Server log Complete', 'burst-statistics' ) }
							</span>
						)}
						{ 'php' === activeSource && (
							<span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-700 border border-amber-200">
								<span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
								{ __( 'Minimum', 'burst-statistics' ) }
							</span>
						)}
					</div>
					<p className="text-xs text-text-gray">
						{ getSourceDescription() }
					</p>
				</div>

				<div className="flex shrink-0 items-center gap-2">
					{ 'php' === activeSource ? (
						<ButtonInput
							type="button"
							btnVariant="secondary"
							size="sm"
							onClick={ () => setIsWizardOpen( true ) }
						>
							{ __( 'Check direct access', 'burst-statistics' ) }
						</ButtonInput>
					) : (
						<ButtonInput
							type="button"
							btnVariant="secondary"
							size="sm"
							onClick={ () => setIsSourceModalOpen( true ) }
						>
							{ __( 'Change source', 'burst-statistics' ) }
						</ButtonInput>
					)}
				</div>
			</div>

			<AICrawlerModals
				isWizardOpen={ isWizardOpen }
				onCloseWizard={ () => setIsWizardOpen( false ) }
				isSourceModalOpen={ isSourceModalOpen }
				onCloseSourceModal={ () => setIsSourceModalOpen( false ) }
				onOpenWizard={ () => {
					setIsSourceModalOpen( false );
					setIsWizardOpen( true );
				} }
			/>
		</div>
	);
};

export default AICrawlerSettingsField;
