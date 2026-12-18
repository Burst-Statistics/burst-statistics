import useSettingsData from '@/hooks/useSettingsData';
import useLicenseData from '@/hooks/useLicenseData';
import { isTourActive } from '@/store/useTourStore';
import { getTurnedOffFeatures, type TurnedOffFeature } from '@/utils/getTurnedOffFeatures';

/**
 * The features on a page that are turned off, so the page can hide their
 * blocks and list them in a `TurnedOffFeaturesRow` instead.
 *
 * @param {TurnedOffFeature[]} features - The features shown on the page, in page order.
 * @return {TurnedOffFeature[]} The turned-off features, in the same order.
 */
export const useTurnedOffFeatures = ( features: TurnedOffFeature[]): TurnedOffFeature[] => {
	const { getValue } = useSettingsData();
	const { isLicenseValid } = useLicenseData();

	return getTurnedOffFeatures( features, {
		getValue,
		burstSettings: window.burst_settings,
		canManage: Boolean( window.burst_settings?.manage_burst_statistics ),
		isLicenseValid: Boolean( isLicenseValid ),
		isTourActive: isTourActive()
	});
};
