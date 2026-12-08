import { __ } from '@wordpress/i18n';

export interface SettingsField {
	id: string;
	value?: unknown;
}

/**
 * Read an on/off setting from a list of fields.
 *
 * @param {SettingsField[]} fields Settings fields.
 * @param {string}          id     Setting id.
 * @return {boolean} True when the setting is on.
 */
const isOn = ( fields: SettingsField[], id: string ): boolean => {
	const value = fields.find( ( field ) => id === field.id )?.value;
	return true === value || 1 === value || '1' === value;
};

/**
 * The message for tracking the server switched on for an event goal.
 *
 * @param {SettingsField[]} before Fields before the goal was saved.
 * @param {SettingsField[]} after  Fields after the goal was saved.
 * @return {string} The message, empty when nothing was switched on.
 */
export const getTrackingEnabledMessage = ( before: SettingsField[], after: SettingsField[]): string => {
	const isEnabled = ( id: string ) => ! isOn( before, id ) && isOn( after, id );

	if ( isEnabled( 'track_downloads' ) ) {
		return __( 'Download tracking is now on. You can turn it off in the settings after pausing or deleting this goal. Downloads also appear in your Events report.', 'burst-statistics' );
	}
	if ( isEnabled( 'enable_custom_events' ) ) {
		return __( 'Custom event tracking is now on. You can turn it off in the settings after pausing or deleting this goal. Events also appear in your Events report.', 'burst-statistics' );
	}
	return '';
};
