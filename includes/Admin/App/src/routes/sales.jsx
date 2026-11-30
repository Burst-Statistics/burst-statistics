/**
 * Sales Route
 */
import { createFileRoute, notFound } from '@tanstack/react-router';
import { __ } from '@wordpress/i18n';
import { PageHeader } from '@/components/Common/PageHeader';
import ErrorBoundary from '@/components/Common/ErrorBoundary';
import TopPerformers from '@/components/Sales/TopPerformers';
import Sales from '@/components/Sales/Sales';
import GrowthBlock from '@/components/Sales/GrowthBlock';
import { SalesChartBlock } from '@/components/Sales/SalesChart';
import DataTableBlock from '@/components/Statistics/DataTableBlock';
import QuickWins from '@/components/Sales/QuickWins';
import FunnelChartSection from '@/components/Sales/FunnelChartSection';
import UpsellOverlay from '@/components/Upsell/UpsellOverlay';
import useLicenseData from '@/hooks/useLicenseData';
import useShareableLinkStore from '@/store/useShareableLinkStore';
import TrialPopup from '@/components/Upsell/TrialPopup';
import SalesUpsellBackground from '@/components/Upsell/Sales/SalesUpsellBackground';
import { EcommerceNotices } from '@/components/Upsell/Sales/EcommerceNotices';
import UpsellCopy from '@/components/Upsell/UpsellCopy';
import UnauthorizedModal from '@/components/Common/UnauthorizedModal';
import { shouldLoadRoute } from '@/utils/helper';
import NotFoundModal from '@/components/Common/NotFoundModal';


export const Route = createFileRoute( '/sales' )({

	// fallow-ignore-next-line complexity
	beforeLoad: ({ context }) => {

		// If plugin is not a pro version then no need to check for Unauthorized error, showing upsell for free version.
		if ( ! context?.isPro ) {
			return;
		}

		let canAccessSales = false;

		if ( '1' === context?.canViewSales ) {
			canAccessSales = true;
		}

		if ( ! canAccessSales ) {
			throw {
				type: 'UNAUTHORIZED',
				message: __(
					'You do not have permission to view sales data.',
					'burst-statistics'
				)
			};
		}
	},

	// Throwing notFound in beforeLoad does not render header.
	loader: ({ context }) => {
		if ( context?.menus && ! shouldLoadRoute( 'sales', context.menus ) ) {
			throw notFound();
		}
	},
	notFoundComponent: NotFoundModal,
	component: SalesComponent,
	errorComponent: ({ error }) => {
		if ( 'UNAUTHORIZED' === error.type ) {
			return (
				<UnauthorizedModal
					header={__( 'Unauthorized Access', 'burst-statistics' )}
					message={error.message}
					actionLabel={__( 'Go Back', 'burst-statistics' )}
				/>
			);
		}

		return (
			<div className="text-red-500 p-4">
				{error.message ||
					__(
						'An error occurred loading sales',
						'burst-statistics'
					)}
			</div>
		);
	}
});

/**
 * Sales Component
 *
 * @return {JSX.Element}
 */
function SalesComponent() {

	// Use the hook inside the component, not in the loader.
	// Only the license decision gates the branch: the query is seeded with
	// placeholderData from the localized license status, so gating on a
	// background refetch would unmount the upsell, whose mock-data toggle
	// invalidates the license query again and loops.
	const { isLicenseValidFor } = useLicenseData();

	// A share link with fixed dates cannot load the projections.
	const canViewProjections = useShareableLinkStore( ( state ) => state.userCanFilterDateRange );

	if ( ! isLicenseValidFor( 'sales' ) ) {
		return (
			<>
				<SalesUpsellBackground />

				<UpsellOverlay>
					<UpsellCopy type="sales" />
				</UpsellOverlay>
			</>
		);
	}

	return (
		<>
			<TrialPopup type="sales" />

			<EcommerceNotices />

			<PageHeader />

			<ErrorBoundary>
				<FunnelChartSection />
			</ErrorBoundary>

			<ErrorBoundary>
				<Sales />
			</ErrorBoundary>

			<ErrorBoundary>
				<TopPerformers />
			</ErrorBoundary>

			<ErrorBoundary>
				<SalesChartBlock />
			</ErrorBoundary>

			{ canViewProjections && (
				<ErrorBoundary>
					<GrowthBlock />
				</ErrorBoundary>
			) }

			<ErrorBoundary>
				<QuickWins />
			</ErrorBoundary>

			<ErrorBoundary>
				<DataTableBlock
					allowedConfigs={[ 'products' ]}
					id="sales_products"
					isEcommerce={true}
				/>
			</ErrorBoundary>
		</>
	);
}
