import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { __ } from '@wordpress/i18n';
import { Link2 } from 'lucide-react';

interface CampaignLinksToolbarButtonProps {
	isOpen: boolean;
	buttonRef: React.MutableRefObject<HTMLButtonElement | null>;
	onToggle: () => void;
}

const TOOLBAR_SELECTORS = '.editor-header__settings, .edit-post-header__settings';

/**
 * Portals the Campaign link trigger icon button into the Gutenberg top-right toolbar.
 *
 * @param {CampaignLinksToolbarButtonProps} props - Component props.
 * @return {JSX.Element|null} Portaled toolbar button.
 */
export const CampaignLinksToolbarButton: React.FC<CampaignLinksToolbarButtonProps> = ({
	isOpen,
	buttonRef,
	onToggle
}) => {
	const [ slotNode, setSlotNode ] = useState<HTMLElement | null>( null );

	useEffect( () => {
		let host: HTMLElement | null = null;

		const ensureHost = () => {
			const toolbar = document.querySelector<HTMLElement>( TOOLBAR_SELECTORS );
			if ( ! toolbar ) {
				setSlotNode( null );
				return;
			}

			let existing = toolbar.querySelector<HTMLElement>( '.burst-editor-campaign-toolbar-slot' );
			if ( ! existing ) {
				existing = document.createElement( 'span' );
				existing.className = 'burst-editor-campaign-toolbar-slot';
				existing.style.display = 'inline-flex';
				existing.style.alignItems = 'center';
				toolbar.prepend( existing );
			}
			host = existing;
			setSlotNode( existing );
		};

		ensureHost();
		const observer = new MutationObserver( () => {
			if ( ! host || ! document.body.contains( host ) ) {
				ensureHost();
			}
		});
		observer.observe( document.body, { childList: true, subtree: true });

		return () => {
			observer.disconnect();
			if ( host && host.parentNode ) {
				host.parentNode.removeChild( host );
			}
		};
	}, []);

	if ( ! slotNode ) {
		return null;
	}

	return createPortal(
		<button
			ref={ buttonRef }
			type="button"
			aria-label={ __( 'Campaign link', 'burst-statistics' ) }
			aria-expanded={ isOpen }
			title={ __( 'Campaign link', 'burst-statistics' ) }
			onClick={ onToggle }
			style={{
				width: '36px',
				height: '36px',
				border: 0,
				borderRadius: '4px',
				background: isOpen ? '#1e1e1e' : 'transparent',
				color: isOpen ? '#ffffff' : '#1e1e1e',
				display: 'inline-flex',
				alignItems: 'center',
				justifyContent: 'center',
				cursor: 'pointer'
			}}
		>
			<Link2 size={ 19 } strokeWidth={ 1.8 } />
		</button>,
		slotNode
	);
};
