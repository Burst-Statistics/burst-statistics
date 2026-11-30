import React, { lazy, Suspense } from 'react';

const AICrawlerSetupWizard = lazy( () =>
	import( '@/components/Sources/AICrawlerSetupWizard' ).then( ( module ) => ({ default: module.AICrawlerSetupWizard }) )
);
const AICrawlerSourceModal = lazy( () =>
	import( '@/components/Sources/AICrawlerSourceModal' ).then( ( module ) => ({ default: module.AICrawlerSourceModal }) )
);

interface AICrawlerModalsProps {
	isWizardOpen: boolean;
	onCloseWizard: () => void;
	isSourceModalOpen?: boolean;
	onCloseSourceModal?: () => void;
	onOpenWizard?: () => void;
	onFinishedWizard?: () => void;
}

/**
 * Shared lazy-loaded modal host for AI crawler setup wizard and source config modal.
 *
 * The source modal is optional: the dashboard block only opens the wizard, the source choice lives in the settings.
 */
export const AICrawlerModals: React.FC<AICrawlerModalsProps> = ({
	isWizardOpen,
	onCloseWizard,
	isSourceModalOpen = false,
	onCloseSourceModal = () => {},
	onOpenWizard,
	onFinishedWizard
}) => {
	return (
		<Suspense fallback={ null }>
			{ isWizardOpen && (
				<AICrawlerSetupWizard
					isOpen={ isWizardOpen }
					onClose={ onCloseWizard }
					initialStep={ 1 }
					onFinished={ onFinishedWizard }
				/>
			) }
			{ isSourceModalOpen && (
				<AICrawlerSourceModal
					isOpen={ isSourceModalOpen }
					onClose={ onCloseSourceModal }
					onOpenWizard={ onOpenWizard || ( () => {}) }
				/>
			) }
		</Suspense>
	);
};
