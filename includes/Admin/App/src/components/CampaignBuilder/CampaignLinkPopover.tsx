import React, { Suspense, lazy, useEffect, useRef } from 'react';
import { __ } from '@wordpress/i18n';
import type { DeleteCampaignLinkResponse, SaveCampaignLinkResponse } from './useCampaignLinks';
import { useCampaignPopoverState } from './useCampaignPopoverState';
import { CampaignPopoverHeader } from './CampaignPopoverHeader';
import { CampaignChannelChips } from './CampaignChannelChips';
import { CampaignMoreUtmFields } from './CampaignMoreUtmFields';
import { CampaignUrlPreview } from './CampaignUrlPreview';
import { CampaignPopoverActions } from './CampaignPopoverActions';
import { CampaignPopoverFooter } from './CampaignPopoverFooter';
import { CampaignLazyErrorBoundary } from './CampaignLazyErrorBoundary';

const CampaignPostPicker = lazy( () =>
	import( './CampaignPostPicker' ).then( ( module ) => ({ default: module.CampaignPostPicker }) )
);

export interface CampaignLinkPopoverProps {
	postId: number;
	postSlug: string;
	postTitle?: string;
	permalink: string;
	pageUrl?: string;
	initialCampaign?: string;
	initialLinksCount?: number;
	allowPostSelect?: boolean;
	arrowOffsetLeft?: number;
	constrainHeight?: boolean;
	maxHeight?: number;
	showFooter?: boolean;
	onViewCampaigns?: ( campaign: string ) => void;
	onSaved?: ( response: SaveCampaignLinkResponse ) => void;
	onDeleted?: ( response: DeleteCampaignLinkResponse ) => void;
	onClose: () => void;
}

/**
 * Resolve overflow classes and optional pixel max-height constraint for the dialog container.
 *
 * @param {boolean} constrainHeight - Legacy flag enabling internal scrolling.
 * @param {number}  [maxHeight]     - Computed pixel cap for fixed viewport overlays.
 * @return {{ overflowClass: string; style?: React.CSSProperties }} Container layout props.
 */
function resolveDialogLayout( constrainHeight: boolean, maxHeight?: number ): { overflowClass: string; style?: React.CSSProperties } {
	if ( 'number' === typeof maxHeight ) {
		return {
			overflowClass: 'overflow-y-auto',
			style: { maxHeight: `${ maxHeight }px` }
		};
	}
	if ( constrainHeight ) {
		return { overflowClass: 'max-h-[calc(100vh-110px)] overflow-y-auto' };
	}
	return { overflowClass: 'overflow-hidden' };
}

/**
 * Manage focus when popover opens and restore it to trigger element on unmount.
 *
 * @param {React.RefObject<HTMLDivElement|null>} dialogRef - Dialog DOM node ref.
 */
function usePopoverFocus( dialogRef: React.RefObject<HTMLDivElement | null> ) {
	const triggerElementRef = useRef<HTMLElement | null>( null );

	useEffect( () => {
		triggerElementRef.current = document.activeElement as HTMLElement | null;

		const timer = setTimeout( () => {
			if ( dialogRef.current ) {
				const firstFocusable = dialogRef.current.querySelector<HTMLElement>(
					'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
				);
				if ( firstFocusable ) {
					firstFocusable.focus();
				} else {
					dialogRef.current.focus();
				}
			}
		}, 0 );

		return () => {
			clearTimeout( timer );
			triggerElementRef.current?.focus();
		};
	}, [ dialogRef ]);
}

interface CampaignNameInputProps {
	campaign: string;
	onChange: ( val: string ) => void;
}

/**
 * Campaign name text input and explanatory caption.
 *
 * @param {CampaignNameInputProps} props - Component props.
 * @return {JSX.Element} Text input row.
 */
const CampaignNameInput: React.FC<CampaignNameInputProps> = ({ campaign, onChange }) => (
	<div className="flex flex-col gap-1.5">
		<label htmlFor="bc-campaign" className="text-base font-semibold text-text-black">
			{ __( 'Campaign name', 'burst-statistics' ) }
		</label>
		<input
			id="bc-campaign"
			type="text"
			value={ campaign }
			onChange={ ( e ) => onChange( e.target.value ) }
			className="h-10 w-full box-border rounded-md border border-gray-400 bg-white px-3 text-md text-text-black focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
		/>
		<div className="text-sm leading-4 text-text-gray">
			{ __( 'Defaults to the post slug. Reuse a name to group links from several posts.', 'burst-statistics' ) }
		</div>
	</div>
);

interface CampaignPopoverBodyProps {
	state: ReturnType<typeof useCampaignPopoverState>;
	allowPostSelect: boolean;
}

/**
 * Inner body containing target selector, preset chips, UTM fields, URL preview, and actions.
 *
 * @param {CampaignPopoverBodyProps} props - Component props.
 * @return {JSX.Element} Popover body contents.
 */
const CampaignPopoverBody: React.FC<CampaignPopoverBodyProps> = ({ state, allowPostSelect }) => (
	<div className="flex flex-col gap-[18px] px-5 pt-2 pb-5">
		{ allowPostSelect && (
			<CampaignLazyErrorBoundary fallback={ null }>
				<Suspense fallback={ null }>
					<CampaignPostPicker selected={ state.target } onSelect={ state.handleTargetChange } />
				</Suspense>
			</CampaignLazyErrorBoundary>
		) }

		{ null !== state.editingLinkId && (
			<div className="flex items-center justify-between gap-2 rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-900">
				<span>{ __( 'Editing existing campaign link', 'burst-statistics' ) }</span>
				<button
					type="button"
					onClick={ state.handleCancelEdit }
					className="cursor-pointer border-0 bg-transparent p-0 text-sm font-semibold text-green-800 hover:underline"
				>
					{ __( 'Cancel', 'burst-statistics' ) }
				</button>
			</div>
		) }

		<CampaignChannelChips
			presets={ state.presets }
			selectedPreset={ state.preset }
			onSelect={ state.handleSelectChip }
		/>

		<CampaignNameInput
			campaign={ state.campaign }
			onChange={ ( val ) => {
				state.setCampaignEdited( true );
				state.setCampaign( val );
				state.resetCopied();
			} }
		/>

		<CampaignMoreUtmFields
			moreOpen={ state.moreOpen }
			noSource={ state.noSource }
			source={ state.source }
			medium={ state.medium }
			term={ state.term }
			content={ state.content }
			onToggle={ () => state.setMoreOpen( ( prev ) => ! prev ) }
			onSourceChange={ ( val ) => {
				state.setSource( val );
				state.resetCopied();
			} }
			onMediumChange={ ( val ) => {
				state.setMedium( val );
				state.resetCopied();
			} }
			onTermChange={ ( val ) => {
				state.setTerm( val );
				state.resetCopied();
			} }
			onContentChange={ ( val ) => {
				state.setContent( val );
				state.resetCopied();
			} }
		/>

		<CampaignUrlPreview
			cleanBase={ state.baseSegments.cleanBase }
			fragment={ state.baseSegments.fragment }
			queryParts={ state.queryParts }
		/>

		{ state.saveError && (
			<div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
				{ state.saveError }
			</div>
		) }

		<CampaignPopoverActions
			copied={ state.copied }
			saving={ state.saving }
			isEditing={ null !== state.editingLinkId }
			shareUrl={ state.shareUrl }
			shareLabel={ state.activePresetObj.label }
			isExternalInvalid={ Boolean( state.target.isExternalInvalid ) }
			onCopy={ state.handleCopy }
			onSaveEdit={ () => {
				void state.handleSaveEdit();
			} }
			onSharePersist={ () => {
				void state.persistCurrentLink();
			} }
		/>
	</div>
);

interface CampaignPopoverArrowProps {
	offsetLeft?: number;
}

const CampaignPopoverArrow: React.FC<CampaignPopoverArrowProps> = ({ offsetLeft }) => {
	if ( 'number' !== typeof offsetLeft ) {
		return null;
	}
	return (
		<div
			aria-hidden="true"
			style={{ left: `${ offsetLeft }px` }}
			className="pointer-events-none absolute -top-[7px] z-20 h-3.5 w-3.5 rotate-45 border-t border-l border-gray-300 bg-white"
		/>
	);
};

/**
 * Interactive UTM campaign link generator popover used across Posts list, Block Editor, and Sources -> Campaigns.
 *
 * @param {CampaignLinkPopoverProps} props - Component props.
 * @return {JSX.Element} Anchored Campaign link dialog.
 */
export const CampaignLinkPopover: React.FC<CampaignLinkPopoverProps> = ({
	postId,
	postSlug,
	postTitle = '',
	permalink,
	pageUrl = '',
	initialCampaign,
	initialLinksCount = 0,
	allowPostSelect = false,
	arrowOffsetLeft,
	constrainHeight = false,
	maxHeight,
	showFooter = true,
	onViewCampaigns,
	onSaved,
	onDeleted,
	onClose
}) => {
	const state = useCampaignPopoverState({
		postId,
		postSlug,
		postTitle,
		permalink,
		pageUrl,
		initialCampaign,
		initialLinksCount,
		onSaved,
		onDeleted,
		onClose
	});

	const { overflowClass, style: dialogStyle } = resolveDialogLayout( constrainHeight, maxHeight );
	const dialogRef = useRef<HTMLDivElement | null>( null );
	usePopoverFocus( dialogRef );

	return (
		<div className="relative">
			<CampaignPopoverArrow offsetLeft={ arrowOffsetLeft } />

			<div
				ref={ dialogRef }
				tabIndex={ -1 }
				role="dialog"
				aria-label={ __( 'Create campaign link', 'burst-statistics' ) }
				style={ dialogStyle }
				className={ `w-[400px] max-w-[calc(100vw-24px)] rounded-xl border border-gray-300 bg-white text-left font-sans text-text-black shadow-[0_16px_40px_rgba(16,24,16,0.16),0_2px_6px_rgba(16,24,16,0.08)] outline-none ${ overflowClass }` }
			>
				<CampaignPopoverHeader onClose={ onClose } />
				<CampaignPopoverBody state={ state } allowPostSelect={ allowPostSelect } />
				<CampaignPopoverFooter
					postId={ state.target.postId }
					linksConfig={{
						links: state.links,
						linksExpanded: state.linksExpanded,
						editingLinkId: state.editingLinkId,
						copiedRowId: state.copiedRowId,
						deletingId: state.deletingId,
						onToggleLinks: state.toggleLinksExpanded,
						onEditLink: state.handleEditLink,
						onCopyRow: state.handleCopyRow,
						onDeleteLink: state.handleDeleteLink
					}}
					summaryCount={ state.summaryCount }
					summaryVisitors={ state.summaryVisitors }
					effectiveCampaign={ state.effectiveCampaign }
					showMetaFooter={ showFooter }
					onViewCampaigns={ onViewCampaigns }
				/>
			</div>
		</div>
	);
};
