import { forwardRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import TextAreaInput from '@/components/Inputs/TextAreaInput';
import FieldWrapper from '@/components/Fields/FieldWrapper';
import SpamSpikeSuggestionBanner from '@/components/Fields/SpamSpikeSuggestionBanner';
import { buildControllerFieldProps } from '@/components/Fields/fieldHelpers';
import useTasks from '@/store/useTasksStore';
import { appendUniqueLine } from '@/utils/lineList';

/**
 * TextAreaField component, with optional inline spam-spike suggestion support
 * for the custom block rules field.
 */
const TextAreaField = forwardRef(
	({ field, fieldState, label, help, context, className, setting, ...props }, ref ) => {
		const queryClient = useQueryClient();
		const dismissTask = useTasks( ( state ) => state.dismissTask );
		const [ dismissedLocally, setDismissedLocally ] = useState( false );

		const {
			control,
			options,
			pro,
			recommended,
			settingsIsUpdating,
			...domProps
		} = props;
		void control;
		void options;
		void pro;
		void recommended;
		void settingsIsUpdating;

		const { inputId, error, wrapperProps } = buildControllerFieldProps({
			field,
			fieldState,
			props: domProps,
			label,
			help,
			context,
			className
		});

		const value = 'string' === typeof field.value ? field.value : '';
		const suggestion = ! dismissedLocally ? setting?.spam_spike_suggestion : null;

		const handleAddSuggestedRule = ( rule ) => {
			field.onChange( appendUniqueLine( value, rule ) );
		};

		const handleDismissSuggestion = async() => {
			setDismissedLocally( true );
			try {
				await dismissTask( 'spam_browser_spike' );
			} finally {
				queryClient.setQueryData([ 'settings_fields' ], ( oldData ) => {
					if ( ! Array.isArray( oldData ) ) {
						return oldData;
					}
					return oldData.map( ( item ) =>
						'custom_block_rules' === item.id ?
							{ ...item, spam_spike_suggestion: undefined } :
							item
					);
				});
				await queryClient.invalidateQueries({
					queryKey: [ 'settings_fields' ],
					refetchType: 'active'
				});
			}
		};

		return (
			<FieldWrapper {...wrapperProps}>
				<div className="w-full">
					{suggestion && (
						<SpamSpikeSuggestionBanner
							suggestion={suggestion}
							currentRulesValue={value}
							onAddRule={handleAddSuggestedRule}
							onDismiss={() => {
								void handleDismissSuggestion();
							}}
							disabled={domProps.disabled}
						/>
					)}
					<TextAreaInput
						ref={ref}
						id={inputId}
						aria-invalid={!! error}
						{...field}
						value={value}
						{...domProps}
					/>
				</div>
			</FieldWrapper>
		);
	}
);

TextAreaField.displayName = 'TextAreaField';

export default TextAreaField;
