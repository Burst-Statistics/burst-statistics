import type { QueryClient } from '@tanstack/react-query';
import { getFields } from '@/utils/api';
import { toast } from '@/utils/toast';
import { getTrackingEnabledMessage } from './getTrackingEnabledMessage';
import type { SettingsField } from './getTrackingEnabledMessage';

/**
 * Load the settings again after an event goal changed, because the server switches on
 * the tracking it needs and locks those settings. Shows a message for what was switched on.
 *
 * @param {QueryClient} queryClient The query client holding the settings.
 * @return {Promise<void>} Resolves when the settings are up to date.
 */
// fallow-ignore-next-line complexity
export const refreshEventSettings = async( queryClient: QueryClient ): Promise<void> => {
	let fields: SettingsField[] | undefined;
	try {
		fields = ( await getFields() )?.fields;
	} catch {

		// The goal itself is saved, so a failed refresh must not report it as failed.
		return;
	}
	if ( ! Array.isArray( fields ) || 0 === fields.length ) {
		return;
	}

	const before = window.burst_settings?.fields;
	const message = Array.isArray( before ) ? getTrackingEnabledMessage( before as SettingsField[], fields ) : '';
	if ( window.burst_settings ) {
		( window.burst_settings as unknown as { fields: SettingsField[] }).fields = fields;
	}
	queryClient.setQueryData([ 'settings_fields' ], fields );

	if ( message ) {
		toast.info( message, { autoClose: 10000 });
	}
};
