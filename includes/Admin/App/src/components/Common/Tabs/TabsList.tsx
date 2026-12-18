import clsx from 'clsx';
import type { ReactElement } from 'react';
import { TabsTrigger } from './TabsTrigger';
import { useNonPersistedTabsStore } from '@/store/useTabsStore';

/**
 * Single tab item type.
 */
interface TabItem {
	id: string;
	title: string;

	/** Active colour: blue, green or orange. Without it the first tab is blue and the second green. */
	activeStyle?: string;

	/** Count shown next to the title; nothing shows when it is 0 or left out. */
	badge?: number;
}

/**
 * Props for the TabsList component.
 */
export interface TabsListProps extends React.HTMLAttributes<HTMLDivElement> {
	tabConfig: TabItem[];
	tabGroup: string;
	className?: string;
}

/**
 * Active colour of a tab: its own, else blue for the first and green for the second.
 *
 * @param tabItem - The tab.
 * @param index   - Its position.
 * @return Active style name, or undefined for the default.
 */
const getActiveStyle = ( tabItem: TabItem, index: number ): string | undefined => {
	if ( tabItem.activeStyle ) {
		return tabItem.activeStyle;
	}

	return [ 'blue', 'green' ][ index ];
};

/**
 * Count next to a tab title, when there is one.
 *
 * @param count - Count to show.
 * @return Badge, or null for 0 or none.
 */
const renderBadge = ( count: number | undefined ): ReactElement | null => {
	if ( ! count ) {
		return null;
	}

	return (
		<span className="rounded-full bg-orange-100 px-1.5 text-xs font-semibold text-orange-900">
			{count}
		</span>
	);
};

/**
 * Tab list component.
 *
 * @param {TabsListProps}   props             - Component props.
 * @param {string}          [props.className] - Additional class names.
 * @param {React.ReactNode} props.tabGroup    - The content of the tab list.
 *
 * @return {JSX.Element} The rendered tab list component.
 */
export function TabsList({
	className,
	tabConfig,
	tabGroup
}: TabsListProps ): ReactElement {
	const getActiveTab = useNonPersistedTabsStore( ( state ) =>
		state.getActiveTab
	);

	/**
	 * Get active tab with default fallback to first item in config.
	 * The store will automatically set the default if no tab is active.
	 */
	const defaultTabId = 0 < tabConfig.length ? tabConfig[0].id : undefined;
	getActiveTab( tabGroup, defaultTabId );

	return (
		<div
			className={clsx(
				'grid grid-flow-col auto-cols-fr border border-gray-300 rounded-md bg-gray-100 p-0.5 shadow-sm',
				className
			)}
		>
			{tabConfig.map( ( tabItem, index ) => {
				return (
					<TabsTrigger
						key={tabItem.id}
						group={tabGroup}
						activeStyle={getActiveStyle( tabItem, index )}
						id={tabItem.id}
					>
						<span className="inline-flex items-center justify-center gap-2">
							{tabItem.title}
							{renderBadge( tabItem.badge )}
						</span>
					</TabsTrigger>
				);
			})}
		</div>
	);
}
