import { forwardRef } from 'react';
import TextAreaInput from '@/components/Inputs/TextAreaInput';
import ButtonInput from '@/components/Inputs/ButtonInput';
import {
	buildControllerFieldProps,
	renderWrappedField
} from '@/components/Fields/fieldHelpers';
import { __ } from '@wordpress/i18n';
import { appendUniqueLine, hasLine } from '@/utils/lineList';

/**
 * IpBlockField component
 */
const IpBlockField = forwardRef(
	({ field, fieldState, label, help, context, className, ...props }, ref ) => {
		const { inputId, error, wrapperProps } = buildControllerFieldProps({
			field,
			fieldState,
			props,
			label,
			help,
			context,
			className
		});
		const ip = burst_settings.current_ip;

		// Ensure value is always a string
		const value = field.value || '';

		const handleChange = ( e ) => {

			// Don't prevent or modify the input - allow line breaks
			const newValue = e.target.value;
			field.onChange( newValue );
		};

		const handleAddIP = () => {
			if ( ! ip ) {
				return;
			}

			field.onChange( appendUniqueLine( value, ip ) );
		};

		// Check if the "Add current IP" button should be disabled
		// Compare with normalized lines to avoid false negatives due to whitespace
		const ipExists = () => ! ip || hasLine( value, ip );

		return renderWrappedField({
			wrapperProps,
			InputComponent: () => (
				<div className="w-full flex flex-col gap-2">
					<TextAreaInput
						ref={ref}
						id={inputId}
						placeholder={'127.0.0.1\n192.168.0.1'}
						aria-invalid={!! error}
						onChange={handleChange}
						value={value}
						rows={4}
						{...props}
					/>
					<ButtonInput
						onClick={handleAddIP}
						disabled={! ip || ipExists()}
						btnVariant="tertiary"
						size="md"
					>
						{__( 'Add current IP address', 'burst-statistics' )}
					</ButtonInput>
				</div>
			),
			inputProps: {}
		});
	}
);

IpBlockField.displayName = 'IpBlockField';
export default IpBlockField;
