import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import {
	buildCampaignQueryParts,
	buildCampaignUrl,
	cleanUtmValue,
	copyTextToClipboard,
	getCampaignPresets,
	getShareIntentUrl,
	resolvePresetId,
	splitBaseAndFragment,
	type CampaignPreset,
	type CampaignPresetId,
	type CampaignUtmFields
} from './campaignUrl';
import type {
	CampaignLinkRecord,
	DeleteCampaignLinkResponse,
	SaveCampaignLinkResponse
} from './useCampaignLinks';
import type { SelectedTargetPage } from './CampaignPostPicker';
import { useCampaignSummarySync } from './useCampaignSummarySync';
import { useCampaignSaveLifecycle } from './useCampaignSaveLifecycle';
import { useTimedCopiedId } from './useTimedCopiedFlag';

export interface UseCampaignPopoverStateArgs {
	postId: number;
	postSlug: string;
	postTitle: string;
	permalink: string;
	pageUrl: string;
	initialCampaign?: string;
	initialLinksCount: number;
	onSaved?: ( response: SaveCampaignLinkResponse ) => void;
	onDeleted?: ( response: DeleteCampaignLinkResponse ) => void;
	onClose: () => void;
}

/**
 * Resolve initial source and medium values from the active preset.
 *
 * @param {CampaignPresetId} presetId - Selected preset key.
 * @return {{ source: string; medium: string; isOther: boolean }} Source/medium pair.
 */
function resolvePresetDefaults( presetId: CampaignPresetId ) {
	const presets = getCampaignPresets();
	const found = presets.find( ( p ) => p.id === presetId ) || presets[0];
	return {
		source: found.source,
		medium: found.medium,
		isOther: 'other' === found.id
	};
}

/**
 * Manage UTM channel preset and parameter inputs for the Campaign link popover.
 *
 * @param {string}      postSlug        - Active post slug fallback.
 * @param {string|void} initialCampaign - Explicit initial campaign override.
 * @return {object} UTM field state and update helpers.
 */
function useUtmFieldsState( postSlug: string, initialCampaign?: string ) {
	const initialPreset = resolvePresetId( String( window.burst_settings?.campaign_last_preset || 'newsletter' ) );
	const defaults = resolvePresetDefaults( initialPreset );

	const [ preset, setPreset ] = useState<CampaignPresetId>( initialPreset );
	const [ source, setSource ] = useState<string>( defaults.source );
	const [ medium, setMedium ] = useState<string>( defaults.medium );
	const [ campaignEdited, setCampaignEdited ] = useState<boolean>( false );
	const [ campaign, setCampaign ] = useState<string>( initialCampaign || postSlug );
	const [ term, setTerm ] = useState<string>( '' );
	const [ content, setContent ] = useState<string>( '' );
	const [ moreOpen, setMoreOpen ] = useState<boolean>( defaults.isOther );

	const applyPreset = ( presetId: CampaignPresetId, forceMore: boolean = false ) => {
		const next = resolvePresetDefaults( presetId );
		setPreset( presetId );
		setSource( next.source );
		setMedium( next.medium );
		setMoreOpen( forceMore ? true : next.isOther );
	};

	const syncDefaultCampaign = ( slug: string ) => {
		if ( ! campaignEdited ) {
			setCampaign( initialCampaign || slug );
		}
	};

	return {
		preset,
		source,
		medium,
		campaign,
		term,
		content,
		moreOpen,
		applyPreset,
		syncDefaultCampaign,
		setMoreOpen,
		setCampaignEdited,
		setCampaign,
		setSource,
		setMedium,
		setTerm,
		setContent
	};
}

/**
 * Dismiss popover cleanly on Escape key press.
 *
 * @param {Function} onClose - Close callback.
 */
function useEscapeDismiss( onClose: () => void ) {
	useEffect( () => {
		const onKeyDown = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key ) {
				onClose();
			}
		};
		window.addEventListener( 'keydown', onKeyDown );
		return () => window.removeEventListener( 'keydown', onKeyDown );
	}, [ onClose ]);
}

/**
 * Derive memoized base segments, query preview parts, built URL, and optional share intent URL.
 *
 * @param {string}            baseUrl - Selected target base URL.
 * @param {CampaignPresetId}  preset  - Active preset ID.
 * @param {CampaignUtmFields} fields  - Normalized UTM input fields.
 * @return {object} Memoized URL preview values.
 */
function useDerivedCampaignUrls( baseUrl: string, preset: CampaignPresetId, fields: CampaignUtmFields ) {
	const baseSegments = useMemo( () => splitBaseAndFragment( baseUrl ), [ baseUrl ]);
	const queryParts = useMemo( () => buildCampaignQueryParts( baseUrl, fields ), [ baseUrl, fields ]);
	const builtUrl = useMemo( () => buildCampaignUrl( baseUrl, fields ), [ baseUrl, fields ]);
	const shareUrl = useMemo( () => getShareIntentUrl( preset, builtUrl ), [ preset, builtUrl ]);

	return { baseSegments, queryParts, builtUrl, shareUrl };
}

/**
 * Determine whether a saved link requires expanding the advanced UTM options section on edit.
 */
function hasCustomUtmParameters( link: CampaignLinkRecord, presetId: CampaignPresetId ): boolean {
	if ( 'other' === presetId || '' !== link.term || '' !== link.content ) {
		return true;
	}
	const defaults = resolvePresetDefaults( presetId );
	return link.source !== defaults.source || link.medium !== defaults.medium;
}

function buildTrackedUtmSetters(
	markUserEdited: () => void,
	utm: ReturnType<typeof useUtmFieldsState>
) {
	const track = <T>( setter: ( val: T ) => void ) => ( val: T ) => {
		markUserEdited();
		setter( val );
	};

	return {
		setMoreOpen: track( utm.setMoreOpen ),
		setCampaignEdited: track( utm.setCampaignEdited ),
		setCampaign: track( utm.setCampaign ),
		setSource: track( utm.setSource ),
		setMedium: track( utm.setMedium ),
		setTerm: track( utm.setTerm ),
		setContent: track( utm.setContent )
	};
}

/**
 * Manage expanded/collapsed state for the footer links list, auto-expanding when links exist.
 */
function useLinksExpansion( linksCount: number ) {
	const [ userToggledExpanded, setUserToggledExpanded ] = useState<boolean | null>( null );
	const linksExpanded = null !== userToggledExpanded ? userToggledExpanded : 0 < linksCount;

	const resetExpansion = useCallback( () => {
		setUserToggledExpanded( null );
	}, []);

	const toggleLinksExpanded = useCallback( () => {
		setUserToggledExpanded( ( prev ) => ! ( null !== prev ? prev : 0 < linksCount ) );
	}, [ linksCount ]);

	return { linksExpanded, resetExpansion, toggleLinksExpanded };
}

/**
 * Populate UTM input state from an existing saved campaign link record.
 */
function populateUtmFromLink( link: CampaignLinkRecord, utm: ReturnType<typeof useUtmFieldsState> ): void {
	const nextPreset = resolvePresetId( link.preset );
	utm.applyPreset( nextPreset, hasCustomUtmParameters( link, nextPreset ) );
	utm.setSource( link.source );
	utm.setMedium( link.medium );
	utm.setCampaignEdited( true );
	utm.setCampaign( link.campaign );
	utm.setTerm( link.term );
	utm.setContent( link.content );
}

function resetFormFromPost(
	slug: string,
	utm: ReturnType<typeof useUtmFieldsState>,
	setEditingLinkId: React.Dispatch<React.SetStateAction<number | null>>,
	initialCampaign?: string
): void {
	setEditingLinkId( null );
	const fallbackPreset = resolvePresetId( String( window.burst_settings?.campaign_last_preset || 'newsletter' ) );
	utm.applyPreset( fallbackPreset );
	utm.setCampaignEdited( false );
	utm.setCampaign( initialCampaign || slug );
	utm.setTerm( '' );
	utm.setContent( '' );
}

/**
 * Manage saved-row copy and delete actions for the footer links list.
 */
function useRowActions(
	editingLinkId: number | null,
	resetEditForm: () => void,
	setSaveError: ( msg: string ) => void,
	deleteExistingLink: ( link: CampaignLinkRecord ) => Promise<boolean>
) {
	const { copiedId: copiedRowId, markCopied: markRowCopied } = useTimedCopiedId();

	const handleCopyRow = async( link: CampaignLinkRecord ) => {
		const ok = await copyTextToClipboard( link.url );
		if ( ! ok ) {
			setSaveError( __( 'Could not copy link to clipboard. Please copy it manually from the preview below.', 'burst-statistics' ) );
			return;
		}
		markRowCopied( link.id );
	};

	const handleDeleteLink = async( link: CampaignLinkRecord ): Promise<boolean> => {
		const deleted = await deleteExistingLink( link );
		if ( deleted && editingLinkId === link.id ) {
			resetEditForm();
		}
		return deleted;
	};

	return { copiedRowId, handleCopyRow, handleDeleteLink };
}

function findActivePreset( presets: CampaignPreset[], presetId: CampaignPresetId ): CampaignPreset {
	return presets.find( ( p ) => p.id === presetId ) || presets[0];
}

/**
 * Resolve derived campaign field values for URL preview and save payloads.
 */
function useDerivedPopoverModel(
	target: SelectedTargetPage,
	utm: ReturnType<typeof useUtmFieldsState>,
	presets: CampaignPreset[]
) {
	const effectiveCampaign = utm.campaign.trim() || target.slug;
	const utmFields = useMemo(
		() => ({ source: utm.source, medium: utm.medium, campaign: effectiveCampaign, term: utm.term, content: utm.content }),
		[ utm.source, utm.medium, effectiveCampaign, utm.term, utm.content ]
	);
	const { baseSegments, queryParts, builtUrl, shareUrl } = useDerivedCampaignUrls( target.baseUrl, utm.preset, utmFields );
	const activePresetObj = findActivePreset( presets, utm.preset );
	const noSource = '' === cleanUtmValue( utm.source );

	return { effectiveCampaign, baseSegments, queryParts, builtUrl, shareUrl, activePresetObj, noSource };
}

/**
 * State hook managing presets, UTM inputs, remote summary fetch, clipboard copy, and persistence.
 *
 * @param {UseCampaignPopoverStateArgs} args - Incoming target metadata and callbacks.
 * @return {object} UI state and event handlers.
 */
export function useCampaignPopoverState({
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
}: UseCampaignPopoverStateArgs ) {
	const utm = useUtmFieldsState( postSlug, initialCampaign );
	const [ target, setTarget ] = useState<SelectedTargetPage>({
		postId,
		title: postTitle,
		slug: postSlug,
		baseUrl: permalink,
		pageUrl,
		isExternalInvalid: false
	});
	const [ editingLinkId, setEditingLinkId ] = useState<number | null>( null );

	const userEditedRef = useRef<boolean>( false );
	const syncCampaignRef = useRef( utm.syncDefaultCampaign );
	syncCampaignRef.current = utm.syncDefaultCampaign;

	const presets: CampaignPreset[] = useMemo( () => getCampaignPresets(), []);

	useEscapeDismiss( onClose );

	const {
		links,
		summaryCount,
		summaryVisitors,
		setLinks,
		setSummaryCount,
		setSummaryVisitors
	} = useCampaignSummarySync(
		target.postId,
		initialLinksCount,
		( loadedPreset ) => {
			if ( ! userEditedRef.current ) {
				utm.applyPreset( loadedPreset );
			}
		}
	);
	const { linksExpanded, resetExpansion, toggleLinksExpanded } = useLinksExpansion( links.length );

	useEffect( () => {
		setTarget({
			postId,
			title: postTitle,
			slug: postSlug,
			baseUrl: permalink,
			pageUrl,
			isExternalInvalid: false
		});
		setEditingLinkId( null );
		resetExpansion();
		syncCampaignRef.current( postSlug );
	}, [ postId, postSlug, postTitle, permalink, pageUrl, resetExpansion ]);

	const {
		effectiveCampaign,
		baseSegments,
		queryParts,
		builtUrl,
		shareUrl,
		activePresetObj,
		noSource
	} = useDerivedPopoverModel( target, utm, presets );

	const resetEditForm = useCallback( () => {
		resetFormFromPost( target.slug, utm, setEditingLinkId, initialCampaign );
	}, [ initialCampaign, target.slug, utm ]);

	const saveLifecycle = useCampaignSaveLifecycle({
		target,
		editingLinkId,
		preset: utm.preset,
		effectiveCampaign,
		source: utm.source,
		medium: utm.medium,
		term: utm.term,
		content: utm.content,
		builtUrl,
		onSaved,
		onDeleted,
		onEditComplete: resetEditForm,
		setLinks,
		setSummaryCount,
		setSummaryVisitors
	});

	const { copiedRowId, handleCopyRow, handleDeleteLink } = useRowActions(
		editingLinkId,
		resetEditForm,
		saveLifecycle.setSaveError,
		saveLifecycle.deleteExistingLink
	);

	const markUserEdited = () => {
		userEditedRef.current = true;
	};

	const clearTransientStatus = () => {
		saveLifecycle.resetCopied();
		saveLifecycle.setSaveError( '' );
	};

	const handleSelectChip = ( selected: CampaignPreset ) => {
		markUserEdited();
		utm.applyPreset( selected.id, 'other' === selected.id );
		clearTransientStatus();
	};

	const handleTargetChange = ( next: SelectedTargetPage ) => {
		userEditedRef.current = false;
		setTarget( next );
		resetExpansion();
		clearTransientStatus();
		if ( null !== editingLinkId ) {
			resetFormFromPost( next.slug, utm, setEditingLinkId, initialCampaign );
		} else {
			utm.syncDefaultCampaign( next.slug );
		}
	};

	const handleEditLink = ( link: CampaignLinkRecord ) => {
		markUserEdited();
		setEditingLinkId( link.id );
		populateUtmFromLink( link, utm );
		clearTransientStatus();
	};

	const handleCancelEdit = () => {
		resetEditForm();
		clearTransientStatus();
	};

	return {
		target,
		links,
		editingLinkId,
		linksExpanded,
		copiedRowId,
		presets,
		preset: utm.preset,
		activePresetObj,
		source: utm.source,
		medium: utm.medium,
		campaign: utm.campaign,
		term: utm.term,
		content: utm.content,
		moreOpen: utm.moreOpen,
		copied: saveLifecycle.copied,
		saving: saveLifecycle.saving,
		deletingId: saveLifecycle.deletingId,
		saveError: saveLifecycle.saveError,
		summaryCount,
		summaryVisitors,
		effectiveCampaign,
		baseSegments,
		queryParts,
		shareUrl,
		noSource,
		resetCopied: saveLifecycle.resetCopied,
		...buildTrackedUtmSetters( markUserEdited, utm ),
		handleSelectChip,
		handleTargetChange,
		handleEditLink,
		handleCancelEdit,
		handleCopyRow,
		handleDeleteLink,
		toggleLinksExpanded,
		persistCurrentLink: saveLifecycle.persistCurrentLink,
		handleSaveEdit: saveLifecycle.handleSaveEdit,
		handleCopy: saveLifecycle.handleCopy
	};
}
