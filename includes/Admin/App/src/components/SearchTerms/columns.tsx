import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { adminUrl, newPostUrl } from '@/utils/adminUrl';
import { formatNumber } from '@/utils/formatting';
import SearchVolume from './SearchVolume';
import type { BarColumn } from '@/components/DataTable/BarDataTable';
import type { SearchTermRow } from './useSearchTermsData';
import AiMatchCell from './AiMatchCell';
import AiMatchHeader from './AiMatchHeader';
import { isSmartMatchActive } from './isSmartMatchActive';

/**
 * The SmartMatch "AI match" column. The block is narrow, so it only shows the
 * link icon; the popover carries the page title and the history.
 */
const aiMatchColumn: BarColumn<SearchTermRow> = {
	key: 'ai_match',
	label: __( 'AI match', 'burst-statistics' ),
	header: <AiMatchHeader />,
	align: 'center',
	minWidth: 104,
	cell: ( row ) => <AiMatchCell row={ row } compact />
};

/**
 * Returns the column definitions for the search-terms table.
 *
 * @param {Object} options         - Options object.
 * @param {string} options.siteUrl - The WordPress site URL, used to build the search result links.
 * @return {BarColumn<SearchTermRow>[]} The column definitions, with the AI match column while SmartMatch is active.
 */
export function getSearchTermsColumns({
	siteUrl
}: {
	siteUrl: string;
}): BarColumn<SearchTermRow>[] {
	const columns: BarColumn<SearchTermRow>[] = [
		{
			key: 'term',
			label: __( 'Search term', 'burst-statistics' ),
			align: 'left',
			minWidth: 160,
			cell: ( row ) => (
				<span
					className="block truncate max-w-xs text-text-black"
					title={ row.term }
				>
					{ row.term }
				</span>
			)
		},
		{
			key: 'content',
			label: __( 'Action', 'burst-statistics' ),
			align: 'left',
			minWidth: 90,
			cell: ( row ) => {
				if ( 'covered' === row.status ) {
					return (
						<span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-600">
							<Icon name="check" size={ 12 } color="green" />
							{ __( 'Covered', 'burst-statistics' ) }
						</span>
					);
				}
				const action = row.action ?? row.content;

				// Share viewers and MainWP dashboards see the action, without a link into this wp-admin.
				const canEdit = Boolean( window.burst_settings?.can_edit_posts );
				if ( 'write' === action ) {
					const className = 'inline-flex items-center gap-1 rounded bg-blue-50 border border-blue-200 px-2 py-0.5 text-xs font-medium text-blue-700';
					const label = (
						<>
							<Icon name="plus" size={ 11 } color="blue" strokeWidth={ 2.5 } />
							{ __( 'Write', 'burst-statistics' ) }
						</>
					);
					return canEdit ?
						<a href={ newPostUrl( row.term ) } className={ `${ className } hover:bg-blue-100 transition-colors` }>{ label }</a> :
						<span className={ className }>{ label }</span>;
				}
				if ( 'improve' === action ) {
					const className = 'inline-flex items-center gap-1 rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-xs font-medium text-amber-700';
					const label = __( 'Improve', 'burst-statistics' );
					if ( ! canEdit ) {
						return <span className={ className }>{ label }</span>;
					}
					const href = row.ai_post_id ?
						adminUrl( `post.php?post=${ row.ai_post_id }&action=edit` ) :
						( row.ai_url || newPostUrl( row.term ) );
					return <a href={ href } className={ `${ className } hover:bg-amber-100 transition-colors` }>{ label }</a>;
				}
				return <span className="text-gray-400 text-xs">—</span>;
			}
		},
		{
			key: 'volume',
			label: __( 'Volume', 'burst-statistics' ),
			align: 'right',
			minWidth: 80,
			cell: ( row ) => (
				<span className="font-medium text-text-black">
					<SearchVolume volume={ row.volume } aiShown={ row.ai_shown } />
				</span>
			)
		},
		{
			key: 'results',
			label: __( 'Results', 'burst-statistics' ),
			align: 'right',
			minWidth: 80,
			cell: ( row ) => {
				const hasResults = 0 < row.results;
				const searchUrl = `${siteUrl.replace( /\/$/, '' )}/?s=${encodeURIComponent( row.term )}`;

				if ( ! hasResults ) {
					return (
						<span
							className="inline-flex items-center gap-1 text-red font-medium"
							title={ __( 'No results found', 'burst-statistics' ) }
						>
							<Icon name="warning-triangle" size={ 13 } color="red" />
							{ __( 'None', 'burst-statistics' ) }
						</span>
					);
				}

				return (
					<a
						href={ searchUrl }
						target="_blank"
						rel="noopener noreferrer"
						className="inline-flex items-center gap-1 text-text-black hover:text-blue-600 transition-colors font-medium"
						title={ __( 'View search results', 'burst-statistics' ) }
					>
						{ formatNumber( row.results ) }
						<Icon name="external-link" size={ 11 } color="gray" />
					</a>
				);
			}
		}
	];

	return isSmartMatchActive() ? [ ...columns, aiMatchColumn ] : columns;
}
