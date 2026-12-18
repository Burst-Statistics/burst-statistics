import { ButtonHTMLAttributes, memo } from 'react';
import { __ } from '@wordpress/i18n';
import { BlockHeadingIconButton } from './BlockHeadingIconButton';

type ExpandTableButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'type' | 'onClick'> & {

	/** Opens the table in the fullscreen overlay. */
	onClick: () => void;
};

/**
 * Button that opens a block's table in the fullscreen overlay.
 *
 * @param {ExpandTableButtonProps} props - Button props.
 * @return {JSX.Element} The button.
 */
export const ExpandTableButton = memo( ( props: ExpandTableButtonProps ) => (
	<BlockHeadingIconButton icon="expand" label={ __( 'Expand table', 'burst-statistics' ) } { ...props } />
) );

ExpandTableButton.displayName = 'ExpandTableButton';
