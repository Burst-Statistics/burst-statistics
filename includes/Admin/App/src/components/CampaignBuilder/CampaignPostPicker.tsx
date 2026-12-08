import React, { useCallback, useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ChevronDown } from 'lucide-react';
import { fetchCampaignPickerPosts, type CampaignPickerPost } from './useCampaignLinks';
import { CampaignPostPickerDropdown } from './CampaignPostPickerDropdown';
import { resolveSiteHomeBase, trimLeadingSlashes, trimTrailingSlashes } from './popoverPosition';

export interface SelectedTargetPage {
	postId: number;
	title: string;
	slug: string;
	baseUrl: string;
	pageUrl: string;
	isExternalInvalid?: boolean;
}

interface CampaignPostPickerProps {
	selected: SelectedTargetPage;
	onSelect: ( target: SelectedTargetPage ) => void;
}

/**
 * Join a relative path onto the site home pathname without duplicating subdirectory prefixes.
 *
 * @param {string} trimmed    - Relative path or empty input.
 * @param {URL}    homeUrlObj - Parsed site home URL.
 * @return {string} Root-relative path string.
 */
function buildRelativeSubdirPath( trimmed: string, homeUrlObj: URL ): string {
	const cleanRelative = trimLeadingSlashes( trimmed );
	const homePrefix = trimTrailingSlashes( trimLeadingSlashes( homeUrlObj.pathname ) );
	const basePath = trimTrailingSlashes( homeUrlObj.pathname );
	if ( '' !== homePrefix && cleanRelative === homePrefix ) {
		return `/${ cleanRelative }`;
	}
	if ( '' !== homePrefix && cleanRelative.startsWith( `${ homePrefix }/` ) ) {
		return `/${ cleanRelative }`;
	}
	return `${ basePath }/${ cleanRelative }`;
}

/**
 * Resolve a custom URL string relative to the site home URL (handles subdirectory prefixes).
 *
 * @param {string} trimmed    - Trimmed user input.
 * @param {string} homeBase   - Site home URL with trailing slash.
 * @param {URL}    homeUrlObj - Parsed site home URL.
 * @return {URL} Resolved candidate URL.
 */
function resolveCustomUrlObject( trimmed: string, homeBase: string, homeUrlObj: URL ): URL {
	const lower = trimmed.toLowerCase();
	if ( lower.startsWith( 'http://' ) || lower.startsWith( 'https://' ) ) {
		return new URL( trimmed );
	}
	if ( '' === trimmed || '/' === trimmed ) {
		return new URL( homeBase );
	}
	return new URL( buildRelativeSubdirPath( trimmed, homeUrlObj ), homeUrlObj.origin );
}

/**
 * Resolve full candidate URL and verify it stays on the configured site host.
 *
 * @param {string} trimmed - Trimmed user input.
 * @return {{ baseUrl: string; pageUrl: string; slug: string; isExternalInvalid: boolean }} Parsed target info.
 */
function parseCustomTargetUrl( trimmed: string ): {
	baseUrl: string;
	pageUrl: string;
	slug: string;
	isExternalInvalid: boolean;
} {
	const homeBase = resolveSiteHomeBase();
	const homeUrlObj = new URL( homeBase );

	try {
		const candidate = resolveCustomUrlObject( trimmed, homeBase, homeUrlObj );
		const isExternalInvalid = candidate.host.toLowerCase() !== homeUrlObj.host.toLowerCase();
		const pageUrl = candidate.pathname || '/';
		const segments = pageUrl.split( '/' ).filter( Boolean );

		return {
			baseUrl: candidate.toString(),
			pageUrl,
			slug: segments[segments.length - 1] || '',
			isExternalInvalid
		};
	} catch {
		return {
			baseUrl: homeBase,
			pageUrl: homeUrlObj.pathname || '/',
			slug: '',
			isExternalInvalid: true
		};
	}
}

/**
 * Custom hook wrapping debounced post search fetches when dropdown is open.
 *
 * @param {boolean} open   - Whether dropdown is open.
 * @param {string}  search - Search query string.
 * @return {{ loading: boolean, posts: CampaignPickerPost[] }} Fetch state.
 */
function usePickerPosts( open: boolean, search: string ) {
	const [ posts, setPosts ] = useState<CampaignPickerPost[]>([]);
	const [ loading, setLoading ] = useState( false );
	const [ fetchError, setFetchError ] = useState( false );

	useEffect( () => {
		if ( ! open ) {
			return;
		}
		let cancelled = false;
		setLoading( true );
		setFetchError( false );
		const timer = setTimeout( () => {
			fetchCampaignPickerPosts( search )
				.then( ( list ) => {
					if ( ! cancelled ) {
						setPosts( list );
						setFetchError( false );
					}
				})
				.catch( () => {
					if ( ! cancelled ) {
						setPosts([]);
						setFetchError( true );
					}
				})
				.finally( () => {
					if ( ! cancelled ) {
						setLoading( false );
					}
				});
		}, 150 );

		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ open, search ]);

	return { loading, posts, fetchError };
}

/**
 * Format display labels for the picker mode button and dropdown trigger.
 *
 * @param {boolean} isCustom - Whether custom URL mode is active.
 * @param {string}  title    - Selected page title.
 * @return {{ toggleLabel: string; triggerLabel: string }} Localized UI labels.
 */
function resolvePickerLabels( isCustom: boolean, title: string ): { toggleLabel: string; triggerLabel: string } {
	return {
		toggleLabel: isCustom ? __( 'Choose post', 'burst-statistics' ) : __( 'Use custom URL', 'burst-statistics' ),
		triggerLabel: title ? title : __( 'Homepage (/)', 'burst-statistics' )
	};
}

/**
 * Searchable post selector + custom path input for creating links from the Campaigns block.
 *
 * @param {CampaignPostPickerProps} props - Component props.
 * @return {JSX.Element} Post/URL selector control.
 */
export const CampaignPostPicker: React.FC<CampaignPostPickerProps> = ({
	selected,
	onSelect
}) => {
	const [ open, setOpen ] = useState( false );
	const [ search, setSearch ] = useState( '' );
	const [ customMode, setCustomMode ] = useState( false );
	const [ customPath, setCustomPath ] = useState( selected.baseUrl );
	const triggerRef = useRef<HTMLButtonElement | null>( null );
	const wasOpenRef = useRef( false );
	const { loading, posts, fetchError } = usePickerPosts( open, search );
	const closeDropdown = useCallback( () => {
		setOpen( false );
		triggerRef.current?.focus();
	}, []);

	useEffect( () => {
		if ( wasOpenRef.current && ! open && ! customMode ) {
			triggerRef.current?.focus();
		}
		wasOpenRef.current = open;
	}, [ open, customMode ]);

	const handleSelectPost = ( post: CampaignPickerPost ) => {
		setCustomMode( false );
		setOpen( false );
		triggerRef.current?.focus();
		onSelect({
			postId: post.id,
			title: post.title,
			slug: post.slug,
			baseUrl: post.permalink,
			pageUrl: post.page_url,
			isExternalInvalid: false
		});
	};

	const handleCustomChange = ( value: string ) => {
		setCustomPath( value );
		const parsed = parseCustomTargetUrl( value.trim() );
		onSelect({
			postId: 0,
			title: parsed.pageUrl,
			slug: parsed.slug,
			baseUrl: parsed.baseUrl,
			pageUrl: parsed.pageUrl,
			isExternalInvalid: parsed.isExternalInvalid
		});
	};

	const toggleCustomMode = () => {
		setOpen( false );
		setCustomMode( ( prev ) => {
			if ( ! prev ) {
				setCustomPath( selected.baseUrl );
			} else if ( selected.isExternalInvalid ) {
				const parsed = parseCustomTargetUrl( '' );
				onSelect({
					postId: 0,
					title: '',
					slug: '',
					baseUrl: parsed.baseUrl,
					pageUrl: parsed.pageUrl,
					isExternalInvalid: false
				});
			}
			return ! prev;
		});
	};

	const { toggleLabel, triggerLabel } = resolvePickerLabels( customMode, selected.title );

	return (
		<div className="relative flex flex-col gap-1.5">
			<div className="flex items-center justify-between">
				<label htmlFor="bc-target-post" className="text-base font-semibold text-text-black">
					{ __( 'Target page or post', 'burst-statistics' ) }
				</label>
				<button
					type="button"
					onClick={ toggleCustomMode }
					className="cursor-pointer border-0 bg-transparent p-0 text-sm font-semibold text-green-700 hover:text-green-800"
				>
					{ toggleLabel }
				</button>
			</div>

			{ customMode ? (
				<>
					<input
						id="bc-target-post"
						type="text"
						value={ customPath }
						onChange={ ( e ) => handleCustomChange( e.target.value ) }
						placeholder="/landing-page/"
						className="h-10 w-full rounded-md border border-gray-400 bg-white px-3 text-md text-text-black focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
					/>
					{ selected.isExternalInvalid && (
						<div className="text-xs text-red-700">
							{ __( 'Campaign links can only target URLs on this site.', 'burst-statistics' ) }
						</div>
					) }
				</>
			) : (
				<button
					ref={ triggerRef }
					id="bc-target-post"
					type="button"
					onClick={ () => setOpen( ( prev ) => ! prev ) }
					className="flex h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-md border border-gray-400 bg-white px-3 text-left text-md text-text-black hover:border-gray-500"
				>
					<span className="truncate">{ triggerLabel }</span>
					<ChevronDown size={ 15 } className="shrink-0 text-text-gray" />
				</button>
			) }

			{ open && (
				<CampaignPostPickerDropdown
					search={ search }
					loading={ loading }
					fetchError={ fetchError }
					posts={ posts }
					selectedPostId={ selected.postId }
					onSearchChange={ setSearch }
					onSelectPost={ handleSelectPost }
					onClose={ closeDropdown }
				/>
			) }
		</div>
	);
};
