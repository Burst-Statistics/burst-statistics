import { __ } from '@wordpress/i18n';
import { useState, useMemo, memo } from 'react';
import Tooltip from '@/components/Common/Tooltip';
import MetricInfo from '@/components/Common/MetricInfo';
import ClickToFilter from '@/components/Common/ClickToFilter';
import Icon from '@//utils/Icon';
import GoalStatus from './GoalStatus';
import useGoalsData from '@/hooks/useGoalsData';
import useDashboardDateRange from '@/hooks/useDashboardDateRange';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { BlockFooter } from '@/components/Blocks/BlockFooter';
import GoalsHeader from './GoalsHeader';
import GoalsBlockNotice from './GoalsBlockNotice';
import { getGoalsBlockNotice } from './getGoalsBlockNotice';
import { getGoalsBlockView, getGoalsStatsState } from './getGoalsBlockView';
import { useNavigate } from '@tanstack/react-router';
import { useGoalWizardStore } from '@/store/goals/useGoalWizardStore';
import { getGoalResumeStep } from '@/components/Goals/goalHelpers';
import { useQueries } from '@tanstack/react-query';
import getLiveGoals from '@//api/getLiveGoals';
import getGoalsData, { goalsPlaceholderData } from '@//api/getGoalsData';
import { safeDecodeURI } from '@//utils/lib';
import ButtonInput from '../Inputs/ButtonInput';

// Keep polling after a failure, so the block recovers when the server does.
const REFRESH_INTERVAL = 15000;

// Utility function to select the goal icon based on value
const selectGoalIcon = ( value ) => {
	value = parseInt( value );
	if ( 10 < value ) {
		return 'goals';
	} else if ( 0 < value ) {
		return 'goals';
	}
	return 'goals-empty';
};

// Create memoized components for the ClickToFilter usage
const TodayFilterItem = memo(
	({ filter, filterValue, label, startDate, icon, count }) => (
		<ClickToFilter
			filter={filter}
			filterValue={filterValue}
			label={label}
			startDate={startDate}
			useContainerForFilter
		>
			<div className="rounded-md flex flex-col justify-center items-center text-center flex-wrap bg-white py-4 [&.active]:shadow-greenShadow [&.active]:border-2 [&.active]:border-green">
				<Icon name={icon} size="26" />
				<h2 className="mt-1.5 font-extrabold">{count}</h2>
				<span className="flex gap-[3px] justify-center text-xs">
					<Icon name="sun" color={'yellow'} size="13" />{' '}
					{__( 'Today', 'burst-statistics' )}
				</span>
			</div>
		</ClickToFilter>
	)
);

TodayFilterItem.displayName = 'TodayFilterItem';

const TotalFilterItem = memo(
	({ filter, filterValue, label, startDate, icon, count, endDate }) => (
		<ClickToFilter
			filter={filter}
			filterValue={filterValue}
			label={label}
			startDate={startDate}
			endDate={endDate}
			useContainerForFilter
		>
			<div className="rounded-md flex flex-col justify-center items-center text-center flex-wrap bg-white py-4 [&.active]:shadow-greenShadow [&.active]:border-2 [&.active]:border-green">
				<Icon name={icon} size="26" />
				<h2 className="mt-1.5 font-extrabold">{count}</h2>
				<span className="flex gap-[3px] justify-center text-xs">
					<Icon name="calendar" size="13" /> {__( 'Total', 'burst-statistics' )}
				</span>
			</div>
		</ClickToFilter>
	)
);

TotalFilterItem.displayName = 'TotalFilterItem';

// fallow-ignore-next-line complexity
const GoalsBlock = () => {
	const [ goalId, setGoalId ] = useState( 'all' );

	// Replace useGoalsStore with useGoalsData
	const { goals, isLoading: isGoalsLoading, isError: isGoalsError } = useGoalsData();
	const navigate = useNavigate();
	const { startDate, endDate, today } = useDashboardDateRange();

	// Derive values using memoization instead of recalculating on every render
	// fallow-ignore-next-line complexity
	const { goalStart, goalEnd } = useMemo( () => {
		if ( 'all' === goalId ) {
			return { goalStart: startDate, goalEnd: endDate };
		}
		const currentGoal = goals.find( ( g ) => String( g.id ) === String( goalId ) );
		let start = currentGoal?.date_start;
		let end = currentGoal?.date_end;

		if ( 0 == start || start === undefined ) {
			start = startDate;
		}
		if ( 0 == end || end === undefined ) {
			end = endDate;
		}

		return { goalStart: start, goalEnd: end };
	}, [ goalId, goals, startDate, endDate ]);

	// Prepare query args
	const args = useMemo(
		() => ({
			goal_id: goalId,
			startDate,
			endDate
		}),
		[ goalId, startDate, endDate ]
	);

	const placeholderData = goalsPlaceholderData;

	// Only run queries if we have a valid goalId and goals exist
	const queries = useQueries({
		queries: [
			{
				queryKey: [ 'live-goals', goalId ],
				queryFn: () => {

					// Only fetch if we have a valid goalId
					if ( ! goalId ) {
						return '0';
					}
					return getLiveGoals( args );
				},
				refetchInterval: REFRESH_INTERVAL,
				placeholderData: '-',
				enabled: !! goalId && 0 < goals.length
			},
			{
				queryKey: [ 'goals', goalId ],
				queryFn: () => {

					// Only fetch if we have a valid goalId
					if ( ! goalId ) {
						return placeholderData;
					}
					return getGoalsData( args );
				},
				refetchInterval: REFRESH_INTERVAL,
				placeholderData,
				enabled: !! goalId && 0 < goals.length
			}
		]
	});

	const [ liveQuery, statsQuery ] = queries;

	const { hasStats, isStatsError } = getGoalsStatsState( statsQuery );
	const view = getGoalsBlockView({
		isGoalsListPending: isGoalsLoading,
		isGoalsListError: isGoalsError,
		goalsCount: goals.length,
		hasStats,
		isStatsError
	});
	const notice = isGoalsLoading ? null : getGoalsBlockNotice( goals, goalId );
	const isLoading = 'loading' === view || queries.some( ( query ) => query.isFetching );

	// While loading, the block keeps its layout with placeholder values, like the Today block.
	const live = liveQuery.data || '-';
	const data = hasStats ? statsQuery.data : placeholderData;

	// Safe icon selection
	const todayIcon = selectGoalIcon( live );
	const totalIcon = selectGoalIcon( data.today?.value );

	// Memoize click to filter props to prevent unnecessary recalculations
	const todayFilterProps = useMemo(
		() => ({
			filter: 'goal_id',
			filterValue: data.goalId,
			label:
				data.today?.tooltip + __( 'Goal and today', 'burst-statistics' ),
			startDate: today,
			icon: todayIcon,
			count: live
		}),
		[ data.goalId, data.today?.tooltip, today, todayIcon, live ]
	);

	const totalFilterProps = useMemo(
		() => ({
			filter: 'goal_id',
			filterValue: data.goalId,
			label:
				data.today?.tooltip +
				__( 'Goal and the start date', 'burst-statistics' ),
			startDate: goalStart,
			endDate: goalEnd,
			icon: totalIcon,
			count: data.total?.value || '-'
		}),
		[
			data.goalId,
			data.today?.tooltip,
			goalStart,
			goalEnd,
			totalIcon,
			data.total?.value
		]
	);

	return (
		<Block feedbackId="goals" className="row-span-2 @lg:col-span-6 @xl:col-span-3" data-tour="goals-block">
		<BlockHeading
			title={__( 'Goals', 'burst-statistics' )}
			controls={
				<GoalsHeader
					goalId={goalId}
					goals={goals}
					setGoalId={setGoalId}
				/>
			}
			className="border-b border-gray-200"
			isLoading={isLoading}
		/>
			<BlockContent className="px-0 py-0 relative">
				{'error' === view ? (
					<div className="text-red p-4">
						{__(
							'Error loading goals data. Please try again later.',
							'burst-statistics'
						)}
					</div>
				) : (
					<>
						<div className="relative px-2.5 py-5 md:px-6 grid w-full grid-cols-2 gap-4 bg-yellow-50">
							{/* Under the notice the tiles are covered, so keyboard and screen reader users skip them too. */}
							<div className="contents" inert={notice ? '' : undefined}>
								<TodayFilterItem {...todayFilterProps} />
								<TotalFilterItem {...totalFilterProps} />
							</div>
							{notice && <GoalsBlockNotice notice={notice} hasGoals={0 < goals.length} />}
						</div>
						{'empty' !== view && <>
						<div className="w-full">
							<Tooltip content={data.topPerformer?.tooltip}>
								<div className="w-full grid justify-items-start grid-cols-auto-1fr-auto gap-4 py-2.5 px-2.5 md:px-6 even:bg-gray-100">
									<Icon name="winner" />
									<p className="w-full mr-auto">
										{safeDecodeURI(
											data.topPerformer?.title || '-'
										)}
									</p>
									<p className="font-semibold">
										{data.topPerformer?.value || '-'}
									</p>
								</div>
							</Tooltip>
							<Tooltip
								arrow
								title={data.conversionMetric?.tooltip}
							>
								<div className="w-full grid justify-items-start grid-cols-auto-1fr-auto gap-4 py-2.5 px-2.5 md:px-6 even:bg-gray-100">
									<Icon
										name={
											data.conversionMetric?.icon ||
											'visitors'
										}
									/>
									<p className="w-full mr-auto">
										{data.conversionMetric?.title || '-'}
									</p>
									<p className="font-semibold">
										{data.conversionMetric?.value || '-'}
									</p>
								</div>
							</Tooltip>
							<Tooltip
								content={data.conversionPercentage?.tooltip}
							>
								<div className="w-full grid justify-items-start grid-cols-auto-1fr-auto gap-4 py-2.5 px-2.5 md:px-6 even:bg-gray-100">
									<Icon name="graph" />
									<p className="w-full mr-auto">
										<MetricInfo metricKey="conversion_rate" side="top">
											{data.conversionPercentage?.title ||
												'-'}
										</MetricInfo>
									</p>
									<p className="font-semibold">
										{data.conversionPercentage?.value ||
											'-'}
									</p>
								</div>
							</Tooltip>
							<Tooltip content={data.bestDevice?.tooltip}>
								<div className="w-full grid justify-items-start grid-cols-auto-1fr-auto gap-4 py-2.5 px-2.5 md:px-6 even:bg-gray-100">
									<Icon
										name={
											data.bestDevice?.icon || 'desktop'
										}
									/>
									<p className="w-full mr-auto">
										{data.bestDevice?.title || '-'}
									</p>
									<p className="font-semibold">
										{data.bestDevice?.value || '-'}
									</p>
								</div>
							</Tooltip>
						</div>
						</>}
					</>
				)}
			</BlockContent>

			{( 0 !== goals.length || 'loading' === view ) && (
				<BlockFooter>
					{burst_settings.manage_burst_statistics && <ButtonInput
						btnVariant={'tertiary'}
						onClick={() => {
							const selectedGoal = goals.find( ( g ) => String( g.id ) === String( goalId ) );
							if ( ! selectedGoal ) {
								navigate({ to: '/goals' });
								return;
							}
							useGoalWizardStore.getState().openWizard( selectedGoal.id, getGoalResumeStep( selectedGoal ) );
							navigate({ to: '/goals/$goalId', params: { goalId: String( selectedGoal.id ) } });
						}}
					>
						{__( 'View setup', 'burst-statistics' )}
					</ButtonInput>
					}
					<div className="ml-auto">
						{'stats' === view && <GoalStatus data={data} />}
					</div>
				</BlockFooter>
			)}
		</Block>
	);
};

// Export memoized component to prevent unnecessary re-renders
export default memo( GoalsBlock );
