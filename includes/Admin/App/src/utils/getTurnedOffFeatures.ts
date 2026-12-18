import { isFeatureEnabled } from '@/utils/isFeatureEnabled';
import { isCustomEventsEnabled } from '@/components/Events/isCustomEventsEnabled';

/** Features whose dashboard block is hidden while the feature is off. */
export type TurnedOffFeature = 'goals' | 'co2' | 'custom_events' | 'outgoing_links' | 'search_console';

export type FeatureStateInput = {

	/** Reads a settings field value; undefined for users without settings fields. */
	getValue: ( id: string ) => unknown;

	/** The `burst_settings` localization object, if present. */
	burstSettings?: {
		essentials_mode?: boolean;
		non_essential_features?: string[];
		custom_events_enabled?: boolean;
	};

	/** Whether the user may manage Burst, and so has the settings fields. */
	canManage: boolean;

	/** Whether the license unlocks Pro blocks such as outgoing links. */
	isLicenseValid: boolean;

	/** Whether the tour or its mock data is showing. */
	isTourActive: boolean;
};

/**
 * Per feature: whether it is known to be off, so its block can be hidden.
 *
 * Essentials mode features follow `isFeatureEnabled()`, which already hid
 * their blocks before, the tour included. Custom events has no tour mock data,
 * so it hides in the tour too. Outgoing links and Search Console stay visible
 * during the tour, which points at their blocks with mock data. Those two have
 * no localized flag, so for viewers their state is unknown and the block keeps
 * rendering its own message. Unlicensed outgoing links show an upsell, not a
 * turned-off state, so they stay too.
 */
const turnedOffChecks: Record<TurnedOffFeature, ( input: FeatureStateInput ) => boolean> = {
	goals: ({ getValue, burstSettings }) => ! isFeatureEnabled( 'goals', getValue( 'essentials_mode' ), burstSettings ),
	co2: ({ getValue, burstSettings }) => ! isFeatureEnabled( 'co2', getValue( 'essentials_mode' ), burstSettings ),
	custom_events: ({ getValue, burstSettings }) => ! isCustomEventsEnabled( getValue( 'enable_custom_events' ), burstSettings ),
	outgoing_links: ({ getValue, canManage, isLicenseValid, isTourActive }) =>
		! isTourActive && canManage && isLicenseValid && ! getValue( 'track_external_links' ),
	search_console: ({ getValue, canManage, isTourActive }) =>
		! isTourActive && canManage && ! getValue( 'enable_search_console' )
};

/**
 * Filter a page's features down to the ones that are turned off.
 *
 * @param {TurnedOffFeature[]} features - The features shown on the page, in page order.
 * @param {FeatureStateInput}  input    - Settings, permissions and tour state.
 * @return {TurnedOffFeature[]} The features to hide, in the same order.
 */
export const getTurnedOffFeatures = (
	features: TurnedOffFeature[],
	input: FeatureStateInput
): TurnedOffFeature[] => features.filter( ( feature ) => turnedOffChecks[ feature ]( input ) );
