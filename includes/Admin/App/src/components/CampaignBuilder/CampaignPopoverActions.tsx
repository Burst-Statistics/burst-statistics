import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Check, Copy, ExternalLink } from 'lucide-react';

interface CampaignPopoverActionsProps {
	copied: boolean;
	saving?: boolean;
	isEditing?: boolean;
	shareUrl: string | null;
	shareLabel: string;
	isExternalInvalid: boolean;
	onCopy: () => void;
	onSaveEdit?: () => void;
	onSharePersist: () => void;
}

/**
 * Render primary button icon and label according to save, edit, and copy state.
 */
function renderPrimaryButtonLabel( saving: boolean, isEditing: boolean, copied: boolean ): React.ReactNode {
	if ( saving ) {
		return <span>{ __( 'Saving…', 'burst-statistics' ) }</span>;
	}
	if ( isEditing ) {
		return (
			<>
				<Check size={ 16 } strokeWidth={ 2.5 } />
				<span>{ __( 'Save changes', 'burst-statistics' ) }</span>
			</>
		);
	}
	if ( copied ) {
		return (
			<>
				<Check size={ 16 } strokeWidth={ 2.5 } />
				<span>{ __( 'Copied', 'burst-statistics' ) }</span>
			</>
		);
	}
	return (
		<>
			<Copy size={ 16 } />
			<span>{ __( 'Copy link', 'burst-statistics' ) }</span>
		</>
	);
}

/**
 * Primary "Copy link" (or "Save changes" while editing) button and optional secondary share button.
 *
 * @param {CampaignPopoverActionsProps} props - Component props.
 * @return {JSX.Element} Action buttons row.
 */
export const CampaignPopoverActions: React.FC<CampaignPopoverActionsProps> = ({
	copied,
	saving = false,
	isEditing = false,
	shareUrl,
	shareLabel,
	isExternalInvalid,
	onCopy,
	onSaveEdit,
	onSharePersist
}) => {
	const handlePrimaryClick = isEditing && onSaveEdit ? onSaveEdit : onCopy;

	return (
		<div className="flex flex-col sm:flex-row gap-2">
			<button
				type="button"
				disabled={ saving }
				onClick={ handlePrimaryClick }
				className="flex h-11 min-h-11 min-w-0 flex-none sm:flex-1 cursor-pointer items-center justify-center gap-2 rounded-lg border-0 bg-green-700 text-md font-semibold text-white transition-colors hover:bg-green-800 disabled:cursor-not-allowed disabled:opacity-60"
			>
				{ renderPrimaryButtonLabel( saving, isEditing, copied ) }
			</button>

		{ shareUrl && (
			<a
				href={ shareUrl }
				target="_blank"
				rel="noopener noreferrer"
				onClick={ ( e ) => {
					if ( isExternalInvalid || saving ) {
						e.preventDefault();
					}
					if ( ! saving ) {
						onSharePersist();
					}
				} }
				className="box-border flex h-11 shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-gray-300 bg-white px-3.5 text-md font-semibold text-text-black! no-underline transition-colors hover:bg-gray-50"
			>
				<span>
					{ sprintf(

						/* translators: %s is the social network label, e.g. LinkedIn, Facebook, X. */
						__( 'Share on %s', 'burst-statistics' ),
						shareLabel
					) }
				</span>
				<ExternalLink size={ 13 } />
			</a>
		) }
		</div>
	);
};
