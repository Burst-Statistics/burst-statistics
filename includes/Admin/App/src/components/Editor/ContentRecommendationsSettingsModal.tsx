import React, { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { ChevronDown } from 'lucide-react';
import Icon from '@/utils/Icon';
import SwitchInput from '@/components/Inputs/SwitchInput';
import {
	ContentRecommendationSettings,
	getRecommendationSettings,
	saveRecommendationSettings
} from '@/api/getContentRecommendationsData';
import { EditorErrorNotice } from './EditorErrorNotice';
import { EditorModal } from './EditorModal';

const SETTINGS_QUERY_KEY = [ 'content-recommendations-settings' ];

interface SettingsModalProps {
	onClose: () => void;
	onSaved: () => void;
}

/**
 * Settings for content recommendations: search tracking, the minimum search
 * count, the blocklist and a preview of what is sent to the AI provider.
 *
 * Only rendered for users who can manage Burst; the routes enforce the same.
 *
 * @param props         - Component properties.
 * @param props.onClose - Called to close the modal.
 * @param props.onSaved - Called after the settings are saved.
 * @return The settings modal.
 */
export const ContentRecommendationsSettingsModal: React.FC<SettingsModalProps> = ({ onClose, onSaved }) => {
	const queryClient = useQueryClient();
	const [ draft, setDraft ] = useState<ContentRecommendationSettings | null>( null );
	const [ showPreview, setShowPreview ] = useState( false );

	const { data, error: loadError } = useQuery({
		queryKey: SETTINGS_QUERY_KEY,
		queryFn: getRecommendationSettings
	});

	// Start editing from the stored settings once they arrive.
	useEffect( () => {
		if ( data?.settings ) {
			setDraft( ( current ) => current ?? data.settings );
		}
	}, [ data ]);

	const saveMutation = useMutation({
		mutationFn: saveRecommendationSettings,
		onSuccess: ( response ) => {
			queryClient.setQueryData( SETTINGS_QUERY_KEY, response );
			onSaved();
			onClose();
		}
	});

	const footer = (
		<>
			<button
				type="button"
				onClick={ onClose }
				className="rounded-md border border-gray-400 bg-white px-4 py-2 text-xs font-medium text-text-black hover:bg-gray-100 transition-colors cursor-pointer"
			>
				{ __( 'Cancel', 'burst-statistics' ) }
			</button>
			<button
				type="button"
				onClick={ () => draft && saveMutation.mutate( draft ) }
				disabled={ ! draft || saveMutation.isPending }
				className="inline-flex items-center gap-1.5 rounded-md bg-primary hover:bg-primary-600 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50 transition-colors shadow-xs cursor-pointer"
			>
				{ saveMutation.isPending && <Icon name="loading" size={ 13 } color="white" /> }
				{ __( 'Save changes', 'burst-statistics' ) }
			</button>
		</>
	);

	return (
		<EditorModal
			isOpen={ true }
			onClose={ onClose }
			title={ __( 'Content recommendation settings', 'burst-statistics' ) }
			iconName="cog"
			iconColor="gray"
			footer={ footer }
		>
			<EditorErrorNotice error={ loadError ?? saveMutation.error } />

			{ ! draft && ! loadError && <div className="h-40 w-full rounded-xl bg-gray-100 animate-pulse"></div> }

			{ draft && (
				<>
					<div className="flex items-center justify-between gap-4">
						<div className="flex flex-col gap-1">
							<span className="font-semibold text-text-black block text-sm">
								{ __( 'Track site searches', 'burst-statistics' ) }
							</span>
							<p className="text-xs text-text-gray">
								{ __( 'Record what visitors search for on this site to discover missing content.', 'burst-statistics' ) }
							</p>
						</div>
						<SwitchInput
							value={ draft.track_search }
							onChange={ ( value: boolean ) => setDraft({ ...draft, track_search: value }) }
							size="small"
						/>
					</div>

					<div className="flex flex-col gap-2 border-t border-gray-200 pt-6">
						<div className="flex flex-col gap-1">
							<label htmlFor="burst-setting-min-searches" className="font-semibold text-text-black block text-sm">
								{ __( 'Minimum searches per term', 'burst-statistics' ) }
							</label>
							<p className="text-xs text-text-gray">
								{ __( 'A term must be searched at least this many times before it is sent to the AI provider.', 'burst-statistics' ) }
							</p>
						</div>
						<div className="relative mt-1">
							<select
								id="burst-setting-min-searches"
								value={ draft.ai_min_searches }
								onChange={ ( e ) => setDraft({ ...draft, ai_min_searches: Number( e.target.value ) }) }
								className="w-full appearance-none rounded-md border border-gray-400 bg-white pl-3 pr-8 py-2 text-sm text-text-black shadow-xs focus:border-primary focus:outline-hidden focus:ring-2 focus:ring-primary/20 cursor-pointer"

								// wp-admin gives every select its own arrow as a background image; ours is the icon next to it.
								style={{ backgroundImage: 'none' }}
							>
								<option value={ 1 }>{ __( '1 search (include rare queries)', 'burst-statistics' ) }</option>
								<option value={ 2 }>{ __( '2 searches', 'burst-statistics' ) }</option>
								<option value={ 3 }>{ __( '3 searches (recommended)', 'burst-statistics' ) }</option>
								<option value={ 5 }>{ __( '5 searches', 'burst-statistics' ) }</option>
								<option value={ 10 }>{ __( '10 searches (high volume only)', 'burst-statistics' ) }</option>
							</select>
							<ChevronDown
								size={ 16 }
								className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-gray-500"
								aria-hidden="true"
							/>
						</div>
					</div>

					<div className="flex flex-col gap-2 border-t border-gray-200 pt-6">
						<div className="flex flex-col gap-1">
							<label htmlFor="burst-setting-blocklist" className="font-semibold text-text-black block text-sm">
								{ __( 'Blocklist terms (comma-separated)', 'burst-statistics' ) }
							</label>
							<p className="text-xs text-text-gray">
								{ __( 'Searches that contain one of these words are never sent to the AI provider.', 'burst-statistics' ) }
							</p>
						</div>
						<textarea
							id="burst-setting-blocklist"
							rows={ 3 }
							value={ draft.ai_blocklist }
							onChange={ ( e ) => setDraft({ ...draft, ai_blocklist: e.target.value }) }
							className="w-full rounded-md border border-gray-400 bg-white p-2.5 text-sm text-text-black shadow-xs focus:border-primary focus:outline-hidden focus:ring-2 focus:ring-primary/20 placeholder:text-text-gray-light mt-1"
							placeholder={ __( 'e.g. order, account, invoice, @', 'burst-statistics' ) }
						/>
					</div>

					<div className="flex flex-col gap-3 border-t border-gray-200 pt-6">
						<button
							type="button"
							onClick={ () => setShowPreview( ! showPreview ) }
							aria-expanded={ showPreview }
							className="flex w-full items-center justify-between text-xs font-semibold text-text-gray hover:text-text-black cursor-pointer"
						>
							<span>{ __( 'What is sent to the AI provider', 'burst-statistics' ) }</span>
							<Icon name={ showPreview ? 'chevron-up' : 'chevron-down' } size={ 14 } />
						</button>

						{ showPreview && (
							<div className="flex flex-col gap-2.5 rounded-lg bg-gray-50 border border-gray-300 p-3.5 text-xs">
								<p className="text-text-gray leading-relaxed">
									{ __(
										'To generate ideas, Burst sends the search terms and counts below and the titles of your most recent posts to the provider you connected in the WordPress AI plugin. Searches that look like an email address, phone number or postcode are left out. A full draft also sends the chosen title, the outline and your instructions.',
										'burst-statistics'
									) }
								</p>
								<div className="font-mono text-[11px] bg-white rounded border border-gray-300 p-2.5 overflow-auto max-h-48">
									<pre>{ JSON.stringify( data?.preview ?? {}, null, 2 ) }</pre>
								</div>
							</div>
						) }
					</div>
				</>
			) }
		</EditorModal>
	);
};
