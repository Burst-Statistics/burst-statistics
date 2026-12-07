import clsx from 'clsx';
import { __ } from '@wordpress/i18n';

import { points, smooth } from './spark';
import { statusOf, reasonOf } from './status';
import StatusIcon from './StatusIcon';
import SiteIdentity from './SiteIdentity';
import VisitorsFigure from './VisitorsFigure';
import { fullNumber } from './format';
import type { SiteRow, NetworkPrefs } from './api';

type Props = {
	site: SiteRow;
	pinned: boolean;
	isOpen: boolean;
	columns: NetworkPrefs['columns'];
	onOpen: ( blogId: number ) => void;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * One site in the grid view.
 *
 * @param props             Component props.
 * @param props.site        The site's row.
 * @param props.pinned      Whether this user pinned the site.
 * @param props.isOpen      Whether the drawer shows this site.
 * @param props.columns     Optional metrics selected in the toolbar.
 * @param props.onOpen      Open the drawer.
 * @param props.onTogglePin Pin or unpin the site.
 */
const SiteCard = ({ site, pinned, isOpen, columns, onOpen, onTogglePin }: Props ) => {
	const status = statusOf( site );
	const reason = reasonOf( site );
	const optionalMetrics = [
		{ key: 'pageviews' as const, label: __( 'Pageviews', 'burst-statistics' ), value: site.pageviews },
		{ key: 'sessions' as const, label: __( 'Sessions', 'burst-statistics' ), value: site.sessions }
	].filter( ( metric ) => columns[metric.key]);

	return (
		<div className={clsx( 'burst-network-gcard flex cursor-pointer flex-col gap-3 rounded-lg border border-gray-200 bg-white p-4 transition-colors hover:border-gray-400 hover:shadow-sm', isOpen && 'is-open' )} role="listitem" onClick={() => onOpen( site.blog_id )}>
			<div className="burst-network-gcard-top flex items-center gap-2.5">
				<SiteIdentity site={site} pinned={pinned} onOpen={onOpen} onTogglePin={onTogglePin} />
			</div>

			<div className="burst-network-gcard-nums flex items-baseline gap-2">
				<VisitorsFigure site={site} />
			</div>

			{0 < optionalMetrics.length && (
				<dl className="flex flex-wrap gap-x-6 gap-y-2">
					{optionalMetrics.map( ( metric ) => (
						<div key={metric.key}>
							<dt className="text-xs text-text-gray-light">{metric.label}</dt>
							<dd className="m-0 text-sm font-semibold tabular-nums">{null === metric.value ? __( 'No data', 'burst-statistics' ) : fullNumber( metric.value )}</dd>
						</div>
					) )}
				</dl>
			)}

			<svg className="burst-network-spark block overflow-visible" width="100%" height="44" viewBox="0 0 240 44" preserveAspectRatio="none" aria-hidden="true">
				{0 < site.series.length ? (
					<path className="ln" d={smooth( points( site.series, 0, 240, 4, 40 ), 4, 40 )} vectorEffect="non-scaling-stroke" />
				) : (
					<line className="base" x1="0" x2="240" y1="40" y2="40" />
				)}
			</svg>

			<div className="burst-network-gcard-health flex min-w-0 items-center gap-1.5 border-t border-gray-100 pt-3 text-xs [&>.r]:truncate [&>.r]:text-text-gray">
				<StatusIcon status={status} />
				<span className={clsx( 'burst-network-stl [&:where(.burst-network-prow-health_*)]:font-semibold [&:where(.burst-network-prow-health_*)]:whitespace-nowrap [&:where(.burst-network-gcard-health_*)]:whitespace-nowrap', status.key )}>{status.label}</span>
				{'' !== reason && <span className="r">{reason}</span>}
			</div>
		</div>
	);
};

export default SiteCard;
