import { __ } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';

/**
 * Upsell under a failed check of a site without Pro, the moment faster checks and a recovery email matter.
 *
 * @return {JSX.Element} The upsell line.
 */
const UptimeProUpsell = () => (
	<p className="mt-2 mb-0 text-xs text-text-gray">
		{createInterpolateElement(

			/* translators: <pro>…</pro> becomes a link to the pricing page. */
			__( '<pro>Burst Pro</pro> checks every 5 minutes and emails you when your site is back up.', 'burst-statistics' ),
			{
				pro: (
					<a
						href="https://burst-statistics.com/pricing/"
						target="_blank"
						rel="noopener noreferrer"
						className="mr-1.5 inline-block rounded bg-primary px-2 py-0 text-[10px] font-medium leading-[18px] text-white no-underline hover:bg-primary-800"
					/>
				)
			}
		)}
	</p>
);

export default UptimeProUpsell;
