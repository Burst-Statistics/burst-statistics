import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import {
	cleanUtmValue,
	copyTextToClipboard,
	type CampaignPresetId
} from './campaignUrl';
import {
	deleteCampaignLink,
	saveCampaignLink,
	type CampaignLinkRecord,
	type DeleteCampaignLinkResponse,
	type SaveCampaignLinkPayload,
	type SaveCampaignLinkResponse
} from './useCampaignLinks';
import type { SelectedTargetPage } from './CampaignPostPicker';
import { useTimedCopiedFlag } from './useTimedCopiedFlag';

interface UseCampaignSaveLifecycleArgs {
	target: SelectedTargetPage;
	editingLinkId: number | null;
	preset: CampaignPresetId;
	effectiveCampaign: string;
	source: string;
	medium: string;
	term: string;
	content: string;
	builtUrl: string;
	onSaved?: ( response: SaveCampaignLinkResponse ) => void;
	onDeleted?: ( response: DeleteCampaignLinkResponse ) => void;
	onEditComplete?: () => void;
	setLinks: React.Dispatch<React.SetStateAction<CampaignLinkRecord[]>>;
	setSummaryCount: React.Dispatch<React.SetStateAction<number>>;
	setSummaryVisitors: React.Dispatch<React.SetStateAction<number>>;
}

/**
 * Remember last selected preset globally across subsequent popover opens.
 *
 * @param {string} savedPreset - Persisted preset key.
 */
function rememberSavedPreset( savedPreset: string ): void {
	if ( window.burst_settings ) {
		window.burst_settings.campaign_last_preset = savedPreset;
	}
}

/**
 * Extract human-readable error message from caught error value.
 *
 * @param {unknown} err      - Caught error value.
 * @param {string}  fallback - Fallback localized message.
 * @return {string} Localized error message.
 */
function extractErrorMessage( err: unknown, fallback: string ): string {
	if ( err instanceof Error && '' !== err.message ) {
		return err.message;
	}
	return fallback;
}

/**
 * Execute a campaign link API request with consistent error formatting.
 *
 * @param {Function} requestFn - Async request callback.
 * @param {string}   fallback  - Fallback localized error message.
 * @return {Promise<{ ok: true; response: T } | { ok: false; error: string }>} Request outcome.
 */
async function executeRequest<T>( requestFn: () => Promise<T>, fallback: string ): Promise<
	{ ok: true; response: T } | { ok: false; error: string }
> {
	try {
		const response = await requestFn();
		return { ok: true, response };
	} catch ( err ) {
		return { ok: false, error: extractErrorMessage( err, fallback ) };
	}
}

/**
 * Build the API save payload, attaching the existing link ID when editing.
 */
function buildSavePayload(
	args: Pick<
		UseCampaignSaveLifecycleArgs,
		'target' | 'editingLinkId' | 'preset' | 'effectiveCampaign' | 'source' | 'medium' | 'term' | 'content'
	>
): SaveCampaignLinkPayload {
	const payload: SaveCampaignLinkPayload = {
		post_id: args.target.postId,
		base_url: args.target.baseUrl,
		page_url: args.target.pageUrl,
		preset: args.preset,
		campaign: args.effectiveCampaign,
		source: args.source,
		medium: args.medium,
		term: args.term,
		content: args.content
	};
	if ( null !== args.editingLinkId ) {
		payload.id = args.editingLinkId;
	}
	return payload;
}

/**
 * Manage campaign link persistence, deletion, clipboard copy state, URL verification, and error messaging.
 *
 * @param {UseCampaignSaveLifecycleArgs} args - Target data, field values, and callbacks.
 * @return {object} Save/delete lifecycle state and handlers.
 */
export function useCampaignSaveLifecycle({
	target,
	editingLinkId,
	preset,
	effectiveCampaign,
	source,
	medium,
	term,
	content,
	builtUrl,
	onSaved,
	onDeleted,
	onEditComplete,
	setLinks,
	setSummaryCount,
	setSummaryVisitors
}: UseCampaignSaveLifecycleArgs ) {
	const [ saving, setSaving ] = useState<boolean>( false );
	const [ deletingId, setDeletingId ] = useState<number | null>( null );
	const [ saveError, setSaveError ] = useState<string>( '' );
	const [ copiedUrl, setCopiedUrl ] = useState<string | null>( null );
	const { copied, triggerCopied, resetCopied: resetTimedCopied } = useTimedCopiedFlag( 1800 );

	const isCopied = copied && copiedUrl === builtUrl;

	const resetCopied = () => {
		setCopiedUrl( null );
		resetTimedCopied();
	};

	const applySavedResponse = ( res: SaveCampaignLinkResponse ) => {
		if ( Array.isArray( res.links ) ) {
			setLinks( res.links );
		}
		setSummaryCount( res.total_count );
		setSummaryVisitors( res.total_visitors );
		rememberSavedPreset( res.last_preset || preset );
		onSaved?.( res );
	};

	const applyDeletedResponse = ( res: DeleteCampaignLinkResponse ) => {
		if ( Array.isArray( res.links ) ) {
			setLinks( res.links );
		}
		setSummaryCount( res.total_count );
		setSummaryVisitors( res.total_visitors );
		onDeleted?.( res );
	};

	const validateBeforeSave = (): boolean => {
		if ( target.isExternalInvalid ) {
			setSaveError( __( 'Campaign links can only target URLs on this site.', 'burst-statistics' ) );
			return false;
		}
		if ( '' === cleanUtmValue( effectiveCampaign ) && '' === cleanUtmValue( source ) && '' === cleanUtmValue( medium ) ) {
			setSaveError( __( 'Provide at least a campaign name or source.', 'burst-statistics' ) );
			return false;
		}
		return true;
	};

	const handleSaveResult = (
		result: { ok: true; response: SaveCampaignLinkResponse } | { ok: false; error: string }
	): boolean => {
		if ( ! result.ok ) {
			setSaveError( result.error );
			return false;
		}
		applySavedResponse( result.response );
		if ( null !== editingLinkId ) {
			onEditComplete?.();
		}
		return true;
	};

	const persistCurrentLink = async(): Promise<boolean> => {
		if ( ! validateBeforeSave() || saving || null !== deletingId ) {
			return false;
		}
		setSaving( true );
		setSaveError( '' );
		const payload = buildSavePayload({
			target,
			editingLinkId,
			preset,
			effectiveCampaign,
			source,
			medium,
			term,
			content
		});
		const result = await executeRequest(
			() => saveCampaignLink( payload ),
			__( 'Could not save campaign link.', 'burst-statistics' )
		);
		setSaving( false );
		return handleSaveResult( result );
	};

	const handleSaveEdit = async(): Promise<boolean> => {
		const savedOk = await persistCurrentLink();
		if ( ! savedOk ) {
			return false;
		}
		await copyTextToClipboard( builtUrl ).catch( () => false );
		return true;
	};

	const handleCopy = async() => {
		if ( ! validateBeforeSave() || saving || null !== deletingId ) {
			resetCopied();
			return;
		}
		const copiedOk = await copyTextToClipboard( builtUrl );
		if ( ! copiedOk ) {
			setSaveError( __( 'Could not copy link to clipboard. Please copy it manually from the preview below.', 'burst-statistics' ) );
			resetCopied();
			return;
		}
		setCopiedUrl( builtUrl );
		triggerCopied();
		await persistCurrentLink();
	};

	const deleteExistingLink = async( link: CampaignLinkRecord ): Promise<boolean> => {
		if ( saving || null !== deletingId ) {
			return false;
		}
		setDeletingId( link.id );
		setSaveError( '' );
		const result = await executeRequest(
			() => deleteCampaignLink( link.id ),
			__( 'Could not delete campaign link.', 'burst-statistics' )
		);
		setDeletingId( null );
		if ( ! result.ok ) {
			setSaveError( result.error );
			return false;
		}
		applyDeletedResponse( result.response );
		return true;
	};

	return {
		saving,
		deletingId,
		saveError,
		setSaveError,
		copied: isCopied,
		resetCopied,
		persistCurrentLink,
		handleSaveEdit,
		handleCopy,
		deleteExistingLink
	};
}
