import React, { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';

interface EditorModalProps {
	isOpen: boolean;
	onClose: () => void;
	title: string;
	iconName: string;
	iconColor?: string;
	maxWidth?: string;
	children: React.ReactNode;
	footer?: React.ReactNode;
}

export const EditorModal: React.FC<EditorModalProps> = ({
	isOpen,
	onClose,
	title,
	iconName,
	iconColor = 'gray',
	maxWidth = '560px',
	children,
	footer
}) => {
	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}

		const handleKeyDown = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key ) {
				onClose();
			}
		};

		window.addEventListener( 'keydown', handleKeyDown );
		return () => window.removeEventListener( 'keydown', handleKeyDown );
	}, [ isOpen, onClose ]);

	if ( ! isOpen ) {
		return null;
	}

	const modalDom = (
		<div
			className="burst m-0! ml-0!"
			style={{
				position: 'fixed',
				top: 0,
				left: 0,
				right: 0,
				bottom: 0,
				margin: 0,
				marginLeft: 0,
				zIndex: 999999,
				backgroundColor: 'rgba(0, 0, 0, 0.65)',
				backdropFilter: 'blur(4px)',
				WebkitBackdropFilter: 'blur(4px)',
				display: 'flex',
				alignItems: 'center',
				justifyContent: 'center',
				padding: '20px',
				boxSizing: 'border-box'
			}}
			onClick={ ( e ) => {
				if ( e.target === e.currentTarget ) {
					onClose();
				}
			} }
		>
			<div
				className="w-full rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden flex flex-col max-h-[90vh] font-sans text-text-black"
				style={{
					backgroundColor: '#ffffff',
					borderRadius: '16px',
					maxWidth,
					width: '100%',
					maxHeight: '90vh',
					display: 'flex',
					flexDirection: 'column',
					overflow: 'hidden',
					boxShadow: '0 25px 50px -12px rgba(0, 0, 0, 0.25)',
					border: '1px solid #e5e7eb'
				}}
				onClick={ ( e ) => e.stopPropagation() }
			>
				{ /* Header */ }
				<div className="flex items-center justify-between border-b border-gray-200 px-6 py-4 shrink-0 bg-white">
					<div className="flex items-center gap-2.5">
						<Icon name={ iconName } size={ 18 } color={ iconColor } />
						<h3 className="text-base font-semibold text-text-black">
							{ title }
						</h3>
					</div>
					<button
						type="button"
						onClick={ onClose }
						className="rounded-full bg-gray-100 hover:bg-gray-200 w-8 h-8 flex items-center justify-center text-gray-500 hover:text-gray-700 transition-colors cursor-pointer"
						aria-label={ __( 'Close', 'burst-statistics' ) }
					>
						<Icon name="times" size={ 16 } />
					</button>
				</div>

				{ /* Body */ }
				<div
					className="overflow-y-auto px-6 py-6 flex flex-col gap-6 text-sm text-text-black bg-white"
					style={{ gap: '24px', display: 'flex', flexDirection: 'column' }}
				>
					{ children }
				</div>

				{ /* Footer */ }
				{ footer && (
					<div className="flex items-center justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4 shrink-0">
						{ footer }
					</div>
				) }
			</div>
		</div>
	);

	return ( 'undefined' !== typeof document && document.body ) ?
		createPortal( modalDom, document.body ) :
		null;
};
