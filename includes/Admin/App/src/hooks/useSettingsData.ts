import { useMemo } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { getFields, setFields } from '@/utils/api';
import { toast } from '@/utils/toast';
import useLicenseData from '@/hooks/useLicenseData';
import { __ } from '@wordpress/i18n';

interface SettingField {
	id: string;
	value: any; // eslint-disable-line @typescript-eslint/no-explicit-any
	[key: string]: any; // eslint-disable-line @typescript-eslint/no-explicit-any
}

interface UseSettingsDataResult {
	settings: SettingField[] | undefined;
	saveSettings: ( data: any ) => Promise<void>; // eslint-disable-line @typescript-eslint/no-explicit-any
	getValue: ( id: string ) => any; // eslint-disable-line @typescript-eslint/no-explicit-any
	addNotice: (
		settings_id: string,
		warning_type: string,
		message: string,
		title: string
	) => void;
	setValue: ( id: string, value: any ) => void; // eslint-disable-line @typescript-eslint/no-explicit-any
	isSavingSettings: boolean;
}

const syncGlobalBurstSettingsField = ( id: string, value: unknown ) => {
	if ( 'undefined' !== typeof window && ( window as any ).burst_settings?.fields ) { // eslint-disable-line @typescript-eslint/no-explicit-any
		( window as any ).burst_settings.fields = ( window as any ).burst_settings.fields.map( ( field: any ) => { // eslint-disable-line @typescript-eslint/no-explicit-any
			if ( field.id === id ) {
				return { ...field, value };
			}
			return field;
		});
	}
};

const syncGlobalBurstSettingsFields = ( variables?: Record<string, unknown> ) => {
	if ( 'undefined' !== typeof window && ( window as any ).burst_settings?.fields && variables ) { // eslint-disable-line @typescript-eslint/no-explicit-any
		( window as any ).burst_settings.fields = ( window as any ).burst_settings.fields.map( ( field: any ) => { // eslint-disable-line @typescript-eslint/no-explicit-any
			if ( Object.prototype.hasOwnProperty.call( variables, field.id ) ) {
				return { ...field, value: variables[field.id] };
			}
			return field;
		});
	}
};

/**
 * Custom hook for managing settings data using Tanstack Query.
 * This hook provides functions to fetch and update settings.
 */
const useSettingsData = (): UseSettingsDataResult => {
	const queryClient = useQueryClient();
	const { isLicenseValid } = useLicenseData();

	// Query for fetching settings from server
	const query = useQuery<SettingField[]>({
		queryKey: [ 'settings_fields' ],
		queryFn: async() => {
			const fields = await getFields();
			return fields.fields as SettingField[];
		},
		staleTime: 1000 * 60 * 5,
		initialData: ( window as any ).burst_settings?.fields as // eslint-disable-line @typescript-eslint/no-explicit-any
			| SettingField[]
			| undefined,
		retry: 0
	});

	const addNotice = (
		settings_id: string,
		warning_type: string,
		message: string,
		title: string
	) => {
		queryClient.setQueryData<SettingField[]>(
			[ 'settings_fields' ],
			( oldData ) => {
				if ( ! oldData ) {
					return oldData;
				}

				return oldData.map( ( field ) => {
					if ( field.id !== settings_id ) {
						return field;
					}

					const updatedNotice = {
						title,
						label: warning_type,
						description: message
					};

					return {
						...field,
						notice: updatedNotice
					};
				});
			}
		);
	};

	const getValue = ( id: string ) => {
		const field = query.data?.find( ( f ) => f.id === id );
		return field?.value;
	};

	const setValue = ( id: string, value: any ) => { // eslint-disable-line @typescript-eslint/no-explicit-any
		syncGlobalBurstSettingsField( id, value );

		queryClient.setQueryData<SettingField[]>(
			[ 'settings_fields' ],
			( oldData ) => {
				if ( ! oldData ) {
					return oldData;
				}

				return oldData.map( ( field ) => {
					if ( field.id !== id ) {
						return field;
					}
					return {
						...field,
						value
					};
				});
			}
		);
	};

	// Update Mutation for settings data
	const { mutateAsync: saveSettings, isPending: isSavingSettings } =
		useMutation<void, Error, Record<string, unknown>>({
			mutationFn: async( data: Record<string, unknown> ) => {
				const response = await setFields( data );

				// The server refused one or more values; the request layer already
				// showed its message, so don't report the save as successful. The
				// other fields in the request were stored, so refetch what the
				// server holds now.
				if ( false === response?.success ) {
					await queryClient.invalidateQueries({
						queryKey: [ 'settings_fields' ],
						refetchType: 'active'
					});
					throw new Error( response.message ?? '' );
				}
			},
			onSuccess: async( _data, variables ) => {
				toast.success( __( 'Settings saved', 'burst-statistics' ) );

				// The menu is localized on page load, and essentials mode adds or
				// removes the Goals page, so reload for the menu to follow.
				if (
					variables &&
					Object.prototype.hasOwnProperty.call( variables, 'essentials_mode' ) &&
					Boolean( variables.essentials_mode ) !== Boolean( window.burst_settings?.essentials_mode )
				) {
					window.location.reload();
					return;
				}

				syncGlobalBurstSettingsFields( variables );

				// Merge saved values into the cache first so integration rows and other
				// fields stay visible while a background refetch runs.
				queryClient.setQueryData<SettingField[]>(
					[ 'settings_fields' ],
					( oldData ) => {
						if ( ! oldData || ! variables ) {
							return oldData;
						}

						return oldData.map( ( field ) => {
							if ( ! Object.prototype.hasOwnProperty.call( variables, field.id ) ) {
								return field;
							}

							return {
								...field,
								value: variables[field.id]
							};
						});
					}
				);

				await queryClient.invalidateQueries({
					queryKey: [ 'settings_fields' ],
					refetchType: 'active'
				});
			}
		});

	// Memoize settings to only create new objects when data actually changes.
	const settings = useMemo( () => {
		const settingsData = query.data;
		if ( 'undefined' === typeof settingsData ) {
			return settingsData;
		}

		// Parse the fields list. Any blocked pro features get unblocked here.
		return settingsData.map( ( field ) => {
			let updatedField = field;
			if ( field.pro && isLicenseValid ) {
				updatedField = { ...field, ...field.pro };
			}
			return updatedField;
		});
	}, [ query.data, isLicenseValid ]);

	return {
		settings,
		saveSettings,
		getValue,
		addNotice,
		setValue,
		isSavingSettings
	};
};

export default useSettingsData;
