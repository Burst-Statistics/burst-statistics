import Tooltip from '@/components/Common/Tooltip';
import { __ } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';

type Props = {
	blogId: number;
	pinned: boolean;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * Pin a site without opening the row or card that contains the control.
 *
 * @param props             Component props.
 * @param props.blogId       The site to pin.
 * @param props.pinned       Whether the site is pinned.
	 * @param props.onTogglePin Store the pin preference.
	 * @return The pin button and its tooltip.
 */
const SitePin = ({ blogId, pinned, onTogglePin }: Props ) => (
	<Tooltip content={pinned ?
		__( 'Unpin this site to stop keeping it at the top of the list.', 'burst-statistics' ) :
		__( 'Pin this site to keep it at the top of the list.', 'burst-statistics' )}>
		<button
			className={clsx( 'burst-network-pin -ml-1.5 grid size-6 shrink-0 place-items-center rounded-md text-text-gray-light transition-colors hover:bg-gray-100 hover:text-text-black [&:where(.burst-network-prow_*)]:m-0 [&:where(.burst-network-prow_*)]:size-11', pinned && 'is-pinned' )}
			aria-pressed={pinned}
			aria-label={pinned ? __( 'Unpin this site', 'burst-statistics' ) : __( 'Pin this site', 'burst-statistics' )}
			onClick={( event ) => {

				// The card itself opens the drawer; pinning should not.
				event.stopPropagation();
				onTogglePin( blogId, ! pinned );
			}}
		>
			<Icon name="pin" color="currentColor" className="burst-network-icon shrink-0 rotate-30" size={14} />
		</button>
	</Tooltip>
);

export default SitePin;
