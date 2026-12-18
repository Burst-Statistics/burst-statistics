import { __, _n, sprintf } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import useFeatureActivationAction, { type FeatureActivationTarget } from '@/hooks/useFeatureActivationAction';
import { isTourActive } from '@/store/useTourStore';
import type { TurnedOffFeature } from '@/utils/getTurnedOffFeatures';

type TurnedOffFeatureConfig = FeatureActivationTarget & {

	/** Name of the hidden block. */
	label: string;

	/** Button label, starting with a verb. */
	action: string;
};

/**
 * Per feature: the hidden block's name and how to turn the feature on.
 * Plain toggles save in place, so the block appears without leaving the page.
 * Essentials mode and Search Console link to their settings, because turning
 * them on changes the tracking script or needs a connect flow.
 */
const featureConfigs: Record<TurnedOffFeature, TurnedOffFeatureConfig> = {
	goals: {
		label: __( 'Goals', 'burst-statistics' ),
		action: __( 'Turn off Essentials mode', 'burst-statistics' ),
		to: '/settings/general'
	},
	co2: {
		label: __( 'Page weight', 'burst-statistics' ),
		action: __( 'Turn off Essentials mode', 'burst-statistics' ),
		to: '/settings/general'
	},
	custom_events: {
		label: __( 'Events', 'burst-statistics' ),
		action: __( 'Track custom events', 'burst-statistics' ),
		field: 'enable_custom_events'
	},
	outgoing_links: {
		label: __( 'Outgoing links', 'burst-statistics' ),
		action: __( 'Track outgoing links', 'burst-statistics' ),
		field: 'track_external_links'
	},
	search_console: {
		label: __( 'Google searches', 'burst-statistics' ),
		action: __( 'Enable Search Console', 'burst-statistics' ),
		to: '/settings/integrations'
	}
};

type TurnedOffFeaturesRowProps = {

	/** Turned-off features whose blocks the page hides, from `useTurnedOffFeatures`. */
	features: TurnedOffFeature[];
};

/**
 * One quiet row at the bottom of a dashboard page that lists the blocks hidden
 * because their feature is off, each with the action that turns it back on.
 * Users without the manage capability cannot change settings, so for them the
 * row would only be noise and renders nothing. It also stays out of the tour,
 * where its settings links would lead away from the tour steps.
 *
 * @param {TurnedOffFeaturesRowProps} props - Component props.
 * @return {JSX.Element|null} The row, or null when nothing is hidden.
 */
const TurnedOffFeaturesRow = ({ features }: TurnedOffFeaturesRowProps ) => {
	const getButtonAction = useFeatureActivationAction();

	if ( 0 === features.length || ! window.burst_settings?.manage_burst_statistics || isTourActive() ) {
		return null;
	}

	return (
		<div className="col-span-12 flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border border-dashed border-gray-300 px-5 py-4">
			<p className="text-sm text-text-gray">
				{ sprintf(

					/* translators: %d: number of hidden dashboard blocks. */
					_n(
						'%d block is hidden because its feature is off.',
						'%d blocks are hidden because their features are off.',
						features.length,
						'burst-statistics'
					),
					features.length
				) }
			</p>

			<ul className="flex flex-wrap items-center gap-x-6 gap-y-3">
				{ features.map( ( feature ) => {
					const config = featureConfigs[ feature ];

					return (
						<li key={ feature } className="flex items-center gap-3">
							<span className="text-sm font-medium text-text-black">{ config.label }</span>
							<ButtonInput btnVariant="tertiary" size="sm" { ...getButtonAction( config ) }>
								{ config.action }
							</ButtonInput>
						</li>
					);
				}) }
			</ul>
		</div>
	);
};

export default TurnedOffFeaturesRow;
