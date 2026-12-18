/**
 * QuickWins Component.
 */
import { useDate } from '@/store/useDateStore';
import { useFilters } from '@/hooks/useFilters';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { __ } from '@wordpress/i18n';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import getQuickWins from '@/api/getQuickWins';
import Icon from '@/utils/Icon';
import { useMemo } from 'react';
import { doAction } from '@/utils/api';
import { toast } from '@/utils/toast';
import { motion, AnimatePresence } from 'framer-motion';
import { formatUnixToDate } from '@/utils/formatting';
import Tooltip from '@/components/Common/Tooltip';
import OpportunityCard from '@/components/Common/OpportunityCard';
import type { OpportunityItem } from '@/utils/opportunities';

type QuickWinsKeys = 'critical' | 'opportunity' | 'recommended';

interface QuickWinItem {
	type: QuickWinsKeys;
	key: string;
	title: string;
	message: string;
	recommendation: string;
	url: string | null;
}

interface DateRange {
	date_start: number;
	date_end: number;
}

interface QuickWinsData {
	quickWins: QuickWinItem[];
	dateRange: DateRange | null;
}

const blockContentProps = {
	className: 'p-0'
};

/**
 * QuickWins component.
 *
 * @return {JSX.Element} The QuickWins component.
 */
const QuickWins = (): JSX.Element => {
	const { startDate, endDate, range } = useDate( ( state ) => state );
	const { filters } = useFilters();
	const queryClient = useQueryClient();

	const quickWinsQuery = useQuery<QuickWinsData | null>({
		queryKey: [ 'quickWins' ],
		queryFn: () => getQuickWins({ startDate, endDate, range, filters }),
		placeholderData: null,
		gcTime: 10000
	});

	const dismissMutation = useMutation({
		mutationFn: async( key: string ) => {
			const response = await doAction( 'ecommerce/quick-win/dismiss', {
				id: key
			});
			if ( ! response?.success ) {
				throw new Error(
					response?.message || 'Failed to dismiss quick win'
				);
			}
			return response;
		},
		onMutate: async( key: string ) => {
			await queryClient.cancelQueries({ queryKey: [ 'quickWins' ] });

			const previousData = queryClient.getQueryData<QuickWinsData | null>(
				[ 'quickWins' ]
			);

			if ( previousData?.quickWins ) {
				const newData = {
					...previousData,
					quickWins: previousData.quickWins.filter(
						( item ) => item.key !== key
					)
				};
				queryClient.setQueryData([ 'quickWins' ], newData );
			}

			return { previousData };
		},
		onError: ( err, key, context ) => {

			// Rollback if mutation fails or backend returned success=false
			if ( context?.previousData ) {
				queryClient.setQueryData([ 'quickWins' ], context.previousData );
			}

			toast.error(
				err instanceof Error ?
					err.message :
					__( 'An error occurred', 'burst-statistics' )
			);
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: [ 'opportunities' ] });
		}
	});

	const snoozeMutation = useMutation({
		mutationFn: async( key: string ) => {
			const response = await doAction( 'ecommerce/quick-win/snooze', {
				id: key
			});
			if ( ! response?.success ) {
				throw new Error(
					response?.message || 'Failed to snooze quick win'
				);
			}
			return response;
		},
		onMutate: async( key: string ) => {
			await queryClient.cancelQueries({ queryKey: [ 'quickWins' ] });

			const previousData = queryClient.getQueryData<QuickWinsData | null>(
				[ 'quickWins' ]
			);

			if ( previousData?.quickWins ) {
				const newData = {
					...previousData,
					quickWins: previousData.quickWins.filter(
						( item ) => item.key !== key
					)
				};
				queryClient.setQueryData([ 'quickWins' ], newData );
			}

			return { previousData };
		},
		onError: ( err, key, context ) => {

			// Rollback if mutation fails or backend returned success=false
			if ( context?.previousData ) {
				queryClient.setQueryData([ 'quickWins' ], context.previousData );
			}

			toast.error(
				err instanceof Error ?
					err.message :
					__( 'An error occurred', 'burst-statistics' )
			);
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: [ 'opportunities' ] });
		}
	});

	const quickWinsData = quickWinsQuery.data || {
		quickWins: [],
		dateRange: null
	};

	// Format date range for display.
	const dateControl = useMemo( () => {
		if ( ! quickWinsData.dateRange ) {
			return null;
		}

		const { date_start, date_end } = quickWinsData.dateRange;
		const formattedDateStart = formatUnixToDate( date_start );
		const formattedDateEnd = formatUnixToDate( date_end );

		return (
			<Tooltip
				content={__(
					'Identifying meaningful trends is a demanding process. To ensure your WordPress dashboard remains fast and responsive, we calculate these opportunities periodically. This gives you valuable insights from the past 30 days without slowing down your website.',
					'burst-statistics'
				)}
			>
				<span className="cursor-help text-sm text-text-gray flex items-center gap-2 bg-gray-100 p-2 rounded-md border border-gray-200">
					<Icon name="calendar" color="black" size={16} />
					{formattedDateStart} - {formattedDateEnd}
				</span>
			</Tooltip>
		);
	}, [ quickWinsData.dateRange ]);

	const blockHeadingProps = {
		title: __( 'Opportunities', 'burst-statistics' ),
		controls: dateControl,
		isLoading: quickWinsQuery.isFetching
	};

	const quickWinVariants = {
		hidden: { opacity: 0, y: 0 },
		visible: { opacity: 1, y: 0 },
		exit: { opacity: 0, x: 400 }
	};

	return (
		<Block feedbackId="quick_wins" className="row-span-2 overflow-hidden @xl:col-span-6">
			<BlockHeading {...blockHeadingProps} />

			<BlockContent {...blockContentProps}>
				{quickWinsQuery.isFetching ? (
					<p className="p-6 text-sm text-text-gray-light">
						{__( 'Loading…', 'burst-statistics' )}
					</p>
				) : quickWinsData.quickWins &&
				0 < quickWinsData.quickWins.length ? (

					<div className="grid grid-cols-1 gap-3 content-start overflow-y-auto overflow-x-hidden max-h-96 p-4">
						<AnimatePresence>
							{quickWinsData.quickWins.map( ( quickWin ) => {
								if ( ! quickWin.type ) {
									return null;
								}

								const opportunityItem: OpportunityItem = {
									...quickWin,
									source: 'sales'
								};

								return (
									<motion.div
										key={`${quickWin.type}_${quickWin.key}`}
										variants={quickWinVariants}
										initial="hidden"
										animate="visible"
										exit="exit"
										transition={{
											duration: 0.3,
											ease: 'easeInOut'
										}}
									>
										<OpportunityCard
											item={opportunityItem}
											defaultExpanded={true}
											showBadge={false}
											isBusy={dismissMutation.isPending || snoozeMutation.isPending}
											onDismiss={( item ) => dismissMutation.mutate( item.key )}
											onSnooze={( item ) => snoozeMutation.mutate( item.key )}
										/>
									</motion.div>
								);
							})}
						</AnimatePresence>
					</div>
				) : (
					<p className="p-6 text-sm text-text-gray-light">
						{__(
							'Crunching data. Check back later to see if there are quick wins!',
							'burst-statistics'
						)}
					</p>
				)}
			</BlockContent>
		</Block>
	);
};

export default QuickWins;
