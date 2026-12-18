import clsx from 'clsx';
import { useEffect } from 'react';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { BlockFooter } from '@/components/Blocks/BlockFooter';
import { __ } from '@wordpress/i18n';
import ActivityTab from './ActivityTab';
import Opportunities from './Opportunities';
import { useOpportunities } from '@/hooks/useOpportunities';
import ButtonInput from '@/components/Inputs/ButtonInput';
import { useNonPersistedTabsStore } from '@/store/useTabsStore';
import LiveTraffic from '@/components/Dashboard/LiveTraffic';
import { TabsContent, TabsList } from '@/components/Common/Tabs';

const TAB_BACKGROUNDS = {
	opportunities: 'bg-orange-50',
	'live-visitors': 'bg-green-50'
};

/**
 * Background colour of the Overview content for the visible tab.
 *
 * Blue is the default, so the first paint (before the active tab is set) is not green.
 *
 * @param {string|undefined} tab The visible tab id.
 * @return {string} Tailwind background class.
 */
const getTabBackground = ( tab ) => TAB_BACKGROUNDS[ tab ] ?? 'bg-blue-50';

/**
 * The Overview tabs: Activity, Opportunities with its count, and Live visitors unless they have their own block.
 *
 * @param {boolean} hideLiveVisitorsTab Leave out the live visitors tab.
 * @param {number}  opportunitiesCount  Number of visible suggestions.
 * @return {Array<Object>} Tab config for TabsList.
 */
const getTabConfig = ( hideLiveVisitorsTab, opportunitiesCount ) => {
	const tabs = [
		{ id: 'activity', title: __( 'Activity', 'burst-statistics' ), activeStyle: 'blue' },
		{ id: 'opportunities', title: __( 'Opportunities', 'burst-statistics' ), activeStyle: 'orange', badge: opportunitiesCount }
	];

	if ( ! hideLiveVisitorsTab ) {
		tabs.push({ id: 'live-visitors', title: __( 'Live visitors', 'burst-statistics' ), activeStyle: 'green' });
	}

	return tabs;
};

// Fixed height for every tab, so the block never grows with its content: long lists scroll inside it.
const SCROLL_PANEL = 'burst-scroll px-2.5 md:px-6 h-[305px] overflow-y-auto rounded-none';

const TAB_PANELS = {
	activity: {
		className: 'py-6',
		render: () => <ActivityTab />
	},
	opportunities: {
		className: 'py-6',
		render: () => <Opportunities />
	},
	'live-visitors': {
		className: 'py-8',
		render: () => <LiveTraffic />
	}
};

/**
 * The content of the visible Overview tab.
 *
 * @param {string|undefined} tab      The visible tab id.
 * @param {string}           tabGroup The tab group id.
 * @return {React.ReactElement|null} Tab panel, or null before a tab is set.
 */
const renderTabPanel = ( tab, tabGroup ) => {
	const panel = TAB_PANELS[ tab ];
	if ( ! panel ) {
		return null;
	}

	return (
		<TabsContent className={clsx( SCROLL_PANEL, panel.className )} group={tabGroup} id={tab}>
			{panel.render()}
		</TabsContent>
	);
};

/**
 * OverviewBlock component to display tasks overview
 *
 * @param {Object}  props                     - Component props.
 * @param {boolean} [props.hideLiveVisitorsTab=false] - Leave out the live visitors tab, when they get their own block.
 * @return { React.ReactElement } OverviewBlock component
 */
const OverviewBlock = ({ hideLiveVisitorsTab = false }) => {
	const tabGroup = 'dashboard-overview';
	const activeTab = useNonPersistedTabsStore( ( state ) =>
		state.getActiveTab( 'dashboard-overview' )
	);
	const setActiveTab = useNonPersistedTabsStore(
		( state ) => state.setActiveTab
	);
	const { opportunities } = useOpportunities();
	useEffect(

		/**
		 * Set default active tab to 'activity' on mount.
		 */
		() => {
			setActiveTab( tabGroup, 'activity' );
		},
		[] // eslint-disable-line react-hooks/exhaustive-deps
	);
	const isLiveTabMissing = hideLiveVisitorsTab && 'live-visitors' === activeTab;
	useEffect(

		/**
		 * The live visitors task can still pick the live tab when that tab is left out: go back to Activity, so a tab shows as selected.
		 */
		() => {
			if ( isLiveTabMissing ) {
				setActiveTab( tabGroup, 'activity' );
			}
		},
		[ isLiveTabMissing, setActiveTab ]
	);
	const visibleTab = isLiveTabMissing ? 'activity' : activeTab;
	const tabConfig = getTabConfig( hideLiveVisitorsTab, opportunities.length );

	return (
		<Block feedbackId="overview" className="row-span-2 @lg:col-span-12 @xl:col-span-6">
			<BlockHeading
				title={__( 'Overview', 'burst-statistics' )}
				className="border-b border-gray-200"
				controls={
					<TabsList tabConfig={tabConfig} tabGroup={tabGroup} />
				}
			/>

			{/* The block stretches to the height of its grid row; the tab colour sits here so it reaches the footer below the scroll area. */}
			<BlockContent className={clsx( 'px-0 py-0 border-b border-gray-200', getTabBackground( visibleTab ) )}>
				{renderTabPanel( visibleTab, tabGroup )}
			</BlockContent>

			<BlockFooter className="gap-2">
				<ButtonInput btnVariant={'tertiary'} link={{ to: '/statistics' }}>
					{__( 'View my statistics', 'burst-statistics' )}
				</ButtonInput>
			</BlockFooter>
		</Block>
	);
};

export default OverviewBlock;
