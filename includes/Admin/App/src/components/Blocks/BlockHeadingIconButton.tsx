import { ButtonHTMLAttributes, forwardRef } from 'react';
import clsx from 'clsx';
import Icon from '@/utils/Icon';

type BlockHeadingIconButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'type'> & {

	/** Icon name from utils/Icon. */
	icon: string;

	/** Accessible name and tooltip. */
	label: string;
};

/**
 * Small icon button that sits right after a block title, such as Expand and
 * Feedback. One style for all of them, so the actions read as one set.
 *
 * @param {BlockHeadingIconButtonProps} props - Button props.
 * @return {JSX.Element} The button.
 */
export const BlockHeadingIconButton = forwardRef<HTMLButtonElement, BlockHeadingIconButtonProps>(
	({ icon, label, className = '', ...props }, ref ) => (
		<button
			ref={ ref }
			type="button"
			className={ clsx(
				'inline-flex cursor-pointer items-center justify-center rounded-md p-1.5 text-gray-500 transition-colors hover:bg-gray-200 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1',
				className
			) }
			aria-label={ label }
			title={ label }
			{ ...props }
		>
			<Icon name={ icon } size={ 14 } />
		</button>
	)
);

BlockHeadingIconButton.displayName = 'BlockHeadingIconButton';
