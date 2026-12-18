import { __ } from '@wordpress/i18n';
import { getNoPropertyMessage } from '@/utils/searchConsoleMessages';
import useGSCData, { type GSCPropertyStatus } from '@/hooks/useGSCData';
import useSettingsData from '@/hooks/useSettingsData';
import DataTableBlock from '@/components/Statistics/DataTableBlock';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import OverlayBlock from '@/components/Upsell/OverlayBlock';
import ActivationCopy from '@/components/Upsell/ActivationCopy';
import { isTourActive } from '@/store/useTourStore';

interface ConnectedSearchConsoleBlockProps {
	propertyStatus: GSCPropertyStatus | null;
	siteUrl: string;
}

const ConnectedSearchConsoleBlock = ({ propertyStatus, siteUrl }: ConnectedSearchConsoleBlockProps ): JSX.Element => {
	if ( 'matched' === propertyStatus || 'paused' === propertyStatus ) {
		return (
			<DataTableBlock allowedConfigs={[ 'search_console' ]} id="search_console" />
		);
	}

	const message = 'none' === propertyStatus ?
		getNoPropertyMessage( siteUrl ) :
		__( 'Checking your Google Search Console properties…', 'burst-statistics' );

	return (
		<Block feedbackId="search_console" className='row-span-2 overflow-hidden @xl:col-span-6'>
			<BlockHeading title={ __( 'Google Searches', 'burst-statistics' ) } />

			<BlockContent className='flex-col items-center justify-center flex'>
				<p className="py-6 text-center text-sm text-text-gray-light">{ message }</p>
			</BlockContent>
		</Block>
	);
};

/**
 * Top Google Search Console queries for the auto-matched property.
 *
 * The Sources page hides the block while the integration's toggle is off and
 * lists it in its turned-off features row instead. When the toggle is on but
 * the integration is not connected, or for viewers, who can't see the toggle,
 * it shows an activation overlay pointing to the Search Console settings tab
 * (where the toggle and connect flow live). Once
 * connected it shows the queries table for the property containing home_url(), a
 * notice when no property matches this site's URL, or a brief checking state
 * while the match resolves.
 *
 * @return {JSX.Element} The rendered block.
 */
const SearchConsoleBlock = (): JSX.Element => {
	const { status, propertyStatus, siteUrl } = useGSCData();
	const { getValue } = useSettingsData();
	const enabled = ! ! getValue( 'enable_search_console' );
	const tourActive = isTourActive();

	if ( tourActive ) {
		return (
			<div data-tour="search-console-block" className="col-span-12 row-span-2 @xl:col-span-6 flex flex-col">
				<DataTableBlock allowedConfigs={[ 'search_console' ]} id="search_console" isInOverlay={ true } />
			</div>
		);
	}

	if ( 'connected' === status ) {
		return (
			<div data-tour="search-console-block" className="col-span-12 row-span-2 @xl:col-span-6 flex flex-col">
				<ConnectedSearchConsoleBlock propertyStatus={ propertyStatus } siteUrl={ siteUrl } />
			</div>
		);
	}

	// Not connected: the toggle is off, or it is on but not yet connected /
	// needs reconnecting. Show an activation overlay that routes to settings.
	return (
		<div data-tour="search-console-block" className="col-span-12 row-span-2 @xl:col-span-6 flex flex-col">
			<OverlayBlock
				title={ __( 'Google searches', 'burst-statistics' ) }
				blurLabel={ __( 'Google searches', 'burst-statistics' ) }
				className="flex-1 min-h-0"
			>
				<ActivationCopy type="search_console" enabled={ enabled } />
			</OverlayBlock>
		</div>
	);
};

export default SearchConsoleBlock;
