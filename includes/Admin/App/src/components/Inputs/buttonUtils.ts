import React from 'react';
import { clsx } from 'clsx';

const BUTTON_VARIANTS = {
	primary: 'bg-primary text-text-white hover:bg-primary hover:shadow-ringPrimary focus:ring-primary',
	secondary: 'bg-blue text-text-white border border-blue-700 hover:bg-wp-blue hover:shadow-ringSecondary focus:ring-blue',
	tertiary: 'border border-gray-400 bg-gray-100 text-text-gray hover:bg-gray-200 hover:text-gray hover:shadow-ringNeutral focus:ring-gray-400',
	danger: 'bg-red text-text-white hover:bg-red hover:shadow-ringDanger focus:ring-red'
};

const BUTTON_SIZES = {
	sm: 'py-0.5 px-3 text-sm font-normal',
	md: 'py-1 px-4 text-base font-medium',
	lg: 'py-3 px-8 text-lg font-semibold'
};

/**
 * Share button styles with native links and buttons outside the dashboard router.
 *
 * @param options            Button styling options.
 * @param options.btnVariant The button's visual variant.
 * @param options.size       The button's size.
 * @param options.disabled   Whether the button is disabled.
 * @param options.className  Additional layout classes.
 * @return The shared button classes.
 */
export const getButtonClasses = ({
	btnVariant = 'secondary',
	size = 'md',
	disabled = false,
	className = ''
}: {
	btnVariant?: keyof typeof BUTTON_VARIANTS;
	size?: keyof typeof BUTTON_SIZES;
	disabled?: boolean;
	className?: string;
}): string => clsx(
	'rounded transition-all duration-200 min-w-fit',
	'focus:outline-hidden focus:ring-2 focus:ring-offset-2',
	BUTTON_VARIANTS[btnVariant],
	BUTTON_SIZES[size],
	disabled && 'opacity-50 cursor-not-allowed focus:ring-0 focus:ring-offset-0',
	className
);

// fallow-ignore-next-line complexity
export const handleButtonActivationKey = ({
	e,
	onClick,
	disabled,
	onKeyDown
}: {
	e: React.KeyboardEvent<HTMLButtonElement>;
	onClick?: React.MouseEventHandler<HTMLButtonElement>;
	disabled?: boolean;
	onKeyDown?: React.KeyboardEventHandler<HTMLButtonElement>;
}) => {
	if ( ( 'Enter' === e.key || ' ' === e.key ) && onClick && ! disabled ) {
		e.preventDefault();
		onClick( e as unknown as React.MouseEvent<HTMLButtonElement> );
	}

	onKeyDown?.( e );
};

export const getDefinedAriaAttributes = (
	attributes: Record<string, unknown>
): Record<string, unknown> => {
	return Object.fromEntries(
		Object.entries( attributes ).filter( ([ , value ]) => value !== undefined )
	);
};
