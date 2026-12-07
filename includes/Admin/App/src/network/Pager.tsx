import { __ } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';

type Props = {
	page: number;
	pageCount: number;
	onChange: ( page: number ) => void;
};

/**
 * The pages worth a button: the first and last, and the neighbours of the
 * current one, with a gap wherever pages are skipped.
 *
 * @param page      The current page, from zero.
 * @param pageCount How many pages there are.
 */
const pagesToShow = ( page: number, pageCount: number ): Array<number | 'gap'> => {
	const wanted = [ ...new Set([ 0, pageCount - 1, page - 1, page, page + 1 ]) ]
		.filter( ( p ) => 0 <= p && p < pageCount )
		.sort( ( a, b ) => a - b );

	return wanted.reduce<Array<number | 'gap'>>( ( list, p, index ) => {
		if ( 0 < index && 1 < p - wanted[index - 1]) {
			list.push( 'gap' );
		}
		list.push( p );
		return list;
	}, []);
};

/**
 * The list's page buttons.
 *
 * @param props           Component props.
 * @param props.page      The current page, from zero.
 * @param props.pageCount How many pages there are.
 * @param props.onChange  Called with the page to show.
 */
const Pager = ({ page, pageCount, onChange }: Props ) => (
	<nav className="burst-network-pager flex items-center gap-0.5" aria-label={__( 'Pages', 'burst-statistics' )}>
		<button disabled={0 === page} onClick={() => onChange( page - 1 )} aria-label={__( 'Previous page', 'burst-statistics' )}>
			<Icon name="chevron-left" color="currentColor" className="burst-network-icon shrink-0" size={14} />
		</button>
		{pagesToShow( page, pageCount ).map( ( entry, index ) => 'gap' === entry ? (
			<span key={`gap-${index}`} className="gap">…</span>
		) : (
			<button
				key={entry}
				className={clsx( entry === page && 'is-active' )}
				aria-current={entry === page ? 'page' : undefined}
				onClick={() => onChange( entry )}
			>
				{entry + 1}
			</button>
		) )}
		<button disabled={page >= pageCount - 1} onClick={() => onChange( page + 1 )} aria-label={__( 'Next page', 'burst-statistics' )}>
			<Icon name="chevron-right" color="currentColor" className="burst-network-icon shrink-0" size={14} />
		</button>
	</nav>
);

export default Pager;
