import React from 'react';
import { EditorIcon } from './EditorIcon';

interface EditorPanelTitleProps {
	label: React.ReactNode;
}

/**
 * Shared Gutenberg document panel header with Burst green icon styling.
 *
 * The label is rendered as a direct flex child, so it can be plain text or an
 * element such as the Burst logo.
 *
 * @param {EditorPanelTitleProps} props - Component props.
 * @return {JSX.Element} Header markup.
 */
export const EditorPanelTitle: React.FC<EditorPanelTitleProps> = ({ label }) => (
	<span
		className="burst-panel-header-title"
		style={{
			display: 'inline-flex',
			alignItems: 'center',
			gap: '8px',
			verticalAlign: 'middle',
			lineHeight: '1.4'
		}}
	>
		<EditorIcon
			size={ 18 }
			style={{
				color: '#16a34a',
				display: 'inline-block',
				flexShrink: 0
			}}
			className="burst-panel-header-icon text-green-600 shrink-0"
		/>
		{ label }
	</span>
);
