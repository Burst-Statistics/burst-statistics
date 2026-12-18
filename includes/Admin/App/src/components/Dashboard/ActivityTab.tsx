import { __ } from '@wordpress/i18n';
import Tasks, { useVisibleTasksCount } from './Tasks';
import OpportunitiesTaskElement from './OpportunitiesTaskElement';
import { useOpportunities } from '@/hooks/useOpportunities';

/**
 * The Activity tab of the Overview: the tasks, with on top the task that points to the Opportunities tab.
 *
 * @return Activity tab content.
 */
const ActivityTab = (): React.ReactElement => {
	const { opportunities } = useOpportunities();

	// The task that points to the Opportunities tab counts as a task.
	const visibleTasksCount = useVisibleTasksCount() + ( 0 < opportunities.length ? 1 : 0 );

	return (
		<div className="grid grid-cols-1 gap-3" data-testid="overview-tasks">
			<div className="flex items-center gap-2">
				<h3 className="text-sm font-semibold text-text-black">
					{__( 'Tasks', 'burst-statistics' )}
				</h3>
				<span className="inline-flex min-w-5 items-center justify-center rounded-full bg-white px-2 py-0.5 text-xs font-medium text-text-gray shadow-xs">
					{visibleTasksCount}
				</span>
			</div>

			<div className="grid grid-cols-1 gap-1">
				<OpportunitiesTaskElement />
				<Tasks />
			</div>
		</div>
	);
};

export default ActivityTab;
