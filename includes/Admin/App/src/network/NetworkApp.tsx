import { lazy, Suspense } from 'react';
import HeaderThemeMenu from '@/components/Common/HeaderThemeMenu';
import { __ } from '@wordpress/i18n';
import clsx from 'clsx';
import NetworkOverview from './NetworkOverview';
const NetworkLicense = lazy( () => import( './NetworkLicense' ) );

/**
 * Keep the network overview and license settings in the standalone network app.
 *
 * @return The current network tab and its navigation.
 */
// fallow-ignore-next-line complexity -- Two navigation links reflect the selected network tab.
const NetworkApp = () => {
	const isLicense = 'license' === new URLSearchParams( window.location.search ).get( 'tab' );
	return (
		<div className="min-h-screen bg-gray-50 text-text-black">
			<nav className="flex items-center gap-2 border-b border-gray-200 bg-white px-8 py-3" aria-label={__( 'Network settings', 'burst-statistics' )}>
				<a href="?page=burst" aria-current={! isLicense ? 'page' : undefined} className={clsx( 'rounded-md px-4 py-2 text-sm', ! isLicense ? 'bg-gray-100 font-semibold text-text-black' : 'text-text-gray' )}>{__( 'Overview', 'burst-statistics' )}</a>
				<a href="?page=burst&tab=license" aria-current={isLicense ? 'page' : undefined} className={clsx( 'rounded-md px-4 py-2 text-sm', isLicense ? 'bg-gray-100 font-semibold text-text-black' : 'text-text-gray' )}>{__( 'License', 'burst-statistics' )}</a>
				<div className="ml-auto"><HeaderThemeMenu /></div>
			</nav>
			{isLicense ? <Suspense fallback={<p className="px-8 py-6 text-text-gray">{__( 'Loading license settings…', 'burst-statistics' )}</p>}><NetworkLicense /></Suspense> : <NetworkOverview />}
		</div>
	);
};

export default NetworkApp;

