import { __ } from '@wordpress/i18n';
import DeleteTermButton from './DeleteTermButton';

/**
 * Last column of the expanded search-terms table: the delete button. It is an
 * action rather than data, so it is not part of the selectable columns or the CSV.
 */
export const deleteTermColumn = {
	id: 'delete_term',
	name: <span className="sr-only">{ __( 'Delete', 'burst-statistics' ) }</span>,
	width: '64px',
	right: true,
	allowOverflow: true,
	cell: ( row: { term: string }) => <DeleteTermButton term={ row.term } />
};
