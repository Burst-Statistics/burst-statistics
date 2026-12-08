import { __ } from '@wordpress/i18n';
import clsx from 'clsx';

import Icon from '@/utils/Icon';
import { direction, changeLabel } from './spark';

type Props = {
	change: number | null;
	small?: boolean;
	withArrow?: boolean;
};

/**
 * A change against the previous period, coloured by its direction.
 *
 * Null means there is no previous period to compare with, which reads as
 * "New" rather than as 0%.
 *
 * @param props           Component props.
 * @param props.change    The change as a ratio, or null.
 * @param props.small     Whether to use the small size.
 * @param props.withArrow Whether to show the direction as an arrow too.
 */
// fallow-ignore-next-line complexity -- Branches pick the arrow and the label; covered by spark.test.ts for direction and label.
const ChangeChip = ({ change, small = true, withArrow = false }: Props ) => {
	const dir = direction( change );

	return (
		<span className={clsx( 'burst-network-chg inline-flex items-center gap-1 text-sm font-semibold whitespace-nowrap tabular-nums [&.small]:text-xs', small && 'small', dir )}>
			{withArrow && 'up' === dir && <Icon name="arrow-up" color="currentColor" className="burst-network-icon shrink-0" size={12} />}
			{withArrow && 'down' === dir && <Icon name="arrow-down" color="currentColor" className="burst-network-icon shrink-0" size={12} />}
			{null === change ? __( 'New', 'burst-statistics' ) : changeLabel( change )}
		</span>
	);
};

export default ChangeChip;
