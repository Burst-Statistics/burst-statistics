import { __, sprintf } from '@wordpress/i18n';
import type { MouseEvent } from 'react';
import Icon from '@/utils/Icon';
import Tooltip from '@/components/Common/Tooltip';
import { useDeleteSearchTerm } from './useDeleteSearchTerm';

type DeleteTermButtonProps = {

	/** The search term of the row. */
	term: string;
};

/**
 * Keep keyboard users in the table: move focus to the delete button that takes
 * the place of the removed one.
 *
 * @param {HTMLButtonElement} button - The button of the row that is removed.
 */
const focusNextDeleteButton = ( button: HTMLButtonElement ): void => {

	// Searched in the document: the table is rebuilt when its page becomes empty.
	const findButtons = () => Array.from( document.querySelectorAll<HTMLButtonElement>( '.burst-row-action' ) );
	const index = findButtons().indexOf( button );

	requestAnimationFrame( () => {
		const buttons = findButtons().filter( ( candidate ) => candidate !== button );
		buttons[ Math.min( index, buttons.length - 1 ) ]?.focus();
	});
};

/**
 * Delete button at the end of a search-term row. It shows on row hover and
 * keyboard focus, and always on touch screens; see react-data-table.css.
 *
 * @param {DeleteTermButtonProps} props - Component props.
 * @return {JSX.Element} The button.
 */
const DeleteTermButton = ({ term }: DeleteTermButtonProps ) => {
	const deleteTerm = useDeleteSearchTerm();

	const handleClick = ( event: MouseEvent<HTMLButtonElement> ) => {

		// A click from the keyboard has no click count.
		if ( 0 === event.detail ) {
			focusNextDeleteButton( event.currentTarget );
		}
		deleteTerm( term );
	};

	return (
		<Tooltip content={ __( 'Delete search term', 'burst-statistics' ) }>
			<button
				type="button"
				onClick={ handleClick }

				/* translators: %s: search term. */
				aria-label={ sprintf( __( 'Delete search term %s', 'burst-statistics' ), term ) }
				className="burst-row-action flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-text-gray-light hover:bg-red-50 hover:text-red focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red focus-visible:ring-offset-2"
			>
				<Icon name="trash" size={ 15 } className="text-current" />
			</button>
		</Tooltip>
	);
};

export default DeleteTermButton;
