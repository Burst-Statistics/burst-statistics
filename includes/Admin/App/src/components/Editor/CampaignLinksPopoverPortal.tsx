import React, { Suspense } from 'react';
import { createPortal } from 'react-dom';
import type { PopoverCoords } from '@/components/CampaignBuilder/popoverPosition';
import {
	LazyCampaignLinkPopover,
	LazyCampaignLinksUpsellCard
} from '@/components/CampaignBuilder/lazyCampaignComponents';
import { CampaignLazyErrorBoundary } from '@/components/CampaignBuilder/CampaignLazyErrorBoundary';

export interface EditorPostData {
	id: number;
	status: string;
	title: string;
	permalink: string;
	pageUrl: string;
	slug: string;
}

interface CampaignLinksPopoverPortalProps {
	isOpen: boolean;
	isLicensed: boolean;
	post: EditorPostData | null;
	linksCount: number;
	coords: PopoverCoords;
	wrapperRef: React.RefObject<HTMLDivElement>;
	onSaved: () => void;
	onDeleted: () => void;
	onClose: () => void;
}

/**
 * Portaled Campaign link popover (or Pro upsell card) anchored to the editor toolbar.
 *
 * @param {CampaignLinksPopoverPortalProps} props - Component props.
 * @return {JSX.Element|null} Portal element or null when closed.
 */
export const CampaignLinksPopoverPortal: React.FC<CampaignLinksPopoverPortalProps> = ({
	isOpen,
	isLicensed,
	post,
	linksCount,
	coords,
	wrapperRef,
	onSaved,
	onDeleted,
	onClose
}) => {
	if ( ! isOpen || ! post || 'undefined' === typeof document ) {
		return null;
	}

	return createPortal(
		<div
			ref={ wrapperRef }
			className="burst"
			style={{
				position: 'fixed',
				top: `${ coords.top }px`,
				left: `${ coords.left }px`,
				zIndex: 150000,
				margin: 0
			}}
		>
			<div className="font-sans text-text-black">
				<CampaignLazyErrorBoundary fallback={ null }>
					<Suspense fallback={ null }>
						{ isLicensed ? (
							<LazyCampaignLinkPopover
								key={ post.id }
								postId={ post.id }
								postSlug={ post.slug }
								postTitle={ post.title }
								permalink={ post.permalink }
								pageUrl={ post.pageUrl }
								initialLinksCount={ linksCount }
								arrowOffsetLeft={ coords.arrowLeft }
								constrainHeight={ true }
								maxHeight={ coords.maxHeight }
								onSaved={ onSaved }
								onDeleted={ onDeleted }
								onClose={ onClose }
							/>
						) : (
							<LazyCampaignLinksUpsellCard onClose={ onClose } />
						) }
					</Suspense>
				</CampaignLazyErrorBoundary>
			</div>
		</div>,
		document.body
	);
};
