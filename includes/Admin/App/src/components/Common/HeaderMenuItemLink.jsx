import { Link, useSearch } from '@tanstack/react-router';
import { __ } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import ProBadge from '@/components/Common/ProBadge';
import { FILTER_KEYS, TRAILING_PARAM_KEY } from '@/config/filterConfig';
import { useFiltersStore } from '@/store/useFiltersStore';
import useShareableLinkStore from '@/store/useShareableLinkStore';
import Icon from '@/utils/Icon';
import { isFilterEnabledRoute } from '@/utils/routeUtils';

/**
 * Generates the URL for a given menu item.
 *
 * @param {Object} menuItem              - The menu item object.
 * @param {string} menuItem.id           - The ID of the menu item.
 * @param {string} menuItem.title        - The title of the menu item.
 * @param {string} [menuItem.icon]       - Optional Icon component name for the header label.
 * @param {Array}  [menuItem.menu_items] - Optional array of sub-menu items.
 *
 * @return {string} The generated URL for the menu item.
 */
function getMenuItemUrl( menuItem ) {

	// If it's the dashboard, return root path.
	if ( 'dashboard' === menuItem.id ) {
		return '/';
	}

	// if menu item has sub-items, append first sub-item's ID to the URL.
	if ( menuItem.menu_items && 0 < menuItem.menu_items.length ) {
		return `/${menuItem.id}/$settingsId/`;
	}

	// Default case: just use the menu item's ID.
	return `/${menuItem.id}/`;
}

/**
 * The nearest ancestor of the link that overflows horizontally, below body.
 *
 * @param {HTMLElement} link The tab link.
 * @return {HTMLElement|null} The tab bar, or null when nothing overflows (wide screens).
 */
function findOverflowingTabBar( link ) {
	for ( let el = link.parentElement; el && document.body !== el; el = el.parentElement ) {
		if ( el.scrollWidth > el.clientWidth ) {
			return el;
		}
	}
	return null;
}

/**
 * Scroll the horizontal tab bar so the link sits in its centre, without moving the page.
 *
 * Element.scrollIntoView() also scrolls the window to the link, which threw a settings page
 * that had just jumped to a group (e.g. ?group=anonymous_usage_data) back to the top.
 *
 * @param {HTMLElement} link The tab link.
 * @return {void} Side effect: scrolls the nearest horizontally overflowing ancestor of the link.
 */
function centerInTabBar( link ) {
	const bar = findOverflowingTabBar( link );

	// Nothing overflows: the tab is already in view.
	if ( ! bar ) {
		return;
	}

	const barRect = bar.getBoundingClientRect();
	const linkRect = link.getBoundingClientRect();
	bar.scrollTo({
		left: bar.scrollLeft + ( linkRect.left - barRect.left ) - ( ( bar.clientWidth - linkRect.width ) / 2 ),
		behavior: 'smooth'
	});
}

/**
 * Single top-level nav link with optional icon from menu config.
 *
 * @param {Object}   props
 * @param {Object}   props.menuItem
 * @param {string}   props.menuItem.id
 * @param {string}   props.menuItem.title
 * @param {string}   [props.menuItem.icon]       - Registered `Icon` name when set in menu config.
 * @param {boolean}  props.isTrial
 * @param {string}   props.linkClassName
 * @param {string}   props.activeClassName
 * @param {string}   [props.variant='horizontal'] - Rendering context: 'horizontal' or 'drawer'.
 * @param {Function} [props.onNavigate]           - Called after navigation; use to close the drawer.
 * @return {JSX.Element} Menu link.
 */
const MenuItemLink = ({ menuItem, linkClassName, activeClassName, isTrial, variant = 'horizontal', onNavigate }) => {
	const linkRef = useRef( null );
	const [ isActiveState, setIsActiveState ] = useState( false );
	const isActiveRef = useRef( false );
	const searchParams = useSearch({ strict: false });

	// Get saved filters from Zustand store (persisted across routes).
	const savedFilters = useFiltersStore( ( state ) => state.savedFilters );

	// Get the target URL for this menu item.
	const targetUrl = getMenuItemUrl( menuItem );

	// Check if target route is filter-enabled.
	const isTargetFilterEnabled = isFilterEnabledRoute( targetUrl );

	// Build search params to preserve when navigating to filter-enabled routes.
	const isShareableLinkViewer = useShareableLinkStore( ( state ) => state.isShareableLinkViewer );

	// fallow-ignore-next-line complexity
	const preservedSearch = useMemo( () => {
		const filterParams = {};

		// Always preserve the share token for shared viewers.
		if ( isShareableLinkViewer && searchParams.burst_share_token ) {
			filterParams.burst_share_token = searchParams.burst_share_token;
		}

		if ( ! isTargetFilterEnabled ) {

			// Even on non-filter routes, return the share token if present.
			return 0 < Object.keys( filterParams ).length ? filterParams : undefined;
		}

		// Extract filter params from current URL search.
		FILTER_KEYS.forEach( ( key ) => {
			if ( searchParams[key] && '' !== searchParams[key]) {
				filterParams[key] = searchParams[key];
			}
		});

		// If no filters in URL, fall back to saved filters from Zustand store.
		// This handles navigation from non-filter routes (like /settings/*) back to filter routes.
		const hasAnyFilterParams = FILTER_KEYS.some( ( key ) => filterParams[key]);
		if ( ! hasAnyFilterParams && savedFilters ) {
			FILTER_KEYS.forEach( ( key ) => {
				if ( savedFilters[key] && '' !== savedFilters[key]) {
					filterParams[key] = savedFilters[key];
				}
			});
		}

		// Only return params if we have anything to preserve.
		if ( 0 === Object.keys( filterParams ).length ) {
			return undefined;
		}

		// Add trailing param for URL parsing safety.
		filterParams[TRAILING_PARAM_KEY] = '';

		return filterParams;
	}, [ searchParams, isTargetFilterEnabled, savedFilters, isShareableLinkViewer ]);

	// TanStack Link exposes `isActive` inside render props, so we mirror it to state.
	// Ref holds the latest value during render; syncing to state lets effects run after
	// activation for mobile horizontal scroll-into-view without fighting the router.
	useEffect( () => {
		if ( isActiveRef.current !== isActiveState ) {
			setIsActiveState( isActiveRef.current );
		}
	}, [ isActiveState ]);

	// Scroll active menu item into view after activation (horizontal tab bar only).
	useEffect( () => {
		if ( 'horizontal' !== variant ) {
			return;
		}
		if ( isActiveState && linkRef.current ) {
			const el = linkRef.current;
			const t = setTimeout( () => {
				centerInTabBar( el );
			}, 1500 );
			return () => clearTimeout( t );
		}
	}, [ isActiveState, variant ]); // eslint-disable-line react-hooks/exhaustive-deps

	return (
		<Link
			data-tour={`nav-tab-${menuItem.id}`}
			from="/"
			ref={linkRef}
			onClick={( event ) => {
				if ( 'horizontal' === variant ) {
					const link = event.currentTarget;
					centerInTabBar( link );
				}
				onNavigate?.();
			}}
			to={targetUrl}
			params={{
				settingsId: menuItem.menu_items?.[0]?.id
			}}
			search={preservedSearch}
			className={linkClassName}
			activeOptions={{
				exact: false,
				includeHash: false,
				includeSearch: true,
				explicitUndefined: false
			}}
			activeProps={{
				className: activeClassName
			}}
		>
			{({ isActive }) => {

				// Update ref during render (safe - does not trigger a state update directly).
				// eslint-disable-next-line react-compiler/react-compiler -- Ref is the supported way to mirror render-prop state for effects.
				isActiveRef.current = isActive;

				return <MenuItemLabel menuItem={menuItem} isTrial={isTrial} />;
			}}
		</Link>
	);
};

export const MenuItemLabel = ({ menuItem, isTrial }) => (
	<span className="inline-flex items-center gap-1.5 align-top text-base tracking-wide">
		{menuItem.icon && '' !== menuItem.icon && (
			<span aria-hidden="true" className="inline-flex shrink-0">
				<Icon name={menuItem.icon} size={14} color="gray" strokeWidth={2.5} />
			</span>
		)}
		<span>{menuItem.title}</span>
		{menuItem.pro && (
			<ProBadge
				type={isTrial ? 'icon' : 'badge'}
				label={__( 'Pro', 'burst-statistics' )}
				id={menuItem.id}
				hasLink={false}
			/>
		)}
	</span>
);

MenuItemLabel.displayName = 'MenuItemLabel';

MenuItemLink.displayName = 'MenuItemLink';

export default MenuItemLink;
