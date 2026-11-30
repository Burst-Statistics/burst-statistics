import React from 'react';
import { __ } from '@wordpress/i18n';
import { SidebarTabButton } from './SidebarTabButton';

export type SidebarTab = 'content-ideas' | 'this-post';

interface SidebarTabNavProps {
	activeTab: SidebarTab;
	onSelect: ( tab: SidebarTab ) => void;
}

/**
 * Tab navigation of the Burst editor sidebar.
 *
 * @param props           - Component properties.
 * @param props.activeTab - The tab that is shown.
 * @param props.onSelect  - Called with the chosen tab.
 * @return The two tab buttons.
 */
export const SidebarTabNav: React.FC<SidebarTabNavProps> = ({ activeTab, onSelect }) => (
	<div className="flex border-b border-gray-200 bg-gray-50/50">
		<SidebarTabButton
			isActive={ 'content-ideas' === activeTab }
			icon="sparkles"
			label={ __( 'Content ideas', 'burst-statistics' ) }
			onClick={ () => onSelect( 'content-ideas' ) }
		/>
		<SidebarTabButton
			isActive={ 'this-post' === activeTab }
			icon="file-text"
			label={ __( 'This post', 'burst-statistics' ) }
			onClick={ () => onSelect( 'this-post' ) }
		/>
	</div>
);
