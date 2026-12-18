import { __ } from '@wordpress/i18n';
import {
	useMutation,
	useQuery,
	useQueryClient,
	type QueryClient
} from '@tanstack/react-query';
import { toast } from '@/utils/toast';
import {
	EMPTY_OPPORTUNITIES_RESPONSE,
	dismissOpportunity,
	getOpportunities,
	snoozeOpportunity,
	type OpportunityMutationPayload,
	type OpportunityMutationResponse
} from '@/api/getOpportunities';
import {
	getOpportunitySource,
	removeOpportunityByKey,
	type OpportunitiesResponse,
	type OpportunityItem
} from '@/utils/opportunities';

type OpportunityMutateAction = (
	payload: OpportunityMutationPayload
) => Promise<OpportunityMutationResponse>;

const buildMutationConfig = (
	queryClient: QueryClient,
	action: OpportunityMutateAction
) => ({
	mutationFn: async( item: OpportunityItem ) => {
		const source = getOpportunitySource( item );
		const response = await action({ id: item.key, source });
		if ( ! response.success ) {
			throw new Error(
				response.message || __( 'Could not update opportunity.', 'burst-statistics' )
			);
		}
		return { source };
	},
	onMutate: async( item: OpportunityItem ) => {
		await queryClient.cancelQueries({ queryKey: [ 'opportunities' ] });
		const previousData = queryClient.getQueryData<OpportunitiesResponse>([ 'opportunities' ]);
		const source = getOpportunitySource( item );

		if ( previousData ) {
			queryClient.setQueryData<OpportunitiesResponse>([ 'opportunities' ], {
				...previousData,
				opportunities: removeOpportunityByKey(
					previousData.opportunities,
					item.key,
					source
				)
			});
		}

		return { previousData };
	},
	onError: (
		err: unknown,
		_item: OpportunityItem,
		context?: { previousData?: OpportunitiesResponse }
	) => {
		if ( context?.previousData ) {
			queryClient.setQueryData([ 'opportunities' ], context.previousData );
		}

		toast.error(
			err instanceof Error ?
				err.message :
				__( 'An error occurred', 'burst-statistics' )
		);
	},
	onSuccess: ({ source }: { source: 'ai' | 'sales' }) => {
		if ( 'sales' === source ) {
			queryClient.invalidateQueries({ queryKey: [ 'quickWins' ] });
		}
	}
});

/**
 * Provides Overview opportunities query data and optimistic dismiss/snooze mutations.
 */
export const useOpportunities = () => {
	const queryClient = useQueryClient();

	const query = useQuery<OpportunitiesResponse>({
		queryKey: [ 'opportunities' ],
		queryFn: getOpportunities,
		gcTime: 10000
	});

	const dismissMutation = useMutation( buildMutationConfig( queryClient, dismissOpportunity ) );
	const snoozeMutation = useMutation( buildMutationConfig( queryClient, snoozeOpportunity ) );

	// getOpportunities() normalizes every field, so only the not-yet-loaded case needs a default.
	const data = query.data ?? EMPTY_OPPORTUNITIES_RESPONSE;

	return {
		opportunities: data.opportunities,
		aiConnected: data.ai_connected,
		aiEnabled: data.ai_enabled,
		aiStale: data.ai_stale,
		generatedAt: data.generated_at,
		isInitialLoading: query.isLoading,
		isError: query.isError,
		isMutating: dismissMutation.isPending || snoozeMutation.isPending,
		dismiss: dismissMutation.mutate,
		snooze: snoozeMutation.mutate
	};
};
