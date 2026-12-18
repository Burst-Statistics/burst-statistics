import useSettingsData from '@/hooks/useSettingsData';

/** Where a "turn this feature on" button leads. */
export type FeatureActivationTarget = {

	/** Settings field the button switches on in place. Takes precedence over `to`. */
	field?: string;

	/** Settings route the button opens when turning on needs more than a toggle. */
	to?: string;
};

/** Props spread onto a ButtonInput: an in-place save or a settings link. */
type FeatureActivationButtonProps =
	| { onClick: () => void; disabled: boolean }
	| { link: { to: string } };

/**
 * Shared button behaviour for prompts that turn a feature on. A plain toggle
 * saves its settings field in place, through the regular fields/set endpoint,
 * so the gated block loads as soon as the save lands. Anything that needs more
 * than a toggle (a connect flow, a tracking script change) links to its
 * settings route instead.
 *
 * @return {Function} Maps a target to the props for its ButtonInput.
 */
const useFeatureActivationAction = () => {
	const { saveSettings, isSavingSettings } = useSettingsData();

	return ({ field, to }: FeatureActivationTarget ): FeatureActivationButtonProps => {
		if ( field ) {
			return { onClick: () => void saveSettings({ [ field ]: true }), disabled: isSavingSettings };
		}

		return { link: { to: to ?? '/settings' } };
	};
};

export default useFeatureActivationAction;
