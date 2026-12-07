import { createInterpolateElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

type DeletedTermToastProps = {

	/** The deleted search term. */
	term: string;

	/** Restores the term and closes the toast. */
	onUndo: () => void;
};

/**
 * Toast content that confirms a deleted search term and offers to undo it.
 *
 * @param {DeletedTermToastProps} props - Component props.
 * @return {JSX.Element} The toast content.
 */
const DeletedTermToast = ({ term, onUndo }: DeletedTermToastProps ) => (
	<div className="flex items-center justify-between gap-4">
		<span className="min-w-0 break-words">
			{ createInterpolateElement(
				sprintf(

					/* translators: %s: search term placeholder, keep as is. */
					__( 'Search term %s deleted.', 'burst-statistics' ),
					'<term />'
				),
				{ term: <strong className="font-semibold">{ term }</strong> }
			) }
		</span>
		<button
			type="button"
			onClick={ onUndo }
			className="shrink-0 cursor-pointer font-semibold text-blue underline focus-visible:outline-2 focus-visible:outline-blue"
		>
			{ __( 'Undo', 'burst-statistics' ) }
		</button>
	</div>
);

export default DeletedTermToast;
