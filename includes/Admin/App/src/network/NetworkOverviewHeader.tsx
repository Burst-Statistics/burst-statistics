import { sprintf, _n } from '@wordpress/i18n';
import RangeSelect from './RangeSelect';


type Props = {
	networkName: string;
	siteCount: number;
	title: string;
	subtitle: string;
	ranges: string[];
	rangeKey: string;
	onRangeChange: ( range: string ) => void;
};

/**
 * Present the network heading and range selection independently of list state.
 *
 * @param props Heading copy, network identity and selected range.
 * @return The page header.
 */
const NetworkOverviewHeader = ({ networkName, siteCount, title, subtitle, ranges, rangeKey, onRangeChange }: Props ) => (
	<div className="burst-network-head flex flex-wrap items-end justify-between gap-6">
		<div>
			<div className="burst-network-eyebrow mb-1.5 text-sm font-medium text-text-gray">
				{sprintf(

					/* translators: %1$s: network name. %2$d: number of sites. */
					_n( '%1$s, %2$d site', '%1$s, %2$d sites', siteCount, 'burst-statistics' ),
					networkName,
					siteCount
				)}
			</div>
			<h1 className="burst-network-title text-3xl! leading-tight! font-semibold! tracking-tight! text-balance network-phone:text-2xl!">{title}</h1>
			<p className="burst-network-sub mt-2! flex flex-wrap items-center gap-x-3 gap-y-1 text-sm! text-text-gray!"><span>{subtitle}</span></p>
		</div>

		<RangeSelect
			ranges={ranges}
			value={rangeKey}
			onChange={onRangeChange}
		/>
	</div>
);

export default NetworkOverviewHeader;
