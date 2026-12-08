import { useState, useEffect, useMemo, useCallback } from 'react';
import { useQuery } from '@tanstack/react-query';
import { __, sprintf } from '@wordpress/i18n';
import FieldWrapper from '@/components/Fields/FieldWrapper';
import AsyncSelectInput from '@/components/Inputs/AsyncSelectInput';
import { getHooks } from '@/utils/api';

interface GoalHookInputProps {
	goalId: number;
	hook: string;
	label: string;
	help?: string;
	onChange: ( hook: string ) => void;
}

interface HookOption {
	value: string;
	label: string;
}

interface HooksApiResponse {
	hooks: string[];
}

/**
 * The WordPress action a hook goal counts.
 *
 * @param {GoalHookInputProps} props          Component props.
 * @param {number}             props.goalId   Goal id, for the input id.
 * @param {string}             props.hook     The current hook name.
 * @param {string}             props.label    The question shown above the input.
 * @param {string}             props.help     Optional help text, shown under the input.
 * @param {Function}           props.onChange Called with the new hook name.
 * @return {JSX.Element} The hook input.
 */
const GoalHookInput = ({ goalId, hook, label, help, onChange }: GoalHookInputProps ): JSX.Element => {
	const inputId = `goal-${goalId}-hook`;

	// Local copy: the goals cache notifies asynchronously, which would drop fast keystrokes in a controlled input.
	const [ value, setValue ] = useState( hook );

	// Sync local copy only when switching goals so fast typing is not overwritten.
	useEffect( () => {
		setValue( hook );
	}, [ goalId ]); // eslint-disable-line react-hooks/exhaustive-deps

	const { data, isFetching } = useQuery<HooksApiResponse>({
		queryKey: [ 'goalHooks' ],
		queryFn: async() => {
			const res = await getHooks( '' );
			return ( res || { hooks: [] }) as HooksApiResponse;
		},
		staleTime: 30 * 1000
	});

	const defaultOptions: HookOption[] = useMemo(
		() =>
			( data?.hooks || []).map( ( h: string ) => ({
				value: h,
				label: h
			}) ),
		[ data?.hooks ]
	);

	// Load options function for AsyncSelectInput (debounced internally by AsyncSelectInput).
	const loadOptions = useCallback(
		async( input: string, callback: ( options: HookOption[]) => void ) => {
			try {
				const res = await getHooks( input );
				const matches = ( res?.hooks || []) as string[];
				const options: HookOption[] = matches.map( ( h: string ) => ({
					value: h,
					label: h
				}) );
				callback( options );
			} catch {
				callback([]);
			}
		},
		[]
	);

	const isEmpty = ! isFetching && 0 === defaultOptions.length;

	return (
		<div data-tour="goal-field-hook">
			<FieldWrapper label={label} inputId={inputId} className="!px-0">
				<AsyncSelectInput
					inputId={inputId}
					name="goalHook"
					value={value}
					maxSelections={1}
					isSearchable={true}
					allowCustomValue={true}
					commitOnInputChange={true}
					placeholder={__( 'Search or enter hook name...', 'burst-statistics' )}
					defaultOptions={defaultOptions}
					loadOptions={loadOptions}
					isLoading={isFetching}
					className="w-full font-mono"
					customValueLabel={( val ) =>
						sprintf(

							/* translators: %s: a WordPress hook name typed by the user. */
							__( 'Use "%s"', 'burst-statistics' ),
							val
						)
					}
					isValidCustomValue={( val ) => 0 < val.trim().length}
					onChange={( option ) => {
						const next = 'string' === typeof option ? option : ( option?.value || '' );
						setValue( next );
						onChange( next );
					}}
					onClear={() => {
						setValue( '' );
						onChange( '' );
					}}
				/>
				{isEmpty ? (
					<p className="mt-2 text-sm text-text-gray">
						{__(
							'No hooks found in active plugins or your theme. Type a hook name to track it.',
							'burst-statistics'
						)}
					</p>
				) : help ? (
					<p className="mt-2 text-sm text-text-gray">{help}</p>
				) : null}
			</FieldWrapper>
		</div>
	);
};

export default GoalHookInput;
