import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Check, Copy, Trash2 } from 'lucide-react';
import { formatNumber, formatShortDate } from '@/utils/numberFormat';
import { getPresetDisplayLabel } from './campaignUrl';
import { CampaignChannelIcon } from './CampaignChannelIcon';
import type { CampaignLinkRecord } from './useCampaignLinks';

interface CampaignPopoverLinkRowProps {
	link: CampaignLinkRecord;
	isEditing: boolean;
	isCopied: boolean;
	isConfirmingDelete: boolean;
	isDeleting: boolean;
	onEdit: () => void;
	onCopy: () => void;
	onRequestDelete: () => void;
	onConfirmDelete: () => void;
	onCancelDelete: () => void;
}

/**
 * Build secondary metadata text (date plus source hint for custom "other" links).
 *
 * @param {CampaignLinkRecord} link - Saved campaign link row.
 * @return {string} Subtext line shown under the campaign title.
 */
function formatLinkSubtext( link: CampaignLinkRecord ): string {
	const timestamp = link.created_at ? link.created_at : link.updated_at;
	const dateLabel = formatShortDate( timestamp );
	if ( 'other' === link.preset ) {
		const parts = [ dateLabel, link.source ].filter( Boolean );
		if ( 0 < parts.length ) {
			return parts.join( ' · ' );
		}
	}
	return dateLabel ? dateLabel : getPresetDisplayLabel( link.preset, link.source );
}

/**
 * Render inline delete confirmation controls for a row pending deletion.
 */
function renderDeleteConfirmation(
	isDeleting: boolean,
	onConfirm: () => void,
	onCancel: () => void
): React.ReactNode {
	return (
		<div className="flex shrink-0 items-center gap-1.5">
			<button
				type="button"
				disabled={ isDeleting }
				onClick={ onConfirm }
				className="cursor-pointer rounded-md border border-red-300 bg-red-50 px-2 py-1 text-xs font-semibold text-red-700 transition-colors hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-60"
			>
				{ isDeleting ? __( 'Deleting…', 'burst-statistics' ) : __( 'Delete', 'burst-statistics' ) }
			</button>
			<button
				type="button"
				disabled={ isDeleting }
				onClick={ onCancel }
				className="cursor-pointer rounded-md border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-text-gray transition-colors hover:bg-gray-50 hover:text-text-black disabled:cursor-not-allowed disabled:opacity-60"
			>
				{ __( 'Cancel', 'burst-statistics' ) }
			</button>
		</div>
	);
}

/**
 * Single saved campaign link row with edit trigger, visitor pill, copy, and delete controls.
 *
 * @param {CampaignPopoverLinkRowProps} props - Component props.
 * @return {JSX.Element} Saved link row.
 */
export const CampaignPopoverLinkRow: React.FC<CampaignPopoverLinkRowProps> = ({
	link,
	isEditing,
	isCopied,
	isConfirmingDelete,
	isDeleting,
	onEdit,
	onCopy,
	onRequestDelete,
	onConfirmDelete,
	onCancelDelete
}) => {
	const presetLabel = getPresetDisplayLabel( link.preset, link.source );
	const displayTitle = link.campaign || presetLabel;
	const subtext = formatLinkSubtext( link );
	const visitorsText = sprintf(

		/* translators: %s is the formatted visitor count for this link. */
		_n( '%s visitor', '%s visitors', link.visitors, 'burst-statistics' ),
		formatNumber( link.visitors, 0, false )
	);

	return (
		<div
			className={ `flex items-center gap-2 px-5 py-2.5 transition-colors ${
				isEditing ? 'bg-green-50/70' : 'hover:bg-gray-50'
			}` }
		>
			<button
				type="button"
				onClick={ onEdit }
				aria-label={ sprintf(

					/* translators: %s is the campaign link name. */
					__( 'Edit %s link', 'burst-statistics' ),
					displayTitle
				) }
				title={ link.url }
				className="flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 border-0 bg-transparent p-0 text-left"
			>
				<span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-gray-200 bg-gray-50 text-text-gray">
					<CampaignChannelIcon preset={ link.preset } />
				</span>
				<span className="min-w-0 flex-1">
					<span className="block truncate text-sm font-semibold text-text-black">
						{ displayTitle }
					</span>
					<span className="block truncate text-xs text-text-gray">
						{ subtext }
					</span>
				</span>
			</button>

			{ isConfirmingDelete ? (
				renderDeleteConfirmation( isDeleting, onConfirmDelete, onCancelDelete )
			) : (
				<div className="flex shrink-0 items-center gap-1">
					<span className="mr-1 rounded-full border border-gray-200 bg-gray-100 px-2 py-0.5 text-xs font-medium text-text-gray">
						{ visitorsText }
					</span>
					<button
						type="button"
						aria-label={ sprintf(

							/* translators: %s is the campaign link name. */
							__( 'Copy %s link', 'burst-statistics' ),
							displayTitle
						) }
						onClick={ onCopy }
						className="flex h-7 w-7 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-text-gray transition-colors hover:bg-gray-200/70 hover:text-text-black"
					>
						{ isCopied ? (
							<Check size={ 14 } className="text-green-700" />
						) : (
							<Copy size={ 14 } />
						) }
					</button>
					<button
						type="button"
						aria-label={ sprintf(

							/* translators: %s is the campaign link name. */
							__( 'Delete %s link', 'burst-statistics' ),
							displayTitle
						) }
						onClick={ onRequestDelete }
						className="flex h-7 w-7 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-text-gray transition-colors hover:bg-red-50 hover:text-red-700"
					>
						<Trash2 size={ 14 } />
					</button>
				</div>
			) }
		</div>
	);
};
