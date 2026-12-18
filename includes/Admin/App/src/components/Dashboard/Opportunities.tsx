import { __ } from '@wordpress/i18n';
import { AnimatePresence, motion, Variants } from 'framer-motion';
import OpportunityCard from '@/components/Common/OpportunityCard';
import AiOpportunitiesCta from '@/components/Dashboard/AiOpportunitiesCta';
import { useOpportunities } from '@/hooks/useOpportunities';
import { getOpportunityItemKey, type OpportunityItem } from '@/utils/opportunities';
import { listSlideAnimation } from './listAnimations';

interface OpportunitiesBodyProps {
	opportunities: OpportunityItem[];
	aiConnected: boolean;
	aiEnabled: boolean;
	aiStale: boolean;
	generatedAt: number;
	isInitialLoading: boolean;
	isError: boolean;
	isMutating: boolean;
	onDismiss: ( item: OpportunityItem ) => void;
	onSnooze: ( item: OpportunityItem ) => void;
}

/**
 * The message shown when there are no cards while AI suggestions are switched on.
 *
 * @param hasAiRun  - Whether a weekly run ever stored suggestions.
 * @param isAiStale - Whether the last stored suggestions are too old to show.
 * @return Empty state text.
 */
const getAiEmptyMessage = ( hasAiRun: boolean, isAiStale: boolean ): string => {
	if ( isAiStale ) {
		return __( 'No new AI suggestions in the last two weeks.', 'burst-statistics' );
	}

	return hasAiRun ?
		__( 'No opportunities found for the last 30 days.', 'burst-statistics' ) :
		__( 'Your first AI suggestions will appear here within a week.', 'burst-statistics' );
};

const renderOpportunityCards = (
	opportunities: OpportunityItem[],
	isAiActive: boolean,
	emptyMessage: string,
	isMutating: boolean,
	onDismiss: ( item: OpportunityItem ) => void,
	onSnooze: ( item: OpportunityItem ) => void
) => {
	if ( 0 === opportunities.length ) {
		if ( ! isAiActive ) {
			return null;
		}

		return (
			<div className="rounded-md border border-gray-200 bg-white px-3.5 py-3 text-sm text-text-gray">
				{emptyMessage}
			</div>
		);
	}

	return (
		<AnimatePresence mode="popLayout">
			{opportunities.map( ( item, index ) => (
				<motion.div
					layout
					key={getOpportunityItemKey( item )}
					variants={listSlideAnimation( index ) as Variants}
					initial="initial"
					animate="animate"
					exit="exit"
				>
					<OpportunityCard
						item={item}
						defaultExpanded={0 === index}
						showBadge={true}
						isBusy={isMutating}
						onDismiss={onDismiss}
						onSnooze={onSnooze}
					/>
				</motion.div>
			) )}
		</AnimatePresence>
	);
};

const renderOpportunitiesBody = ({
	opportunities,
	aiConnected,
	aiEnabled,
	aiStale,
	generatedAt,
	isInitialLoading,
	isError,
	isMutating,
	onDismiss,
	onSnooze
}: OpportunitiesBodyProps ) => {
	const isAiActive = aiConnected && aiEnabled;

	if ( isInitialLoading ) {
		return <div className="h-14 animate-pulse rounded-md border border-gray-200 bg-white" />;
	}

	if ( isError ) {
		return (
			<div className="rounded-md border border-gray-200 bg-white px-3.5 py-3 text-sm text-text-gray">
				{__( 'Could not load opportunities right now.', 'burst-statistics' )}
			</div>
		);
	}

	return (
		<div className="grid grid-cols-1 gap-3">
			{renderOpportunityCards( opportunities, isAiActive, getAiEmptyMessage( 0 < generatedAt, aiStale ), isMutating, onDismiss, onSnooze )}

			{! isAiActive && <AiOpportunitiesCta isProviderConnected={aiConnected} />}
		</div>
	);
};

/**
 * Displays Overview improvement opportunities from Sales and AI analysis, plus the AI setup CTA until AI suggestions are switched on.
 */
const Opportunities = (): React.ReactElement => {
	const {
		opportunities,
		aiConnected,
		aiEnabled,
		aiStale,
		generatedAt,
		isInitialLoading,
		isError,
		isMutating,
		dismiss,
		snooze
	} = useOpportunities();

	return (
		<div className="grid grid-cols-1 gap-3" data-testid="overview-opportunities">
			<div className="flex flex-wrap items-center justify-between gap-2">
				<div className="flex items-center gap-2">
					<h3 className="text-sm font-semibold text-text-black">
						{__( 'Improvement suggestions', 'burst-statistics' )}
					</h3>
					<span className="inline-flex min-w-5 items-center justify-center rounded-full bg-white px-2 py-0.5 text-xs font-medium text-text-gray shadow-xs">
						{opportunities.length}
					</span>
				</div>

				<span className="text-xs text-text-gray">
					{__( 'Based on the last 30 days', 'burst-statistics' )}
				</span>
			</div>

			{renderOpportunitiesBody({
				opportunities,
				aiConnected,
				aiEnabled,
				aiStale,
				generatedAt,
				isInitialLoading,
				isError,
				isMutating,
				onDismiss: dismiss,
				onSnooze: snooze
			})}
		</div>
	);
};

export default Opportunities;
