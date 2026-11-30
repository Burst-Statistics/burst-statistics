import React from 'react';
import Icon from '@/utils/Icon';

interface SidebarTabButtonProps {
	isActive: boolean;
	icon: string;
	label: string;
	onClick: () => void;
}

/**
 * One tab button in the navigation of the Burst editor sidebar.
 *
 * @param props          - Component properties.
 * @param props.isActive - Whether this tab is shown.
 * @param props.icon     - Icon name.
 * @param props.label    - Tab label.
 * @param props.onClick  - Called when the tab is chosen.
 * @return The tab button.
 */
export const SidebarTabButton: React.FC<SidebarTabButtonProps> = ({ isActive, icon, label, onClick }) => (
	<button
		type="button"
		onClick={ onClick }
		aria-pressed={ isActive }
		className={ `flex-1 flex items-center justify-center gap-1.5 py-3 text-xs font-semibold border-b-2 transition-colors ${
			isActive ?
				'border-primary text-primary bg-white' :
				'border-transparent text-text-gray hover:text-text-black hover:bg-gray-100/50'
		}` }
	>
		<Icon name={ icon } size={ 13 } color={ isActive ? 'green' : 'gray' } />
		{ label }
	</button>
);
