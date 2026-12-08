import { useSelect } from '@wordpress/data';
import type { EditorPostData } from './CampaignLinksPopoverPortal';

interface EditorStore {
	getCurrentPostId?: () => number | undefined;
	getCurrentPostAttribute?: ( attribute: string ) => string | undefined;
	getEditedPostAttribute?: ( attribute: string ) => string | undefined;
	getPermalink?: () => string | undefined;
	getCurrentPost?: () => { link?: string; slug?: string } | undefined;
}

type EditorStoreReader = ( store: string ) => EditorStore | undefined;

/**
 * Return the first non-empty trimmed string from candidate values.
 *
 * @param {Array<string|undefined>} candidates - Candidate strings.
 * @return {string} First non-empty candidate or empty string.
 */
function pickNonEmptyString( ...candidates: Array<string | undefined> ): string {
	for ( const value of candidates ) {
		if ( value && '' !== value.trim() ) {
			return value.trim();
		}
	}
	return '';
}

/**
 * Extract the URL pathname safely, falling back to raw input on parse error.
 *
 * @param {string} rawUrl - Raw URL or path.
 * @return {string} Normalized pathname.
 */
function extractSafePathname( rawUrl: string ): string {
	if ( '' === rawUrl ) {
		return '/';
	}
	try {
		return new URL( rawUrl, window.location.origin ).pathname;
	} catch {
		return rawUrl;
	}
}

/**
 * Derive a clean slug from post permalink segments when slug attribute is empty.
 *
 * @param {string} slug      - Post slug attribute.
 * @param {string} permalink - Post permalink URL.
 * @param {number} postId    - Post ID fallback.
 * @return {string} Slug string.
 */
function resolvePostSlug( slug: string, permalink: string, postId: number ): string {
	if ( '' !== slug ) {
		return slug;
	}
	const parts = extractSafePathname( permalink ).split( '/' ).filter( Boolean );
	if ( 0 < parts.length ) {
		return parts[parts.length - 1];
	}
	return 0 < postId ? `post-${ postId }` : 'campaign';
}

/**
 * Invoke a string-returning Gutenberg editor selector method safely.
 *
 * @param {Function|undefined} getter - Editor attribute reader callback.
 * @param {string}             arg    - Attribute name argument.
 * @return {string} Returned value or empty string.
 */
function readAttributeSafe(
	getter: ( ( attr: string ) => string | undefined ) | undefined,
	arg: string
): string {
	return getter ? String( getter( arg ) || '' ) : '';
}

/**
 * Read current post link and slug from editor selector with fallback to post object.
 *
 * @param {EditorStore} editor - Core editor store slice.
 * @return {{ rawLink: string; slugAttr: string }} Extracted permalink and slug.
 */
function readPostLinkAndSlug( editor: EditorStore ): { rawLink: string; slugAttr: string } {
	const currentPost = editor.getCurrentPost ? editor.getCurrentPost() : undefined;
	const permalinkValue = editor.getPermalink ? editor.getPermalink() : '';
	const editedSlug = readAttributeSafe( editor.getEditedPostAttribute, 'slug' );
	return {
		rawLink: pickNonEmptyString( permalinkValue, currentPost?.link ),
		slugAttr: pickNonEmptyString( editedSlug, currentPost?.slug )
	};
}

/**
 * Read current post metadata from Gutenberg's core/editor store.
 *
 * @param {EditorStoreReader} select - WordPress data selector.
 * @return {EditorPostData|null} Post data or null outside block editor.
 */
function readEditorPostData( select: EditorStoreReader ): EditorPostData | null {
	const editor = select( 'core/editor' );
	if ( ! editor ) {
		return null;
	}
	const id = Number( editor.getCurrentPostId ? editor.getCurrentPostId() : 0 );
	const { rawLink, slugAttr } = readPostLinkAndSlug( editor );
	const defaultPermalink = `${ window.location.origin }/`;

	return {
		id,
		status: readAttributeSafe( editor.getCurrentPostAttribute, 'status' ),
		title: readAttributeSafe( editor.getEditedPostAttribute, 'title' ),
		permalink: rawLink ? rawLink : defaultPermalink,
		pageUrl: extractSafePathname( rawLink ),
		slug: resolvePostSlug( slugAttr, rawLink, id )
	};
}

/**
 * Hook to retrieve current post attributes from the Gutenberg core/editor store.
 *
 * @return {EditorPostData|null} Extracted post metadata.
 */
export function useEditorPostData(): EditorPostData | null {
	return useSelect( ( select ) => readEditorPostData( select as EditorStoreReader ), []);
}
