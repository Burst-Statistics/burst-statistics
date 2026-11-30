import { __ } from '@wordpress/i18n';

/**
 * Link to the guide for a host or firewall that blocks the checks.
 *
 * @return {JSX.Element} The link.
 */
const UptimeAllowLink = () => (
	<a
		href="https://burst-statistics.com/guides/uptime-checks-blocked/"
		target="_blank"
		rel="noopener noreferrer"
		className="mt-1 inline-block text-xs text-primary underline hover:text-primary-800"
	>
		{__( 'How to allow BurstUptime/1.0', 'burst-statistics' )}
	</a>
);

export default UptimeAllowLink;
