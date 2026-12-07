import { __ } from '@wordpress/i18n';
import { getButtonClasses } from '@/components/Inputs/buttonUtils';
import { getEmptySiteListCopy } from './networkOverviewViewModel';


type Props = {
	isLoading: boolean;
	isError: boolean;
	hasSites: boolean;
	search: string;
	view: string;
	onReset: () => void;
};

/**
 * Explain loading, errors and empty list results without changing the query itself.
 *
 * @param props The current request outcome and reset action.
 * @return Request feedback, or nothing while rows are displayed.
 */
const SiteListFeedback = ({ isLoading, isError, hasSites, search, view, onReset }: Props ) => {
	const className = 'burst-network-empty flex flex-col items-center gap-2 px-6 py-12 text-center text-text-gray [&>h3]:text-base [&>h3]:font-semibold [&>h3]:text-text-black';
	if ( isLoading ) {
		return <div className={className}><p>{__( 'Loading sites…', 'burst-statistics' )}</p></div>;
	}
	if ( isError ) {
		return <div className={className}><h3>{__( 'The list could not be loaded', 'burst-statistics' )}</h3><p>{__( 'The request for this network’s sites failed.', 'burst-statistics' )}</p></div>;
	}
	if ( hasSites ) {
		return null;
	}
	const { title, description } = getEmptySiteListCopy( search, view );
	return (
		<div className={className}>
			<h3>{title}</h3>
			<p>{description}</p>
			<button className={getButtonClasses({ btnVariant: 'tertiary', size: 'sm', className: 'burst-network-btn mt-2 inline-flex items-center gap-2' })} onClick={onReset}>{__( 'Show all sites', 'burst-statistics' )}</button>
		</div>
	);
};

export default SiteListFeedback;
