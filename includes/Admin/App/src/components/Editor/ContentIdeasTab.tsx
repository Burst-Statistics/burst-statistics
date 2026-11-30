import React, { useState } from 'react';
import { __, sprintf, _n } from '@wordpress/i18n';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { ChevronDown } from 'lucide-react';
import Icon from '@/utils/Icon';
import {
	getContentRecommendationsStatus,
	getContentRecommendationsIdeas,
	regenerateContentIdeas,
	ContentRecommendationIdea
} from '@/api/getContentRecommendationsData';
import { AiSetupNotice } from './AiSetupNotice';
import { CardListSkeleton } from './CardListSkeleton';
import { ContentIdeasLocked } from './ContentIdeasLocked';
import { ContentRecommendationsSettingsModal } from './ContentRecommendationsSettingsModal';
import { CreateDraftModal } from './CreateDraftModal';
import { DEFAULT_CONTENT_IDEAS_PERIOD } from './contentIdeasPeriod';
import { EditorErrorNotice } from './EditorErrorNotice';
import { IdeaCard } from './IdeaCard';
import { UnansweredTermsList } from './UnansweredTermsList';

interface ContentIdeasTabProps {
	isPro: boolean;
}

/**
 * Content ideas tab of the Burst editor sidebar.
 *
 * Free shows the locked state. Pro without a connected AI provider shows the
 * unanswered search terms as writing suggestions; with a provider it shows
 * the generated ideas.
 *
 * @param props       - Component properties.
 * @param props.isPro - Whether Burst Pro is active.
 * @return The tab content.
 */
// fallow-ignore-next-line complexity
export const ContentIdeasTab: React.FC<ContentIdeasTabProps> = ({ isPro }) => {
	const queryClient = useQueryClient();
	const [ period, setPeriod ] = useState<string>( DEFAULT_CONTENT_IDEAS_PERIOD );
	const [ dismissedIdeaIds, setDismissedIdeaIds ] = useState<string[]>([]);
	const [ activeDraftIdea, setActiveDraftIdea ] = useState<ContentRecommendationIdea | null>( null );
	const [ isSettingsOpen, setIsSettingsOpen ] = useState<boolean>( false );

	const canManage = Boolean( window.burst_settings?.manage_burst_statistics );

	const { data: statusData, isLoading: isLoadingStatus, error: statusError } = useQuery({
		queryKey: [ 'content-recommendations-status' ],
		queryFn: getContentRecommendationsStatus,
		enabled: isPro
	});

	const isAiEnabled = Boolean( statusData?.ai?.enabled );

	const { data: ideasData, isLoading: isLoadingIdeas, error: ideasError } = useQuery({
		queryKey: [ 'content-recommendations-ideas', period ],
		queryFn: () => getContentRecommendationsIdeas( period ),
		enabled: isPro && isAiEnabled,

		// A failed generation is a paid call: never repeat it automatically.
		retry: false
	});

	const regenerateMutation = useMutation({
		mutationFn: () => regenerateContentIdeas( period ),
		onSuccess: ( data ) => {
			queryClient.setQueryData([ 'content-recommendations-ideas', period ], data );
			setDismissedIdeaIds([]);
		}
	});

	if ( ! isPro ) {
		return <ContentIdeasLocked />;
	}

	if ( isLoadingStatus ) {
		return <CardListSkeleton />;
	}

	if ( statusError || ! statusData ) {
		return <EditorErrorNotice error={ statusError ?? new Error() } />;
	}

	const totalSearchCount = statusData.total_search_count;
	const targetCount = statusData.target_count;
	const visibleIdeas = ( ideasData?.ideas ?? []).filter( ( idea ) => ! dismissedIdeaIds.includes( idea.id ) );
	const isGeneratingElsewhere = 0 < ( ideasData?.retry_after ?? 0 );

	return (
		<div className="flex flex-col gap-4" style={{ gap: '16px' }}>
			<div className="flex items-center justify-between border-b border-gray-200 pb-3 gap-2">
				<span className="text-xs font-semibold text-text-black uppercase tracking-wider">
					{ isAiEnabled ? __( 'Content ideas', 'burst-statistics' ) : __( 'Searches without results', 'burst-statistics' ) }
				</span>
				<div className="flex items-center gap-1.5 shrink-0">
					<div className="relative inline-flex items-center">
						<select
							value={ period }
							onChange={ ( e ) => setPeriod( e.target.value ) }
							aria-label={ __( 'Period', 'burst-statistics' ) }
							className="appearance-none rounded-md border border-gray-400 bg-white pl-2.5 pr-7 py-1 text-xs font-medium text-text-black shadow-xs hover:border-gray-500 focus:border-primary focus:outline-hidden focus:ring-1 focus:ring-primary cursor-pointer"

							// wp-admin gives every select its own arrow as a background image; ours is the icon next to it.
							style={{ minWidth: '82px', backgroundImage: 'none' }}
						>
							<option value="7">{ __( '7 days', 'burst-statistics' ) }</option>
							<option value="30">{ __( '30 days', 'burst-statistics' ) }</option>
							<option value="90">{ __( '90 days', 'burst-statistics' ) }</option>
						</select>
						<ChevronDown size={ 14 } className="pointer-events-none absolute right-1.5 text-gray-500" aria-hidden="true" />
					</div>
					{ canManage && (
						<button
							type="button"
							onClick={ () => setIsSettingsOpen( true ) }
							className="rounded-lg p-1 text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors cursor-pointer shrink-0"
							title={ __( 'Settings', 'burst-statistics' ) }
							aria-label={ __( 'Settings', 'burst-statistics' ) }
						>
							<Icon name="cog" size={ 16 } />
						</button>
					) }
				</div>
			</div>

			{ totalSearchCount < targetCount && (
				<div className="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 flex flex-col gap-2" style={{ gap: '8px' }}>
					<div className="flex items-center justify-between text-xs font-medium">
						<span className="text-text-black">{ __( 'Collecting site searches', 'burst-statistics' ) }</span>
						<span className="text-text-gray font-mono">{ totalSearchCount } / { targetCount }</span>
					</div>
					<div className="h-2 w-full rounded-full bg-gray-200 overflow-hidden">
						<div
							className="h-full bg-primary transition-all duration-500 rounded-full"
							style={{ width: `${ Math.min( 100, Math.max( 5, ( totalSearchCount / targetCount ) * 100 ) ) }%` }}
						></div>
					</div>
					<p className="text-[11px] text-text-gray leading-relaxed">
						{ sprintf(

							/* translators: %d: number of searches needed. */
							__( 'Ideas get more reliable once the site has %d searches.', 'burst-statistics' ),
							targetCount
						) }
					</p>
				</div>
			) }

			{ ! isAiEnabled && (
				<>
					<AiSetupNotice ai={ statusData.ai } />
					<UnansweredTermsList period={ period } />
				</>
			) }

			{ isAiEnabled && (
				<>
					<div className="flex items-center justify-between text-xs text-text-gray pt-0.5">
						<span className="font-medium">
							{ ideasData && sprintf(

								/* translators: %d: number of site searches in the selected period. */
								_n( '%d search in this period', '%d searches in this period', ideasData.search_count, 'burst-statistics' ),
								ideasData.search_count
							) }
						</span>
						<button
							type="button"
							onClick={ () => regenerateMutation.mutate() }
							disabled={ regenerateMutation.isPending || isLoadingIdeas }
							className="inline-flex items-center gap-1 text-xs font-medium text-text-gray hover:text-primary disabled:text-gray-400 transition-colors cursor-pointer"
						>
							<Icon name="sync" size={ 12 } className={ regenerateMutation.isPending ? 'animate-spin' : '' } />
							{ __( 'Regenerate', 'burst-statistics' ) }
						</button>
					</div>

					<EditorErrorNotice error={ regenerateMutation.error ?? ideasError } />

					{ isLoadingIdeas && <CardListSkeleton /> }

					{ ! isLoadingIdeas && 0 < visibleIdeas.length && (
						<div className="flex flex-col gap-3.5" style={{ gap: '14px' }}>
							{ visibleIdeas.map( ( idea ) => (
								<IdeaCard
									key={ idea.id }
									idea={ idea }
									onDismiss={ ( dismissed ) => setDismissedIdeaIds( ( prev ) => [ ...prev, dismissed.id ]) }
									onCreateDraft={ setActiveDraftIdea }
								/>
							) ) }
						</div>
					) }

					{ ! isLoadingIdeas && ! ideasError && 0 === visibleIdeas.length && (
						<div className="rounded-xl border border-dashed border-gray-200 p-6 text-center text-xs text-text-gray">
							<p>
								{ isGeneratingElsewhere ?
									__( 'No ideas yet. A generation started moments ago; check back in a minute.', 'burst-statistics' ) :
									__( 'No searches without results in this period.', 'burst-statistics' ) }
							</p>
						</div>
					) }
				</>
			) }

			<CreateDraftModal
				idea={ activeDraftIdea }
				isOpen={ Boolean( activeDraftIdea ) }
				onClose={ () => setActiveDraftIdea( null ) }
			/>

			{ canManage && isSettingsOpen && (
				<ContentRecommendationsSettingsModal
					onClose={ () => setIsSettingsOpen( false ) }
					onSaved={ () => {
						queryClient.invalidateQueries({ queryKey: [ 'content-recommendations-status' ] });
						queryClient.invalidateQueries({ queryKey: [ 'content-recommendations-ideas' ] });
					} }
				/>
			) }
		</div>
	);
};
