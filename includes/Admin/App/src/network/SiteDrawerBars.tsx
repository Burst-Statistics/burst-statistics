import { __ } from '@wordpress/i18n';
import { fullNumber } from './format';

/**
 * A ranked list with proportional bars.
 *
 * @param props       Component props.
 * @param props.title The list's heading.
 * @param props.unit  What the numbers count.
 * @param props.rows  The rows, largest first.
 */
const SiteDrawerBars = ({ title, unit, rows }: { title: string; unit: string; rows: { label: string; n: number }[] }) => {
	const top = Math.max( 1, ...rows.map( ( row ) => row.n ) );

	return (
		<div>
			<div className="burst-network-dsec-h mb-3 flex items-baseline justify-between gap-3 [&>.s]:text-xs [&>.s]:text-text-gray-light"><h3 className="burst-network-h2 text-base! font-semibold! text-text-black">{title}</h3><span className="s">{unit}</span></div>
			{0 === rows.length ? (
				<p className="burst-network-check-txt mt-1! text-sm! leading-normal! text-text-gray!">{__( 'Nothing recorded in this period.', 'burst-statistics' )}</p>
			) : (
				<div className="burst-network-bars flex flex-col gap-1">
					{rows.map( ( row ) => (
						<div key={row.label} className="burst-network-bar relative flex justify-between gap-2 overflow-hidden rounded-md px-2 py-1.5 text-sm [&>i]:absolute [&>i]:inset-y-0 [&>i]:left-0 [&>i]:rounded-md [&>i]:bg-gray-100 [&>span]:relative [&>span]:min-w-0 [&>span]:truncate [&>.n]:shrink-0 [&>.n]:text-text-gray [&>.n]:tabular-nums">
							<i style={{ width: `${Math.round( ( row.n / top ) * 100 )}%` }} />
							<span>{'' === row.label ? __( 'Direct', 'burst-statistics' ) : row.label}</span>
							<span className="n">{fullNumber( row.n )}</span>
						</div>
					) )}
				</div>
			)}
		</div>
	);
};


export default SiteDrawerBars;
