import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { useNonPersistedTabsStore } from '@/store/useTabsStore';
import { useOpportunities } from '@/hooks/useOpportunities';
import { getOpportunitySource } from '@/utils/opportunities';

/**
 * The sentence of the task: how many suggestions there are, and how many of them come from AI.
 *
 * @param total   - Number of visible suggestions.
 * @param aiCount - Number of those from AI.
 * @return Task message.
 */
const getMessage = ( total: number, aiCount: number ): string => {
	if ( 0 === aiCount ) {
		return sprintf(

			// translators: %d: number of improvement suggestions.
			_n( '%d improvement suggestion for your site.', '%d improvement suggestions for your site.', total, 'burst-statistics' ),
			total
		);
	}

	const suggestions = sprintf(

		// translators: %d: number of improvement suggestions.
		_n( '%d improvement suggestion for your site', '%d improvement suggestions for your site', total, 'burst-statistics' ),
		total
	);

	return sprintf(

		// translators: 1: "5 improvement suggestions for your site", 2: number of them from AI.
		_n( '%1$s, %2$d of them from AI.', '%1$s, %2$d of them from AI.', aiCount, 'burst-statistics' ),
		suggestions,
		aiCount
	);
};

/**
 * Activity task that points to the Opportunities tab while it holds suggestions, like the live visitors task.
 */
const OpportunitiesTaskElement = (): React.ReactElement | null => {
	const { opportunities } = useOpportunities();
	const setActiveTab = useNonPersistedTabsStore( ( state ) => state.setActiveTab );

	if ( 0 === opportunities.length ) {
		return null;
	}

	const aiCount = opportunities.filter( ( item ) => 'ai' === getOpportunitySource( item ) ).length;

	return (
		<div className="flex items-center justify-center gap-1 pb-2.5" data-testid="opportunities-task">
			<div className="mr-2 rounded-full border border-gray-100 bg-white p-1.5 shadow-sm">
				<Icon
					name="bulb"
					className="text-yellow"
					color=""
					size={16}
					strokeWidth={1.5}
				/>
			</div>

			<p className="flex-1 text-base text-text-black">{getMessage( opportunities.length, aiCount )}</p>

			<button
				type="button"
				className="cursor-pointer text-blue underline"
				onClick={() => setActiveTab( 'dashboard-overview', 'opportunities' )}
			>
				{__( 'View', 'burst-statistics' )}
			</button>
		</div>
	);
};

export default OpportunitiesTaskElement;
