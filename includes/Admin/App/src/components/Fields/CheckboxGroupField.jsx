import CheckboxGroupInput from '@/components/Inputs/CheckboxGroupInput';
import { createFieldComponent } from '@/components/Fields/fieldHelpers';

/**
 * CheckboxGroupField component
 */
const CheckboxGroupField = createFieldComponent( CheckboxGroupInput, {
	customizeInputProps: ( inputProps, { label, props }) => ({
		...inputProps,
		label,
		optionDescriptions: props?.setting?.option_descriptions
	})
});

CheckboxGroupField.displayName = 'CheckboxGroupField';

export default CheckboxGroupField;
