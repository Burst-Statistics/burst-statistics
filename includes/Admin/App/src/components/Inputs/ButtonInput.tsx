import { Link } from '@tanstack/react-router';
import {
	getButtonClasses,
	getDefinedAriaAttributes,
	handleButtonActivationKey
} from '@/components/Inputs/buttonUtils';

interface ButtonInputProps
	extends React.ButtonHTMLAttributes<HTMLButtonElement> {
	children: React.ReactNode;
	onClick?: React.MouseEventHandler<HTMLButtonElement>;
	link?: { to: string; from?: string };
	btnVariant?: 'primary' | 'secondary' | 'tertiary' | 'danger';
	disabled?: boolean;
	size?: 'sm' | 'md' | 'lg';
	className?: string;
	ariaLabel?: string;
	ariaPressed?: boolean;
	ariaExpanded?: boolean;
}

/**
 * A versatile button component that can render as either a <button> or a <Link> element.
 *
 * Use the `btnVariant` prop to adjust the visual style:
 * - "primary" for a green-themed button.
 * - "secondary" for a blue-themed button.
 * - "tertiary" for a neutral, gray-themed button.
 * - "danger" for a red-themed button.
 *
 * The `size` prop controls button dimensions:
 * - "sm" for smaller padding and text.
 * - "md" for default spacing.
 * - "lg" for increased padding and larger, bolder text.
 *
 * @param {ButtonInputProps} props - Props for configuring the button.
 * @return {JSX.Element} The rendered button or link component.
 */
// fallow-ignore-next-line complexity
const ButtonInput: React.FC<ButtonInputProps> = ({
	children,
	onClick,
	link,
	btnVariant = 'secondary',
	disabled = false,
	size = 'md',
	className = '',
	ariaLabel,
	ariaPressed,
	ariaExpanded,
	...props
}) => {
	const handleKeyDown = ( e: React.KeyboardEvent<HTMLButtonElement> ) => {
		handleButtonActivationKey({
			e,
			onClick,
			disabled,
			onKeyDown: props.onKeyDown
		});
	};

	const classes = getButtonClasses({ btnVariant, size, disabled, className });

	// Build ARIA attributes, filtering out undefined values
	const ariaAttributes = getDefinedAriaAttributes({
			'aria-label': ariaLabel,
			'aria-pressed': ariaPressed,
			'aria-expanded': ariaExpanded,
			'aria-disabled': disabled ? true : undefined
		});

	if ( link ) {
		if ( disabled ) {

			// Render as disabled span when link is provided but component is disabled
			return (
				<span
					className={classes}
					{...ariaAttributes}
					tabIndex={-1}
					role="button"
				>
					{children}
				</span>
			);
		}

		const isExternal = 'string' === typeof link.to && ( link.to.startsWith( 'http://' ) || link.to.startsWith( 'https://' ) || link.to.startsWith( 'admin.php' ) || link.to.startsWith( '/wp-admin/' ) );

		if ( isExternal ) {
			return (
				<a
					href={link.to}
					className={classes}
					{...ariaAttributes}
					role="button"
					tabIndex={0}
				>
					{children}
				</a>
			);
		}

		return (
			<Link
				to={link.to}
				className={classes}
				{...ariaAttributes}
				tabIndex={0}
				role="button"
				onKeyDown={( e ) => {
					if ( 'Enter' === e.key || ' ' === e.key ) {
						e.preventDefault();

						// Link navigation will be handled by the Link component
						( e.target as HTMLElement ).click();
					}
				}}
			>
				{children}
			</Link>
		);
	}

	return (
		<button
			type={props.type || 'button'}
			onClick={onClick}
			onKeyDown={handleKeyDown}
			className={classes}
			disabled={disabled}
			{...ariaAttributes}
			{...props}
		>
			{children}
		</button>
	);
};

ButtonInput.displayName = 'ButtonInput';

export default ButtonInput;
