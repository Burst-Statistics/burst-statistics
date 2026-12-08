import React from 'react';
import HelpTooltip from '@/components/Common/HelpTooltip';

interface FieldHelpIconProps {

	/** Tooltip content shown on hover or focus. */
	help: React.ReactNode;
}

/**
 * Round "?" icon that shows a field's help text in a tooltip.
 *
 * @param {FieldHelpIconProps} props - Component props.
 * @return {JSX.Element} The help icon.
 */
const FieldHelpIcon = ({ help }: FieldHelpIconProps ) => (
	<HelpTooltip content={help}>
		<span className="inline-flex h-5 w-5 cursor-default items-center justify-center rounded-full border border-gray-400 bg-gray-200 text-center text-base leading-none text-text-gray hover:bg-gray-300 hover:text-primary focus:outline-hidden focus:ring-2 focus:ring-primary">
			?
		</span>
	</HelpTooltip>
);

export default FieldHelpIcon;
