import React, { useEffect, useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { Search } from 'lucide-react';
import type { CampaignPickerPost } from './useCampaignLinks';

interface CampaignPostPickerDropdownProps {
	search: string;
	loading: boolean;
	fetchError?: boolean;
	posts: CampaignPickerPost[];
	selectedPostId: number;
	onSearchChange: ( value: string ) => void;
	onSelectPost: ( post: CampaignPickerPost ) => void;
	onClose: () => void;
}

/**
 * Searchable dropdown menu listing published posts and pages.
 *
 * @param {CampaignPostPickerDropdownProps} props - Component props.
 * @return {JSX.Element} Post selector dropdown panel.
 */
export const CampaignPostPickerDropdown: React.FC<CampaignPostPickerDropdownProps> = ({
	search,
	loading,
	fetchError = false,
	posts,
	selectedPostId,
	onSearchChange,
	onSelectPost,
	onClose
}) => {
	const menuRef = useRef<HTMLDivElement | null>( null );

	useEffect( () => {
		const onKeyDown = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				e.stopPropagation();
				onClose();
			}
		};
		const onMouseDown = ( e: MouseEvent ) => {
			const target = e.target as HTMLElement | null;
			if ( target && ! menuRef.current?.contains( target ) && ! target.closest( '#bc-target-post' ) ) {
				onClose();
			}
		};

		window.addEventListener( 'keydown', onKeyDown, true );
		document.addEventListener( 'mousedown', onMouseDown );
		return () => {
			window.removeEventListener( 'keydown', onKeyDown, true );
			document.removeEventListener( 'mousedown', onMouseDown );
		};
	}, [ onClose ]);

	const renderListContent = () => {
		if ( loading ) {
			return (
				<div className="px-3 py-2 text-sm text-text-gray">
					{ __( 'Loading...', 'burst-statistics' ) }
				</div>
			);
		}
		if ( fetchError ) {
			return (
				<div className="px-3 py-2 text-sm text-red-600">
					{ __( 'Could not load posts. Please try again.', 'burst-statistics' ) }
				</div>
			);
		}
		if ( 0 === posts.length ) {
			return (
				<div className="px-3 py-2 text-sm text-text-gray">
					{ __( 'No matching posts found.', 'burst-statistics' ) }
				</div>
			);
		}
		return posts.map( ( post ) => {
			const bgClass = post.id === selectedPostId ? 'bg-green-50' : 'bg-transparent';
			return (
				<button
					key={ post.id }
					type="button"
					onClick={ () => onSelectPost( post ) }
					className={ `flex w-full cursor-pointer flex-col border-0 px-3 py-2 text-left transition-colors hover:bg-gray-50 ${ bgClass }` }
				>
					<span className="truncate text-base font-medium text-text-black">
						{ post.title }
					</span>
					<span className="truncate text-sm text-text-gray">
						{ post.page_url }
					</span>
				</button>
			);
		});
	};

	return (
		<div ref={ menuRef } className="absolute top-full left-0 z-30 mt-1 w-full rounded-lg border border-gray-300 bg-white shadow-lg">
			<div className="flex items-center gap-2 border-b border-gray-200 px-3 py-2">
				<Search size={ 14 } className="shrink-0 text-text-gray" />
				<input
					type="text"
					value={ search }
					onChange={ ( e ) => onSearchChange( e.target.value ) }
					placeholder={ __( 'Search posts and pages...', 'burst-statistics' ) }
					className="w-full border-0 bg-transparent text-base text-text-black placeholder:text-text-gray-light focus:outline-none"
					autoFocus
				/>
			</div>
			<div className="max-h-48 overflow-y-auto py-1">
				{ renderListContent() }
			</div>
		</div>
	);
};
