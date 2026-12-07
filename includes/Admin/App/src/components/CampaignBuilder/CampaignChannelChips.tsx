import React from 'react';
import { __ } from '@wordpress/i18n';
import { Check } from 'lucide-react';
import type { CampaignPreset, CampaignPresetId } from './campaignUrl';

interface CampaignChannelChipsProps {
	presets: CampaignPreset[];
	selectedPreset: CampaignPresetId;
	onSelect: ( chip: CampaignPreset ) => void;
}

/**
 * 3x2 grid of channel preset buttons selecting utm_source and utm_medium defaults.
 *
 * @param {CampaignChannelChipsProps} props - Component props.
 * @return {JSX.Element} Preset selector grid.
 */
export const CampaignChannelChips: React.FC<CampaignChannelChipsProps> = ({
	presets,
	selectedPreset,
	onSelect
}) => (
	<div className="flex flex-col gap-2">
		<div id="burst-campaign-where" className="text-base font-semibold text-text-black">
			{ __( 'Where are you sharing it?', 'burst-statistics' ) }
		</div>
		<div
			role="group"
			aria-labelledby="burst-campaign-where"
			className="grid grid-cols-2 sm:grid-cols-3 gap-2"
		>
			{ presets.map( ( chip ) => {
				const isSelected = chip.id === selectedPreset;
				return (
					<button
						key={ chip.id }
						type="button"
						aria-pressed={ isSelected }
						onClick={ () => onSelect( chip ) }
						className={
							isSelected ?
								'flex h-11 cursor-pointer items-center justify-center gap-1.5 rounded-lg border-[1.5px] border-primary bg-green-50 px-2 text-base font-semibold text-green-800 transition-colors' :
								'flex h-11 cursor-pointer items-center justify-center rounded-lg border border-gray-300 bg-white px-2 text-base font-medium text-text-black transition-colors hover:bg-gray-50'
						}
					>
						{ isSelected && <Check size={ 14 } strokeWidth={ 2.5 } className="shrink-0" /> }
						<span className="truncate">{ chip.label }</span>
					</button>
				);
			}) }
		</div>
	</div>
);
