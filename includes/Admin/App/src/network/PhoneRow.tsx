import { getButtonClasses } from '@/components/Inputs/buttonUtils';
import { __ } from '@wordpress/i18n';
import clsx from 'clsx';

import { points, smooth } from './spark';
import { statusOf, reasonOf } from './status';
import StatusIcon from './StatusIcon';
import SiteIdentity from './SiteIdentity';
import VisitorsFigure from './VisitorsFigure';
import type { SiteRow } from './api';

type Props = {
	site: SiteRow;
	pinned: boolean;
	isPending: boolean;
	onOpen: ( blogId: number ) => void;
	onRetry: ( blogId: number ) => void;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * One site at phone width, stacked instead of in columns.
 *
 * The health icons and the Activate button are left out here, as in the
 * design: there is no room for them, and the drawer offers both.
 *
 * @param props             Component props.
 * @param props.site        The site's row.
 * @param props.pinned      Whether this user pinned the site.
 * @param props.isPending   Whether an action on this site is running.
 * @param props.onOpen      Open the drawer.
 * @param props.onRetry     Write the site's snapshot again.
 * @param props.onTogglePin Pin or unpin the site.
 */
const PhoneRow = ({ site, pinned, isPending, onOpen, onRetry, onTogglePin }: Props ) => {
	const status = statusOf( site );
	const reason = reasonOf( site );

	return (
		<div className="burst-network-prow flex cursor-pointer flex-col gap-2.5 border-b border-gray-100 px-4 py-3.5 active:bg-gray-100" role="listitem" onClick={() => onOpen( site.blog_id )}>
			<div className="burst-network-prow-top flex items-center gap-2.5">
				<SiteIdentity site={site} pinned={pinned} onOpen={onOpen} onTogglePin={onTogglePin} />
			</div>

			<div className="burst-network-prow-health flex min-w-0 items-center gap-1.5 text-sm [&>.r]:truncate [&>.r]:text-text-gray">
				<StatusIcon status={status} />
				<span className={clsx( 'burst-network-stl [&:where(.burst-network-prow-health_*)]:font-semibold [&:where(.burst-network-prow-health_*)]:whitespace-nowrap [&:where(.burst-network-gcard-health_*)]:whitespace-nowrap', status.key )}>{status.label}</span>
				{'' !== reason && <span className="r">{reason}</span>}
			</div>

			<div className="burst-network-prow-nums flex items-end justify-between gap-3">
				<div className="burst-network-prow-v flex items-baseline gap-2">
					<VisitorsFigure site={site} />
				</div>
				{0 < site.series.length && (
					<svg className="burst-network-spark block overflow-visible" width="96" height="28" viewBox="0 0 96 28" aria-hidden="true">
						<path className="ln" d={smooth( points( site.series, 3, 92, 4, 25 ), 3, 25 )} />
					</svg>
				)}
			</div>

			{site.is_active && site.is_stale && (
				<button
					className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm', className: 'burst-network-failbtn inline-flex items-center gap-1.5 [&:where(.burst-network-prow_*)]:min-h-9 [&:where(.burst-network-prow_*)]:self-start' })}
					disabled={isPending}
					onClick={( event ) => {
						event.stopPropagation();
						onRetry( site.blog_id );
					}}
				>
					{__( 'Retry', 'burst-statistics' )}
				</button>
			)}
		</div>
	);
};

export default PhoneRow;
