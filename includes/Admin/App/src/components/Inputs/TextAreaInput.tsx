import { forwardRef, TextareaHTMLAttributes } from 'react';

interface TextAreaInputProps
	extends TextareaHTMLAttributes<HTMLTextAreaElement> {
	rows?: number;
	recommended?: boolean; // Add custom props to the interface
}

/**
 * Styled textarea input component
 */
const TextAreaInput = forwardRef<HTMLTextAreaElement, TextAreaInputProps>(
	({ className, rows = 4, recommended: _recommended, ...props }, ref ) => {
		void _recommended;
		return (
			<textarea
				ref={ref}
				rows={rows}
				className={`w-full rounded-md border border-gray-400 p-2 focus:border-primary-700 focus:outline-hidden focus:ring-3 disabled:cursor-not-allowed disabled:border-gray-200 disabled:bg-gray-200 ${className || ''}`}
				{...props}
			/>
		);
	}
);

TextAreaInput.displayName = 'TextAreaInput';

export default TextAreaInput;
