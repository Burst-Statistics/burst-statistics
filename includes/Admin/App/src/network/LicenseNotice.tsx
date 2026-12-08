import { __ } from '@wordpress/i18n';
import { settings } from './api';

type Props = {
	status?: string;
	dashboardUrl: string;
};

/**
 * Show a license activation link separately from tracking health.
 *
 * @param props              Component props.
 * @param props.status       The site's license status, when known.
 * @param props.dashboardUrl The site's Burst dashboard URL.
 * @return The notice, or nothing for a valid or unknown license status.
 */
// fallow-ignore-next-line complexity -- Displays the effective license state and its appropriate settings link.
const LicenseNotice = ({ status, dashboardUrl }: Props ) => {
	const network = settings().license;
	status = network.managed ? network.status : status;

	if ( undefined === status || 'valid' === status || 'error' === status || 'unknown' === status ) {
		return null;
	}

	return (
		<span className="burst-network-license flex flex-wrap items-center gap-x-2 gap-y-1 text-xs network-compact:basis-full [&>span]:rounded [&>span]:bg-red-50 [&>span]:px-1.5 [&>span]:py-0.5 [&>span]:text-red-700 [&>a]:text-xs [&>a]:text-blue [&>a]:underline">
			<span>{__( 'License not active', 'burst-statistics' )}</span>
			<a href={network.managed ? network.url : `${dashboardUrl}#/settings/license`} onClick={( event ) => event.stopPropagation()}>
				{network.managed ? __( 'Manage network license', 'burst-statistics' ) : __( 'Activate license', 'burst-statistics' )}
			</a>
			{/* One Agency license covers every site; the url is only set for a user who may manage it. */}
			{! network.managed && network.url && (
				<a href={network.url} onClick={( event ) => event.stopPropagation()}>
					{__( 'Activate network-wide', 'burst-statistics' )}
				</a>
			)}
		</span>
	);
};

export default LicenseNotice;
