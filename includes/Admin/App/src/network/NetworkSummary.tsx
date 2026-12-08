import clsx from 'clsx';
import Totals from './Totals';
import Insights from './Insights';
import FirstRun from './FirstRun';
import type { Summary } from './api';


type Props = {
	summary?: Summary;
	isFirstRun: boolean;
	attention: number;
	rangeLabel: string;
	onOpen: ( blogId: number, focus?: string ) => void;
};

/**
 * Render the first-run guidance or network metrics without owning data fetching.
 *
 * @param props Network summary and navigation callbacks.
 * @return Summary panels, or nothing before data is available.
 */
const NetworkSummary = ({ summary, isFirstRun, attention, rangeLabel, onOpen }: Props ) => {
	if ( ! summary ) {
		return null;
	}
	if ( isFirstRun ) {
		return <FirstRun attention={attention} />;
	}
	const insights = summary.insights;
	return (
		<div className={clsx( 'burst-network-top grid grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)] gap-5 network-tablet:grid-cols-1 network-phone:grid-cols-1', 0 === insights.length && 'grid-cols-1!' )}>
			<Totals summary={summary} rangeLabel={rangeLabel} />
			<Insights insights={insights} onOpen={onOpen} />
		</div>
	);
};

export default NetworkSummary;
