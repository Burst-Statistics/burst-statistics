import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { safeHref } from '@/utils/safeHref';
import type { OpportunityItem } from '@/utils/opportunities';

interface OpportunityCardDetailsProps {
	item: OpportunityItem;
	canManage?: boolean;
	isBusy: boolean;
	onDismiss: ( item: OpportunityItem ) => void;
	onSnooze: ( item: OpportunityItem ) => void;
}

const defaultCanManage = (): boolean => Boolean(
	'undefined' !== typeof window && window.burst_settings?.manage_burst_statistics
);

const renderRecommendation = ( recommendation: string, guideUrl: string | undefined ) => {
	if ( ! recommendation ) {
		return null;
	}

	return (
		<div className="mt-2.5 flex flex-wrap items-center justify-between gap-2 rounded-md bg-blue-50 px-3 py-2">
			<div className="flex min-w-0 flex-1 items-center gap-2">
				<Icon
					name="graph"
					size={16}
					className="shrink-0 text-blue"
				/>
				<p className="text-xs font-semibold text-text-black sm:text-sm">
					{recommendation}
				</p>
			</div>

			{guideUrl && (
				<a
					href={guideUrl}
					target="_blank"
					rel="noopener noreferrer"
					className="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-text-black hover:text-primary hover:underline sm:text-sm"
				>
					{__( 'Read our guide', 'burst-statistics' )}
					<Icon
						name="right-arrow"
						size={14}
						className="text-current"
					/>
				</a>
			)}
		</div>
	);
};

/**
 * The page, device or referrer a suggestion is about, linked to the page when it is one.
 *
 * @param label - Target label; nothing renders when empty.
 * @param url   - Link to the page, already passed through safeHref.
 * @return The target line, or null.
 */
const renderTarget = ( label: string | undefined, url: string | undefined ) => {
	if ( ! label ) {
		return null;
	}

	return (
		<p className="mb-1 flex min-w-0 items-center gap-1.5 text-sm font-medium text-text-black">
			<Icon
				name={url ? 'page' : 'link'}
				size={14}
				className="shrink-0 text-text-gray"
			/>
			{url ? (
				<a
					href={url}
					target="_blank"
					rel="noopener noreferrer"
					className="truncate hover:text-primary hover:underline"
				>
					{label}
				</a>
			) : (
				<span className="truncate">{label}</span>
			)}
		</p>
	);
};

/**
 * Expandable body of an opportunity card showing message, tip bar, guide link, and actions.
 */
const OpportunityCardDetails: React.FC<OpportunityCardDetailsProps> = ({
	item,
	canManage = defaultCanManage(),
	isBusy,
	onDismiss,
	onSnooze
}) => {
	const guideUrl = safeHref( item.url );

	return (
		<div className="px-3.5 pb-3.5 md:pl-[54px]">
			{renderTarget( item.target_label, safeHref( item.target_url ) )}

			{item.message && (
				<p className="text-sm text-text-gray">
					{item.message}
				</p>
			)}

			{renderRecommendation( item.recommendation, guideUrl )}

			{canManage && (
				<div className="mt-2.5 flex items-center gap-4">
					<button
						type="button"
						disabled={isBusy}
						onClick={() => onDismiss( item )}
						className="cursor-pointer text-xs font-medium text-text-gray transition-colors hover:text-text-black disabled:cursor-not-allowed disabled:opacity-50"
					>
						{__( 'Dismiss', 'burst-statistics' )}
					</button>

					<button
						type="button"
						disabled={isBusy}
						onClick={() => onSnooze( item )}
						className="cursor-pointer text-xs font-medium text-text-gray transition-colors hover:text-text-black disabled:cursor-not-allowed disabled:opacity-50"
					>
						{__( 'Snooze for 30 days', 'burst-statistics' )}
					</button>
				</div>
			)}
		</div>
	);
};

export default OpportunityCardDetails;
