import { createFileRoute, notFound } from '@tanstack/react-router';
import OverviewBlock from '@/components/Dashboard/OverviewBlock';
import TodayBlock from '@/components/Dashboard/TodayBlock';
import GoalsBlock from '@/components/Dashboard/GoalsBlock';
import LiveVisitorsBlock from '@/components/Dashboard/LiveVisitorsBlock';
import TipsTricksBlock from '@/components/Dashboard/TipsTricksBlock';
import OtherPluginsBlock from '@/components/Dashboard/OtherPluginsBlock';

import { shouldLoadRoute } from '@/utils/helper';
import { useTurnedOffFeatures } from '@/hooks/useTurnedOffFeatures';
import TurnedOffFeaturesRow from '@/components/Common/TurnedOffFeaturesRow';

export const Route = createFileRoute( '/' )({

	// Throwing notFound in beforeLoad does not render header.
	loader: ({ context }) => {
		if ( context?.menus && ! shouldLoadRoute( 'dashboard', context.menus ) ) {
			throw notFound();
		}
	},
	component: Dashboard
});

function Dashboard() {
	const turnedOff = useTurnedOffFeatures([ 'goals' ]);
	const hasGoals = ! turnedOff.includes( 'goals' );

	return (
		<>
			{/* Without goals, live visitors move out of the Overview tabs into the Goals block's place. */}
			<OverviewBlock hideLiveVisitorsTab={ ! hasGoals } />
			<TodayBlock />
			{ hasGoals ? <GoalsBlock /> : <LiveVisitorsBlock /> }
			<TipsTricksBlock />
			<OtherPluginsBlock />
			<TurnedOffFeaturesRow features={ turnedOff } />
		</>
	);
}
