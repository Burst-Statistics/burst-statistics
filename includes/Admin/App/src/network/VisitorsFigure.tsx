import { __ } from '@wordpress/i18n';

import { fullNumber } from './format';
import ChangeChip from './ChangeChip';
import type { SiteRow } from './api';

type Props = {
	site: SiteRow;
};

/**
 * A site's visitors with their change, as a grid card and a phone row show
 * them, or "No data" before the first snapshot.
 *
 * @param props      Component props.
 * @param props.site The site's row.
 */
const VisitorsFigure = ({ site }: Props ) => {
	if ( null === site.visitors ) {
		return <span className="burst-network-nodata text-xs text-text-gray-light">{__( 'No data', 'burst-statistics' )}</span>;
	}

	return (
		<>
			<span className="v text-2xl font-semibold tracking-tight tabular-nums [&:where(.burst-network-prow_*)]:text-xl">{fullNumber( site.visitors )}</span>
			<ChangeChip change={site.change} />
			<span className="l text-xs text-text-gray-light">{__( 'visitors', 'burst-statistics' )}</span>
		</>
	);
};

export default VisitorsFigure;
