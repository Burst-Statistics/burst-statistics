import React, { useEffect, useState } from 'react';
import type { CampaignLinkRecord } from './useCampaignLinks';
import { CampaignPopoverLinkRow } from './CampaignPopoverLinkRow';

interface CampaignPopoverLinksListProps {
	links: CampaignLinkRecord[];
	editingLinkId: number | null;
	copiedRowId: number | null;
	deletingId: number | null;
	onEditLink: ( link: CampaignLinkRecord ) => void;
	onCopyRow: ( link: CampaignLinkRecord ) => void;
	onDeleteLink: ( link: CampaignLinkRecord ) => Promise<boolean>;
}

/**
 * Expandable list of saved campaign links inside the Campaign link popover.
 * Supports viewing visitor counts, clicking to edit, copying URLs, and inline-confirmed deletion.
 *
 * @param {CampaignPopoverLinksListProps} props - Component props.
 * @return {JSX.Element} Saved links list.
 */
export const CampaignPopoverLinksList: React.FC<CampaignPopoverLinksListProps> = ({
	links,
	editingLinkId,
	copiedRowId,
	deletingId,
	onEditLink,
	onCopyRow,
	onDeleteLink
}) => {
	const [ confirmDeleteId, setConfirmDeleteId ] = useState<number | null>( null );

	useEffect( () => {
		if ( null !== confirmDeleteId && ! links.some( ( item ) => item.id === confirmDeleteId ) ) {
			setConfirmDeleteId( null );
		}
	}, [ links, confirmDeleteId ]);

	return (
		<div className="max-h-[210px] divide-y divide-gray-200 overflow-y-auto border-t border-gray-200 bg-white">
			{ links.map( ( link ) => (
				<CampaignPopoverLinkRow
					key={ link.id }
					link={ link }
					isEditing={ editingLinkId === link.id }
					isCopied={ copiedRowId === link.id }
					isConfirmingDelete={ confirmDeleteId === link.id }
					isDeleting={ deletingId === link.id }
					onEdit={ () => {
						setConfirmDeleteId( null );
						onEditLink( link );
					} }
					onCopy={ () => onCopyRow( link ) }
					onRequestDelete={ () => setConfirmDeleteId( link.id ) }
					onConfirmDelete={ async() => {
						const deleted = await onDeleteLink( link );
						if ( deleted ) {
							setConfirmDeleteId( null );
						}
					} }
					onCancelDelete={ () => setConfirmDeleteId( null ) }
				/>
			) ) }
		</div>
	);
};
