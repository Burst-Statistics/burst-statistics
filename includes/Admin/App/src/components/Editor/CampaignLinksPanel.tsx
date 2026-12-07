import React, { useMemo, useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { QueryClientProvider, useQuery, useQueryClient } from '@tanstack/react-query';
import useLicenseData from '@/hooks/useLicenseData';
import {
	copyTextToClipboard,
	getCampaignDashboardUrl
} from '@/components/CampaignBuilder/campaignUrl';
import {
	fetchPostCampaignLinks,
	type CampaignLinkRecord
} from '@/components/CampaignBuilder/useCampaignLinks';
import { useTimedCopiedId } from '@/components/CampaignBuilder/useTimedCopiedFlag';
import { EditorPanelTitle } from './EditorPanelTitle';
import { editorQueryClient } from './editorQueryClient';
import { CampaignLinksToolbarButton } from './CampaignLinksToolbarButton';
import { CampaignLinksPanelBody } from './CampaignLinksPanelBody';
import {
	CampaignLinksPopoverPortal,
	type EditorPostData
} from './CampaignLinksPopoverPortal';
import { useEditorPostData } from './useEditorPostData';
import { useEditorCampaignPopover } from './useEditorCampaignPopover';

/**
 * Build the deep link URL to Burst's Campaigns block filtered to this post's campaigns.
 *
 * @param {CampaignLinkRecord[]} links - Saved links for this post.
 * @param {string}               slug  - Fallback post slug.
 * @return {string} Dashboard URL with filter params.
 */
function resolveSeeAllHref( links: CampaignLinkRecord[], slug: string ): string {
	const uniqueCampaigns = Array.from(
		new Set( links.map( ( item ) => item.campaign ).filter( ( val ) => '' !== val ) )
	);
	const campaignsParam = 0 < uniqueCampaigns.length ? uniqueCampaigns.join( ',' ) : slug;
	const base = window.burst_settings?.dashboard_url || 'admin.php?page=burst';
	return getCampaignDashboardUrl( String( base ), campaignsParam );
}

/**
 * Check whether the current user has licensed access to Campaign Builder in the editor.
 *
 * @param {( feature: string ) => boolean} isLicenseValidFor - License checker callback.
 * @return {boolean} True when Campaign Builder features are unlocked.
 */
function resolveEditorLicensedAccess( isLicenseValidFor: ( feature: string ) => boolean ): boolean {
	if ( isLicenseValidFor( 'sources' ) ) {
		return true;
	}
	return Boolean( window.burst_settings?.campaign_builder_enabled );
}

/**
 * Fetch saved campaign links for the active post when licensed Pro is active.
 *
 * @param {EditorPostData|null} post       - Current post metadata.
 * @param {boolean}             isPro      - Whether Pro plugin is loaded.
 * @param {boolean}             isLicensed - Whether license grants access.
 * @return {{ postId: number; links: CampaignLinkRecord[]; seeAllHref: string }} Links state.
 */
function useEditorPostCampaignLinks( post: EditorPostData | null, isPro: boolean, isLicensed: boolean ) {
	const postId = post ? post.id : 0;
	const postSlug = post ? post.slug : '';
	const { data } = useQuery({
		queryKey: [ 'burst-editor-campaign-links', postId ],
		queryFn: () => fetchPostCampaignLinks( postId ),
		enabled: isPro && isLicensed && 0 < postId
	});

	const links = useMemo( () => ( data ? data.links : []), [ data ]);
	const seeAllHref = useMemo( () => resolveSeeAllHref( links, postSlug ), [ links, postSlug ]);

	return { postId, links, seeAllHref };
}

const CampaignLinksPanelInner: React.FC = () => {
	const { isPro, isLicenseValidFor } = useLicenseData();
	const isLicensed = resolveEditorLicensedAccess( isLicenseValidFor );
	const queryClient = useQueryClient();
	const post = useEditorPostData();

	const { copiedId: copiedLinkId, markCopied } = useTimedCopiedId();
	const toolbarBtnRef = useRef<HTMLButtonElement | null>( null );
	const popoverWrapRef = useRef<HTMLDivElement | null>( null );
	const { isOpen, coords, openPopover, togglePopover, closePopover } = useEditorCampaignPopover( toolbarBtnRef, popoverWrapRef );
	const { postId, links, seeAllHref } = useEditorPostCampaignLinks( post, isPro, isLicensed );

	if ( ! isPro ) {
		return null;
	}

	const handleCopyRow = async( link: CampaignLinkRecord ) => {
		const ok = await copyTextToClipboard( link.url );
		if ( ok ) {
			markCopied( link.id );
		}
	};

	const handleSaved = () => {
		void queryClient.invalidateQueries({ queryKey: [ 'burst-editor-campaign-links', postId ] });
	};

	return (
		<>
			<CampaignLinksToolbarButton
				isOpen={ isOpen }
				buttonRef={ toolbarBtnRef }
				onToggle={ togglePopover }
			/>

			<PluginDocumentSettingPanel
				name="burst-campaign-links-panel"
				title={ <EditorPanelTitle label={ __( 'Campaign links', 'burst-statistics' ) } /> }
				className="burst-editor-setting-panel"
			>
				<div className="burst font-sans text-text-black" style={{ marginLeft: 0 }}>
					<CampaignLinksPanelBody
						isLicensed={ isLicensed }
						links={ links }
						copiedLinkId={ copiedLinkId }
						seeAllHref={ seeAllHref }
						onCopyRow={ handleCopyRow }
						onNewLinkClick={ openPopover }
					/>
				</div>
			</PluginDocumentSettingPanel>

			<CampaignLinksPopoverPortal
				isOpen={ isOpen }
				isLicensed={ isLicensed }
				post={ post }
				linksCount={ links.length }
				coords={ coords }
				wrapperRef={ popoverWrapRef }
				onSaved={ handleSaved }
				onDeleted={ handleSaved }
				onClose={ closePopover }
			/>
		</>
	);
};

/**
 * Root wrapper providing the shared React Query client for the Campaign links editor plugin.
 *
 * @return {JSX.Element} Editor plugin component.
 */
export const CampaignLinksPanel: React.FC = () => {
	return (
		<QueryClientProvider client={ editorQueryClient }>
			<CampaignLinksPanelInner />
		</QueryClientProvider>
	);
};
