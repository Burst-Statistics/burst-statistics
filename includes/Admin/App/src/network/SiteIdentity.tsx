import LicenseNotice from './LicenseNotice';
import SitePin from './SitePin';
import type { SiteRow } from './api';

type Props = {
	site: SiteRow;
	pinned: boolean;
	onOpen: ( blogId: number ) => void;
	onTogglePin: ( blogId: number, pinned: boolean ) => void;
};

/**
 * A site's initial, name and domain, with its pin button: the top of a grid
 * card and of a phone row.
 *
 * @param props             Component props.
 * @param props.site        The site's row.
 * @param props.pinned      Whether this user pinned the site.
 * @param props.onOpen      Open this site's drawer by mouse or keyboard.
 * @param props.onTogglePin Pin or unpin the site.
 */
const SiteIdentity = ({ site, pinned, onOpen, onTogglePin }: Props ) => (
	<>
		<span className="burst-network-fav grid size-7 shrink-0 place-items-center rounded-lg text-sm font-semibold ring-1 ring-gray-200 ring-inset network-compact:size-5.5 network-compact:text-xs [&:where(.burst-network-dhead_*)]:size-9 [&:where(.burst-network-dhead_*)]:text-base" aria-hidden="true">{site.name.charAt( 0 )}</span>
		<div className="burst-network-site-txt flex min-w-0 flex-col network-compact:flex-row network-compact:flex-wrap network-compact:items-baseline network-compact:gap-x-2 [&:where(.burst-network-prow-top_*)]:flex-auto [&:where(.burst-network-gcard-top_*)]:flex-auto">
			<button type="button" className="burst-network-site-name max-w-full truncate text-left text-sm font-semibold text-text-black hover:underline hover:underline-offset-2" onClick={( event ) => {
				event.stopPropagation();
				onOpen( site.blog_id );
			}}>{site.name}</button>
			<span className="burst-network-domain truncate text-xs text-text-gray-light">{site.domain}</span>
			{site.is_active && <LicenseNotice status={site.health.license} dashboardUrl={site.dashboard_url} />}
		</div>
		<SitePin blogId={site.blog_id} pinned={pinned} onTogglePin={onTogglePin} />
	</>
);

export default SiteIdentity;
