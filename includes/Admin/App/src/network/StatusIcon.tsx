import clsx from 'clsx';

import Icon from '@/utils/Icon';
import type { Status } from './status';

type Props = {
	status: Status;
};

/**
 * The coloured icon in front of a site's status, the same in every view.
 *
 * @param props        Component props.
 * @param props.status The site's status.
 */
// fallow-ignore-next-line complexity -- One icon per status.
const StatusIcon = ({ status }: Props ) => (
	<span className={clsx( 'burst-network-sicon inline-grid shrink-0 place-items-center', status.key )} aria-hidden="true">
		{'healthy' === status.key && <Icon name="circle-check" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
		{'warning' === status.key && <Icon name="warning-triangle" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
		{'broken' === status.key && <Icon name="sync-error" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
		{'gray' === status.key && <Icon name="circle-dashed" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
		{'failed' === status.key && <Icon name="cloud-off" size={16} color="currentColor" className="burst-network-icon shrink-0" />}
	</span>
);

export default StatusIcon;
