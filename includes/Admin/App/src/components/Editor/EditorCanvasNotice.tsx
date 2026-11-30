import React, { useState, useEffect } from 'react';
import { createPortal } from 'react-dom';
import { __, sprintf } from '@wordpress/i18n';
import { dispatch } from '@wordpress/data';
import Icon from '@/utils/Icon';
import { getContentRecommendationsStatus } from '@/api/getContentRecommendationsData';

interface CanvasNoticeProps {
	isDraft: boolean;
	isPro: boolean;
}

export const EditorCanvasNotice: React.FC<CanvasNoticeProps> = ({ isDraft, isPro }) => {
	const [ isDismissed, setIsDismissed ] = useState( false );
	const [ unansweredCount, setUnansweredCount ] = useState<number>( 0 );
	const [ portalContainer, setPortalContainer ] = useState<HTMLElement | null>( null );

	useEffect( () => {
		if ( ! isPro ) {
			return;
		}

		// Check sessionStorage so we don't nag the user if dismissed in this session
		if ( '1' === sessionStorage.getItem( 'burst_dismiss_canvas_notice' ) ) {
			setIsDismissed( true );
			return;
		}

		getContentRecommendationsStatus()
			.then( ( data ) => {
				const count = data?.unanswered_count ?? 0;
				if ( 0 < count ) {
					setUnansweredCount( count );
				}
			})
			.catch( () => {

				// Ignore
			});
	}, [ isPro ]);

	useEffect( () => {
		if ( ! isPro || ! isDraft || isDismissed || 0 === unansweredCount ) {
			setPortalContainer( null );
			return;
		}

		const findAndAttach = (): boolean => {
			if ( 'undefined' === typeof document ) {
				return false;
			}

			const canvas = document.querySelector<HTMLElement>(
				'.edit-post-visual-editor, .interface-interface-skeleton__content, .editor-visual-editor'
			);
			if ( ! canvas ) {
				return false;
			}

			let container = document.getElementById( 'burst-canvas-notice-portal' );
			if ( ! container ) {
				container = document.createElement( 'div' );
				container.id = 'burst-canvas-notice-portal';
				container.className = 'burst burst-canvas-notice-wrapper relative z-20 w-full px-4';
				canvas.insertBefore( container, canvas.firstChild );
			}

			setPortalContainer( container );
			return true;
		};

		if ( ! findAndAttach() ) {
			const interval = setInterval( () => {
				if ( findAndAttach() ) {
					clearInterval( interval );
				}
			}, 250 );

			return () => {
				clearInterval( interval );
				const container = document.getElementById( 'burst-canvas-notice-portal' );
				if ( container?.parentNode ) {
					container.parentNode.removeChild( container );
				}
			};
		}

		return () => {
			const container = document.getElementById( 'burst-canvas-notice-portal' );
			if ( container?.parentNode ) {
				container.parentNode.removeChild( container );
			}
		};
	}, [ isPro, isDraft, isDismissed, unansweredCount ]);

	if ( ! isPro || ! isDraft || isDismissed || 0 === unansweredCount || ! portalContainer ) {
		return null;
	}

	const handleOpenIdeas = () => {
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		const editPost: any = dispatch( 'core/edit-post' );
		if ( editPost?.openGeneralSidebar ) {
			editPost.openGeneralSidebar( 'burst-statistics-editor/burst-sidebar' );
		}
	};

	const handleDismiss = () => {
		sessionStorage.setItem( 'burst_dismiss_canvas_notice', '1' );
		setIsDismissed( true );
	};

	return createPortal(
		<div className="mx-auto my-3 max-w-2xl rounded-xl border border-blue-200 bg-gradient-to-r from-blue-50/90 to-indigo-50/90 px-4 py-3 shadow-xs flex items-center justify-between gap-3 text-xs">
			<div className="flex items-center gap-2.5">
				<div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700">
					<Icon name="sparkles" size={ 14 } />
				</div>
				<p className="text-text-black font-medium leading-snug">
					{ sprintf(

						/* translators: %d: number of unanswered topics */
						__( 'Not sure what to write? Your visitors searched for %d topics that don\'t have matching pages yet.', 'burst-statistics' ),
						unansweredCount
					) }
				</p>
			</div>
			<div className="flex items-center gap-2 shrink-0">
				<button
					type="button"
					onClick={ handleOpenIdeas }
					className="rounded-md bg-blue-600 px-3 py-1 font-semibold text-white hover:bg-blue-700 transition-colors shadow-2xs cursor-pointer"
				>
					{ __( 'View content ideas', 'burst-statistics' ) }
				</button>
				<button
					type="button"
					onClick={ handleDismiss }
					className="p-1 text-gray-400 hover:text-gray-600 transition-colors"
					aria-label={ __( 'Dismiss', 'burst-statistics' ) }
				>
					<Icon name="x" size={ 14 } />
				</button>
			</div>
		</div>,
		portalContainer
	);
};
