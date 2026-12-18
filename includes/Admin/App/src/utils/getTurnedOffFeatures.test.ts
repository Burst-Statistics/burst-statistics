import assert from 'node:assert/strict';
import test from 'node:test';
import { getTurnedOffFeatures, type FeatureStateInput, type TurnedOffFeature } from './getTurnedOffFeatures';

const allFeatures: TurnedOffFeature[] = [ 'goals', 'co2', 'custom_events', 'outgoing_links', 'search_console' ];
const burstSettings = { non_essential_features: [ 'goals', 'scroll_depth', 'co2' ] };

/**
 * Build the input for a licensed manager outside the tour.
 *
 * @param {Object} values    - Settings field values by id.
 * @param {Object} overrides - Input fields to override.
 * @return {FeatureStateInput} The input.
 */
const managerInput = ( values: Record<string, unknown>, overrides: Partial<FeatureStateInput> = {}): FeatureStateInput => ({
	getValue: ( id ) => values[ id ],
	burstSettings,
	canManage: true,
	isLicenseValid: true,
	isTourActive: false,
	...overrides
});

const allOn = {
	essentials_mode: false,
	enable_custom_events: true,
	track_external_links: true,
	enable_search_console: true
};

test( 'nothing is hidden when every feature is on', () => {
	assert.deepStrictEqual( getTurnedOffFeatures( allFeatures, managerInput( allOn ) ), []);
});

test( 'every switched-off feature is hidden, in page order', () => {
	const input = managerInput({ essentials_mode: true, enable_custom_events: false, track_external_links: false, enable_search_console: false });
	assert.deepStrictEqual( getTurnedOffFeatures( allFeatures, input ), allFeatures );
});

test( 'only the features the page asks about are returned', () => {
	const input = managerInput({ ...allOn, essentials_mode: true });
	assert.deepStrictEqual( getTurnedOffFeatures([ 'custom_events', 'co2' ], input ), [ 'co2' ]);
});

test( 'the tour keeps outgoing links and Search Console visible for its mock data', () => {
	const input = managerInput({ enable_custom_events: false, track_external_links: false, enable_search_console: false }, { isTourActive: true });
	assert.deepStrictEqual( getTurnedOffFeatures([ 'custom_events', 'outgoing_links', 'search_console' ], input ), [ 'custom_events' ]);
});

test( 'essentials mode hides its blocks during the tour too, as before', () => {
	const input = managerInput({ ...allOn, essentials_mode: true }, { isTourActive: true });
	assert.deepStrictEqual( getTurnedOffFeatures([ 'goals', 'co2' ], input ), [ 'goals', 'co2' ]);
});

test( 'unlicensed outgoing links keep their upsell instead of hiding', () => {
	const input = managerInput({ ...allOn, track_external_links: false }, { isLicenseValid: false });
	assert.deepStrictEqual( getTurnedOffFeatures([ 'outgoing_links' ], input ), []);
});

test( 'viewers hide only features with a localized flag', () => {
	const input: FeatureStateInput = {
		getValue: () => undefined,
		burstSettings: { ...burstSettings, essentials_mode: true, custom_events_enabled: false },
		canManage: false,
		isLicenseValid: true,
		isTourActive: false
	};
	assert.deepStrictEqual( getTurnedOffFeatures( allFeatures, input ), [ 'goals', 'co2', 'custom_events' ]);
});
