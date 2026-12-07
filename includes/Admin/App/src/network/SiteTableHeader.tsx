import { __ } from '@wordpress/i18n';
import clsx from 'clsx';
import Icon from '@/utils/Icon';

/** The sortable columns, left to right. */
const SORT_COLUMNS = [
	{ key: 'name', label: __( 'Site', 'burst-statistics' ), align: '' },
	{ key: 'health', label: __( 'Health', 'burst-statistics' ), align: '' },
	{ key: 'visitors', label: __( 'Visitors', 'burst-statistics' ), align: 'r' },
	{ key: 'change', label: __( 'Trend', 'burst-statistics' ), align: '' }
] as const;

type Props = {
	gridCols: string;
	showPageviews: boolean;
	showSessions: boolean;
	orderBy: string;
	order: string;
	onSort: ( key: string ) => void;
};

/**
 * Keep sortable headers aligned with the same grid used by site rows.
 *
 * @param props Header geometry, selected sort and optional columns.
 * @return The table's accessible column headers.
 */
const SiteTableHeader = ({ gridCols, showPageviews, showSessions, orderBy, order, onSort }: Props ) => (
	<div className="burst-network-thead grid h-9.5 items-center gap-4 border-b border-gray-200 bg-gray-50 px-5" role="row" style={{ gridTemplateColumns: gridCols }}>
		{/* fallow-ignore-next-line complexity -- Column headers; branches only toggle optional columns. */}
		{SORT_COLUMNS.map( ( column ) => (
			<div
				key={column.key}
				className={clsx( 'burst-network-th flex min-w-0 items-center [&.r]:justify-end', column.align )}
				role="columnheader"
				aria-sort={orderBy === column.key ? ( 'ASC' === order ? 'ascending' : 'descending' ) : 'none'}
			>
				<button
					className={clsx(
						'burst-network-sortbtn -mx-1.5 inline-flex items-center gap-1 rounded px-1.5 py-1 text-xs font-semibold whitespace-nowrap text-text-gray hover:bg-gray-100 hover:text-text-black',
						orderBy === column.key && 'is-active',
						orderBy === column.key && 'ASC' === order && 'is-asc'
					)}
					onClick={() => onSort( column.key )}
				>
					{column.label}
					<Icon name="chevron-down" color="currentColor" className="burst-network-icon shrink-0" size={12} />
				</button>
			</div>
		) )}
		{showPageviews && (
			<div className="burst-network-th flex min-w-0 items-center [&.r]:justify-end r" role="columnheader">
				<button className="burst-network-sortbtn -mx-1.5 inline-flex items-center gap-1 rounded px-1.5 py-1 text-xs font-semibold whitespace-nowrap text-text-gray hover:bg-gray-100 hover:text-text-black" onClick={() => onSort( 'pageviews' )}>
					{__( 'Pageviews', 'burst-statistics' )}
					<Icon name="chevron-down" color="currentColor" className="burst-network-icon shrink-0" size={12} />
				</button>
			</div>
		)}
		{showSessions && (
			<div className="burst-network-th flex min-w-0 items-center [&.r]:justify-end r" role="columnheader">
				<button className="burst-network-sortbtn -mx-1.5 inline-flex items-center gap-1 rounded px-1.5 py-1 text-xs font-semibold whitespace-nowrap text-text-gray hover:bg-gray-100 hover:text-text-black" onClick={() => onSort( 'sessions' )}>
					{__( 'Sessions', 'burst-statistics' )}
					<Icon name="chevron-down" color="currentColor" className="burst-network-icon shrink-0" size={12} />
				</button>
			</div>
		)}
		<div className="burst-network-th flex min-w-0 items-center [&.r]:justify-end" role="columnheader">
			<span className="screen-reader-text">{__( 'Actions', 'burst-statistics' )}</span>
		</div>
	</div>
);

export default SiteTableHeader;
