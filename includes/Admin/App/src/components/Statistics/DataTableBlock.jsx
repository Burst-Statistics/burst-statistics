import { __, _n, sprintf } from '@wordpress/i18n';
import { memo, Suspense, lazy, useCallback, useEffect, useMemo, useState } from 'react';
import * as Checkbox from '@radix-ui/react-checkbox';
import PopoverFilter from '../Common/PopoverFilter';
import SearchButton from '../Common/SearchButton';
import DataTableSelect from './DataTableSelect';
import { useDataTableStore } from '@/store/useDataTableStore';
import EmptyDataTable from './EmptyDataTable';
import DataTable from '@/components/DataTable/DataTable';
import { useQuery } from '@tanstack/react-query';
import getDataTableData from '@/api/getDataTableData';
import { getPageParameterCounts } from '@/api/getPageParameters';
import ParameterVariationsRow from './Parameters/ParameterVariationsRow';
import SourceReferrersRow from './SourceReferrersRow';
import EventPropertiesRow from './EventPropertiesRow';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { ExpandTableButton } from '@/components/Blocks/ExpandTableButton';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { BlockFooter } from '@/components/Blocks/BlockFooter';
import useSettingsData from '@/hooks/useSettingsData';
import useLicenseData from '@/hooks/useLicenseData';
import DownloadCsvButton from '@/components/Statistics/DownloadCsvButton';
import { COLUMN_FORMATTERS, FORMATS, isUnknownLocationRow } from '@/api/getDataTableData';
import ClickToFilter from '@/components/Common/ClickToFilter';
import NotFoundHitsCell from '@/components/NotFoundPages/NotFoundHitsCell';
import SmartMatchSummary from '@/components/SearchTerms/SmartMatchSummary';
import { getSearchTermsTableConfig } from '@/components/SearchTerms/searchTermsTableConfig';
import { deleteTermColumn } from '@/components/SearchTerms/deleteTermColumn';
import { useCanDeleteSearchTerms } from '@/components/SearchTerms/useCanDeleteSearchTerms';
import { useSearchTermDeletionStore, withoutHiddenTerms } from '@/components/SearchTerms/searchTermDeletionQueue';
import { isSmartMatchActive as getIsSmartMatchActive } from '@/components/SearchTerms/isSmartMatchActive';
import {
	getCountryName,
	getContinentName,
	getDateWithOffset
} from '@/utils/formatting';
import { format, subDays } from 'date-fns';
import { safeDecodeURI } from '@/utils/lib';
import { getLicensedColumns } from '@/utils/getLicensedColumns';
import {useBlockConfig} from '@/hooks/useBlockConfig';
import { useFilters } from '@/hooks/useFilters';
import { useNavigate, useRouterState } from '@tanstack/react-router';
import Icon from '@/utils/Icon';
import useShareableLinkStore from '@/store/useShareableLinkStore';
import { CampaignLazyErrorBoundary } from '@/components/CampaignBuilder/CampaignLazyErrorBoundary';

const CampaignsCreateLinkButton = lazy( () => import( '@/components/CampaignBuilder/CampaignsCreateLinkButton' ) );
const CampaignsBlockFooterNotice = lazy( () =>
	import( '@/components/CampaignBuilder/CampaignsBlockFooterNotice' ).then( ( module ) => ({
		default: module.CampaignsBlockFooterNotice
	}) )
);

/**
 * Resolve a hostname from a potentially incomplete site URL.
 *
 * @param {string|undefined} siteUrl The configured site URL.
 * @return {string} A safe hostname fallback.
 */
// fallow-ignore-next-line complexity
const resolveHostname = ( siteUrl ) => {
	const fallbackHostname = window.location.hostname || 'site';

	if ( ! siteUrl || 'string' !== typeof siteUrl ) {
		return fallbackHostname;
	}

	const normalizedSiteUrl = siteUrl.trim();
	if ( ! normalizedSiteUrl ) {
		return fallbackHostname;
	}

	try {
		return new URL( normalizedSiteUrl ).hostname || fallbackHostname;
	} catch {
		const hasScheme = /^[a-zA-Z][a-zA-Z\d+\-.]*:\/\//.test( normalizedSiteUrl );
		const candidateUrl = hasScheme ? normalizedSiteUrl : `https://${normalizedSiteUrl.replace( /^\/+/, '' )}`;

		try {
			return new URL( candidateUrl ).hostname || fallbackHostname;
		} catch {
			return fallbackHostname;
		}
	}
};

/**
 * Build the expandable-rows props for the DataTable based on the active config.
 *
 * Extracted from the `dataTableProps` useMemo to keep that callback's cyclomatic
 * complexity below the fallow CRAP threshold. Returns an empty object when no
 * expandable-row behaviour applies.
 *
 * @param {Object}  params                    Configuration object.
 * @param {boolean} params.paramVariationsEnabled Whether page-parameter expansion is on.
 * @param {boolean} params.isPro              Whether the site has a Pro licence.
 * @param {string}  params.selectedConfig     The currently active datatable variant.
 * @param {string}  params.startDate          Active start date.
 * @param {string}  params.endDate            Active end date.
 * @param {string}  params.range              Active date-range identifier.
 *
 * @return {Object} Partial DataTable props for expandable rows (may be empty).
 */
// fallow-ignore-next-line complexity -- Minor branching from optional chaining and category matches.
const isReferrerRowDisabled = ( row, activeColumns ) => {
	if ( activeColumns.includes( 'referrer' ) ) {
		return true;
	}
	const category = row?.source_category;
	return ! category || 'referral' === category || 'direct' === category;
};

// fallow-ignore-next-line complexity -- One more variant branch (events), same shape as referrers/param-variations above it.
const getExpandableRowsProps = ({ paramVariationsEnabled, isPro, selectedConfig, startDate, endDate, range, activeColumns }) => {
	if ( paramVariationsEnabled ) {
		return {
			expandableRows: true,
			expandableRowDisabled: ( row ) =>
				! row || 0 >= Number( row.parameter_count ?? 0 ),
			expandableRowsComponent: ParameterVariationsRow,
			expandableRowsComponentProps: { startDate, endDate, range }
		};
	}

	if ( isPro && 'referrers' === selectedConfig ) {
		return {
			expandableRows: true,
			expandableRowDisabled: ( row ) => isReferrerRowDisabled( row, activeColumns ),
			expandableRowsComponent: SourceReferrersRow,
			expandableRowsComponentProps: { startDate, endDate, range }
		};
	}

	// No precomputed per-row property count (unlike paramVariationsEnabled's
	// parameter_count): every event row is expandable, and EventPropertiesRow
	// shows an empty state itself when that event has no properties. Properties
	// are Pro-only (see Pro/Frontend/Events/Events::store_properties()), so free never has
	// anything to show here.
	if ( isPro && 'events' === selectedConfig ) {
		return {
			expandableRows: true,
			expandableRowsComponent: EventPropertiesRow,
			expandableRowsComponentProps: { startDate, endDate, range }
		};
	}

	return {};
};

const CANDIDATE_KEY_FIELDS = [
	'page_url',
	'referrer',
	'source',
	'country',
	'device',
	'browser',
	'platform',
	'campaign',
	'utm_source',
	'utm_medium',
	'utm_campaign',
	'utm_term',
	'utm_content',
	'name',
	'title'
];

/**
 * Assign a stable, unique ID to each row in the paginated slice so
 * react-data-table-component tracks rows by identity across sort and
 * pagination rather than falling back to array indices.
 *
 * Builds the ID from all active group_by columns (or candidate key fields)
 * and falls back to the row index when a duplicate occurs.
 *
 * @param {Array}  rows           The paginated row slice.
 * @param {string} selectedConfig The active datatable variant.
 * @param {number} startIndex     Offset in the full dataset.
 * @param {Array}  groupByColumns Active group-by column identifiers.
 *
 * @return {Array} Rows with guaranteed unique `id` properties.
 */
// fallow-ignore-next-line complexity
const assignRowIds = ( rows, selectedConfig, startIndex, groupByColumns = []) => {
	const result = [];
	const seenIds = new Set();

	for ( let index = 0; index < rows.length; index++ ) {
		const row = rows[index];
		if ( ! row ) {
			continue;
		}

		let rowId = null;
		if ( undefined !== row.id && null !== row.id && '' !== row.id && ! seenIds.has( String( row.id ) ) ) {
			rowId = String( row.id );
		} else {
			const parts = [];
			if ( Array.isArray( groupByColumns ) && 0 < groupByColumns.length ) {
				for ( const col of groupByColumns ) {
					const val = row[col];
					if ( undefined !== val && null !== val && '' !== val ) {
						parts.push( String( val ) );
					}
				}
			}
			if ( 0 === parts.length ) {
				for ( const field of CANDIDATE_KEY_FIELDS ) {
					const val = row[field];
					if ( undefined !== val && null !== val && '' !== val ) {
						parts.push( String( val ) );
					}
				}
			}

			const compositeKey = parts.join( '-' );
			const candidateId = compositeKey ? `${ selectedConfig }-${ compositeKey }` : null;

			if ( candidateId && ! seenIds.has( candidateId ) ) {
				rowId = candidateId;
			} else {
				rowId = `${ selectedConfig }-${ startIndex + index }`;
			}
		}

		seenIds.add( rowId );
		result.push({
			...row,
			id: rowId
		});
	}
	return result;
};

/**
 * Resolve the 1-based DataTable sort column index for `defaultSortFieldId`.
 *
 * When the saved `sortField` is no longer visible (e.g. a Pro column hidden for
 * unlicensed users), falls back to the first common metric column
 * (visitors / pageviews / sessions), then to the second column, then to 2.
 *
 * Extracted from the `dataTableProps` useMemo to keep that callback's cyclomatic
 * complexity below the fallow CRAP threshold.
 *
 * @param {Array}  columns   The currently visible, enhanced column definitions.
 * @param {string} sortField The saved sort-field ID.
 *
 * @return {number} 1-based column index for DataTable's defaultSortFieldId.
 */
// fallow-ignore-next-line complexity -- Priority fallback chain (exact → metric column → second column → 2); each branch is a distinct fallback level, not reducible further.
const getActiveSortFieldId = ( columns, sortField ) => {
	const exactIndex = columns.findIndex( ( col ) => col.id === sortField );
	if ( -1 !== exactIndex ) {
		return exactIndex + 1;
	}

	const fallbackField =
		columns.find( ( col ) => [ 'visitors', 'pageviews', 'sessions' ].includes( col.id ) )?.id ||
		columns[ 1 ]?.id ||
		'';

	const fallbackIndex = columns.findIndex( ( col ) => col.id === fallbackField );
	return -1 !== fallbackIndex ? fallbackIndex + 1 : 2;
};


// Goal breakdowns rank rows by what they contributed to the goal.
const CONVERSIONS_SORT = { fieldId: 'conversions', direction: 'desc' };

/**
 * Default columns of a table focused on conversions: the columns the rows are
 * grouped by, then conversions and, where the table has it, conversion rate.
 *
 * @param {Object} configDetails The table's config.
 * @return {string[]} Column keys.
 */
const getConversionColumns = ( configDetails ) => {
	const options = configDetails?.columnsOptions || {};
	const groupColumns = ( configDetails?.defaultColumns || []).filter( ( column ) => options[ column ]?.group_by );
	return [ ...groupColumns, ...[ 'conversions', 'conversion_rate' ].filter( ( column ) => options[ column ]) ];
};

const COLUMN_TEMPLATES = {
	visitors: {
		label: __( 'Visitors', 'burst-statistics' ),
		category: 'traffic',
		align: 'right'
	},
	sessions: {
		label: __( 'Sessions', 'burst-statistics' ),
		category: 'traffic',
		pro: true,
		align: 'right'
	},
	bounce_rate: {
		label: __( 'Bounce rate', 'burst-statistics' ),
		category: 'engagement',
		format: 'percentage',
		align: 'right'
	},
	conversions: {
		label: __( 'Goal completions', 'burst-statistics' ),
		category: 'conversions',
		pro: true,
		align: 'right'
	},
	sales: {
		label: __( 'Sales', 'burst-statistics' ),
		category: 'conversions',
		pro: true,
		format: 'integer',
		align: 'right'
	},
	revenue: {
		label: __( 'Revenue', 'burst-statistics' ),
		category: 'conversions',
		pro: true,
		format: 'currency',
		align: 'right'
	},
	sales_conversion_rate: {
		label: __( 'Sales conv. rate', 'burst-statistics' ),
		category: 'conversions',
		pro: true,
		format: 'percentage',
		align: 'right'
	},
	page_value: {
		label: __( 'Page value', 'burst-statistics' ),
		category: 'conversions',
		pro: true,
		format: 'currency',
		align: 'right'
	},
	conversion_rate: {
		label: __( 'Goal conv. rate', 'burst-statistics' ),
		category: 'conversions',
		format: 'percentage',
		pro: true,
		align: 'right'
	}
};

const getGoalAndEcommerceTemplates = ( shouldLoadEcommerce ) => ({
	conversions: { ...COLUMN_TEMPLATES.conversions },
	conversion_rate: { ...COLUMN_TEMPLATES.conversion_rate },
	...( shouldLoadEcommerce && {
		sales: { ...COLUMN_TEMPLATES.sales },
		revenue: { ...COLUMN_TEMPLATES.revenue },
		sales_conversion_rate: { ...COLUMN_TEMPLATES.sales_conversion_rate },
		page_value: { ...COLUMN_TEMPLATES.page_value }
	})
});

/**
 * DataTableBlock component for displaying a block with a datatable. This
 * component is used in the StatisticsPage.
 *
 * @param  {Object}  props                Component props.
 * @param  {Array}   props.allowedConfigs Allowed datatable configurations.
 * @param  {string}  props.id             Unique identifier for the datatable.
 * @param  {boolean} props.isEcommerce    Whether this is an eCommerce datatable.
 * @param  {Object}  props.customFilters  Custom filters to apply to the datatable.
 * @param  {number}  props.index          Index of the block in the page.
 * @param  {boolean} props.isInOverlay    When true, hides the expand button and adjusts layout for overlay mode.
 * @param  {boolean} props.focusConversions When true, shows the conversion columns sorted by conversions, with column and sort choices kept apart from the same table elsewhere.
 * @return {JSX.Element} The DataTableBlock component.
 */
// fallow-ignore-next-line complexity
const DataTableBlock = ( /** @type {BlockComponentProps} */ props ) => {
	// isInOverlay is overlay-specific and not part of useBlockConfig.
	const isInOverlay = props.isInOverlay ?? false;
	const focusConversions = props.focusConversions ?? false;

	const {
		allowedConfigs = [],
		id,
		isEcommerce,
		startDate,
		endDate,
		range,
		filters,
		allowBlockFilters,
		isReport,
		index
	} = useBlockConfig( props );

	const defaultConfig = allowedConfigs[0];
	const { getValue } = useSettingsData();
	const filterByDomain = getValue( 'filtering_by_domain' );

	// Check if eCommerce features should be loaded.
	const shouldLoadEcommerce = window.burst_settings?.shouldLoadEcommerce || false;

	// The AI match column only exists while the SmartMatch Search plugin is active.
	const isSmartMatchActive = getIsSmartMatchActive();

	const { isPro, isLicenseValid, isLicenseValidFor } = useLicenseData();
	const { isShareableLinkViewer } = useShareableLinkStore();

	const config = {
		pages: {
			label: __( 'Pages', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'page_url', 'pageviews', 'visitors', 'bounce_rate' ],
			columnsOptions: {
				...( filterByDomain && {
					host: {
						label: __( 'Domain', 'burst-statistics' ),
						default: false,
						format: 'url',
						align: 'left',
						group_by: false
					}
				}),
				page_url: {
					label: __( 'Page', 'burst-statistics' ),
					default: true,
					format: 'url',
					align: 'left',
					group_by: true
				},
				pageviews: {
					label: __( 'Pageviews', 'burst-statistics' ),
					category: 'traffic',
					align: 'right'
				},
				visitors: { ...COLUMN_TEMPLATES.visitors, pro: false },
				sessions: { ...COLUMN_TEMPLATES.sessions },
				bounce_rate: { ...COLUMN_TEMPLATES.bounce_rate, pro: false },
				avg_time_on_page: {
					label: __( 'Avg. time on page', 'burst-statistics' ),
					category: 'engagement',
					pro: true,
					format: 'time',
					align: 'right'
				},
				entrances: {
					label: __( 'Entrances', 'burst-statistics' ),
					category: 'engagement',
					pro: true,
					align: 'right'
				},
				exit_rate: {
					label: __( 'Exit rate', 'burst-statistics' ),
					category: 'engagement',
					pro: true,
					format: 'percentage',
					align: 'right'
				},
				...getGoalAndEcommerceTemplates( shouldLoadEcommerce )
			}
		},
		referrers: {
			label: __( 'Referrers', 'burst-statistics' ),
			searchable: true,

			// The source columns are locked without a valid license (see activeColumns), which would leave no label column.
			defaultColumns: isLicenseValid ?
				[ 'source', 'source_category', 'visitors', 'bounce_rate', ...( shouldLoadEcommerce ? [ 'sales', 'revenue' ] : [ 'conversions' ]) ] :
				[ 'referrer', 'visitors', 'bounce_rate', ...( shouldLoadEcommerce ? [ 'sales', 'revenue' ] : [ 'conversions' ]) ],
			columnsOptions: {
				source: {
					label: __( 'Source', 'burst-statistics' ),
					default: isLicenseValid,
					format: 'source',
					pro: true,
					align: 'left',
					group_by: true
				},
				source_category: {
					label: __( 'Source category', 'burst-statistics' ),
					default: isLicenseValid,
					format: 'source_category',
					pro: true,
					align: 'left',
					group_by: true
				},
				referrer: {
					label: __( 'Referrer', 'burst-statistics' ),
					default: ! isLicenseValid,
					format: 'referrer',
					align: 'left',
					group_by: true
				},
				visitors: { ...COLUMN_TEMPLATES.visitors, pro: false },
				sessions: { ...COLUMN_TEMPLATES.sessions },
				bounce_rate: { ...COLUMN_TEMPLATES.bounce_rate, pro: false },
				conversions: { ...COLUMN_TEMPLATES.conversions, pro: false },
				...( shouldLoadEcommerce && {
					sales: { ...COLUMN_TEMPLATES.sales },
					revenue: { ...COLUMN_TEMPLATES.revenue },
					page_value: { ...COLUMN_TEMPLATES.page_value }
				})
			}
		},
		countries: {
			label: __( 'Locations', 'burst-statistics' ),

			// Country-level location tracking is free; region/city detail and
			// ecommerce metrics remain Pro (locked per-column below).
			pro: false,
			searchable: true,
			defaultColumns: [
				'country_code',
				'visitors',
				...( shouldLoadEcommerce ? [ 'revenue', 'sales_conversion_rate' ] : [])
			],
			columnsOptions: {
				country_code: {
					label: __( 'Country', 'burst-statistics' ),
					default: true,
					format: 'country',
					align: 'left',
					group_by: true
				},
				state: {
					label: __( 'State', 'burst-statistics' ),
					format: 'text',
					pro: true,
					align: 'left',
					group_by: true
				},
				city: {
					label: __( 'City', 'burst-statistics' ),
					format: 'text',
					pro: true,
					align: 'left',
					group_by: true
				},
				continent: {
					label: __( 'Continent', 'burst-statistics' ),
					format: 'continent',
					pro: true,
					align: 'left',
					group_by: true
				},
				visitors: { ...COLUMN_TEMPLATES.visitors, pro: false },
				sessions: { ...COLUMN_TEMPLATES.sessions },
				bounce_rate: { ...COLUMN_TEMPLATES.bounce_rate, pro: false },
				conversions: { ...COLUMN_TEMPLATES.conversions },
				...( shouldLoadEcommerce && {
					sales: { ...COLUMN_TEMPLATES.sales },
					revenue: { ...COLUMN_TEMPLATES.revenue },
					sales_conversion_rate: { ...COLUMN_TEMPLATES.sales_conversion_rate },
					avg_order_value: {
						label: __( 'Avg. order value', 'burst-statistics' ),
						category: 'conversions',
						pro: true,
						format: 'currency',
						align: 'right'
					}
				})
			}
		},
		campaigns: {
			label: __( 'Campaigns', 'burst-statistics' ),
			pro: true,
			searchable: true,
			defaultColumns: [
				'campaign',
				'utm_source',
				'medium',
				'visitors',
				...( shouldLoadEcommerce ? [ 'sales', 'revenue', 'conversion_rate' ] : [ 'conversions', 'conversion_rate' ])
			],
			columnsOptions: {
				campaign: {
					label: __( 'Campaign', 'burst-statistics' ),
					default: true,
					format: 'text',
					align: 'left',
					group_by: true
				},
				utm_source: {
					label: __( 'Source', 'burst-statistics' ),
					format: 'text',
					align: 'left',
					group_by: true
				},
				medium: {
					label: __( 'Medium', 'burst-statistics' ),
					format: 'text',
					align: 'left',
					group_by: true
				},
				term: {
					label: __( 'Term', 'burst-statistics' ),
					format: 'text',
					align: 'left',
					group_by: true
				},
				content: {
					label: __( 'Content', 'burst-statistics' ),
					format: 'text',
					align: 'left',
					group_by: true
				},
				visitors: { ...COLUMN_TEMPLATES.visitors, pro: true },
				bounce_rate: { ...COLUMN_TEMPLATES.bounce_rate, pro: true },
				...getGoalAndEcommerceTemplates( shouldLoadEcommerce )
			}
		},
		parameters: {
			label: __( 'Parameters', 'burst-statistics' ),
			searchable: true,
			pro: true,
			defaultColumns: [ 'parameter', 'visitors' ],
			columnsOptions: {
				parameter: {
					label: __( 'Parameter', 'burst-statistics' ),
					default: true,
					format: 'text',
					align: 'left',
					group_by: true
				},
				parameters: {
					label: __( 'Parameters', 'burst-statistics' ),
					format: 'text',
					align: 'left',
					group_by: true
				},
				visitors: { ...COLUMN_TEMPLATES.visitors, pro: true },
				bounce_rate: { ...COLUMN_TEMPLATES.bounce_rate, pro: true },
				conversions: { ...COLUMN_TEMPLATES.conversions },
				...( shouldLoadEcommerce && {
					sales: { ...COLUMN_TEMPLATES.sales },
					revenue: { ...COLUMN_TEMPLATES.revenue },
					sales_conversion_rate: { ...COLUMN_TEMPLATES.sales_conversion_rate }
				})
			}
		},
		ghost: {
			label: __( 'Dummy', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'pageviews' ],
			columnsOptions: {
				pageviews: {
					label: __( 'Pageviews', 'burst-statistics' ),
					align: 'right'
				},
				visitors: {
					label: __( 'Visitors', 'burst-statistics' ),
					pro: true,
					align: 'right'
				},
				sessions: {
					label: __( 'Sessions', 'burst-statistics' ),
					pro: true,
					align: 'right'
				}
			}
		},
		products: {
			label: __( 'Products', 'burst-statistics' ),
			pro: true,
			searchable: true,
			defaultColumns: [ 'product', 'sales', 'revenue' ],
			columnsOptions: {
				product: {
					label: __( 'Product', 'burst-statistics' ),
					default: true,
					format: 'text',
					align: 'left',
					group_by: true
				},

				// TODO: Enable when product page view tracking is implemented.
				// product_views: {
				// 	label: __( 'Views', 'burst-statistics' ),
				// 	pro: true,
				// 	align: 'right'
				// },
				adds_to_cart: {
					label: __( 'Adds to cart', 'burst-statistics' ),
					pro: true,
					align: 'right'
				},

				// TODO: Enable when product page view tracking is implemented.
				// cart_to_view_rate: {
				// 	label: __( 'Cart-to-view rate', 'burst-statistics' ),
				// 	pro: true,
				// 	format: 'percentage',
				// 	align: 'right'
				// },
				sales: {
					label: __( 'Sales', 'burst-statistics' ),
					pro: true,
					align: 'right'
				},
				revenue: {
					label: __( 'Revenue', 'burst-statistics' ),
					pro: true,
					format: 'currency',
					align: 'right'
				}

				// TODO: Enable when product page view tracking is implemented.
				// purchase_to_view_rate: {
				// 	label: __( 'Purchase-to-view rate', 'burst-statistics' ),
				// 	pro: true,
				// 	format: 'percentage',
				// 	align: 'right'
				// }
			}
		},
		subscription_products: {
			label: __( 'Plan performance', 'burst-statistics' ),
			pro: true,
			searchable: true,
			defaultColumns: [ 'plan', 'active_subscribers' ],
			columnsOptions: {
				plan: {
					label: __( 'Plan', 'burst-statistics' ),
					default: true,
					format: 'text',
					align: 'left',
					group_by: true
				},
				active_subscribers: {
					label: __( 'Active subs', 'burst-statistics' ),
					pro: true,
					align: 'right'
				},
				canceled_subscribers: {
					label: __( 'Canceled subs', 'burst-statistics' ),
					pro: true,
					align: 'right'
				},
			trialling_subscribers: {
				label: __( 'Trialling subs', 'burst-statistics' ),
				pro: true,
				align: 'right'
			},
			monthly_recurring_revenue: {
				label: __( 'MRR', 'burst-statistics' ),
				pro: true,
				format: 'currency',
				align: 'right'
			},
			product_churn_value: {
				label: __( 'Product churn value', 'burst-statistics' ),
				pro: true,
				format: 'percentage',
				align: 'right'
			}
		}
	},
		search_terms: getSearchTermsTableConfig( isSmartMatchActive ),
		not_found_pages: {
			label: __( '404 Pages', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'page_url', 'hits' ],
			columnsOptions: {
				page_url: {
					label: __( 'Page URL', 'burst-statistics' ),
					default: true,
					format: 'url',
					align: 'left',
					group_by: true
				},
				hits: {
					label: __( 'Hits', 'burst-statistics' ),
					format: 'integer',
					align: 'right'
				}
			}
		},
		search_console: {
			label: __( 'Google searches', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'query', 'clicks', 'impressions', 'click_through_rate', 'position' ],
			columnsOptions: {
				query: {
					label: __( 'Query', 'burst-statistics' ),
					default: true,
					format: 'string',
					align: 'left',
					group_by: true
				},
				clicks: {
					label: __( 'Clicks', 'burst-statistics' ),
					format: 'integer',
					align: 'right'
				},
				impressions: {
					label: __( 'Impressions', 'burst-statistics' ),
					format: 'integer',
					align: 'right'
				},
				click_through_rate: {
					label: __( 'Click through rate', 'burst-statistics' ),
					format: 'percentage',
					align: 'right'
				},
				position: {
					label: __( 'Avg. position', 'burst-statistics' ),
					format: 'float',
					align: 'right'
				}
			}
		},
		reading_engagement: {
			label: __( 'Reading engagement', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'page_url', 'reading_engagement_score' ],
			columnsOptions: {
				page_url: {
					label: __( 'Page', 'burst-statistics' ),
					default: true,
					format: 'url',
					align: 'left',
					group_by: true
				},
				reading_engagement_score: {
					label: __( 'Score', 'burst-statistics' ),
					format: 'number',
					align: 'right'
				},
				avg_time_on_page: {
					label: __( 'Avg. time on page', 'burst-statistics' ),
					format: 'time',
					align: 'right'
				}
			}
		},
		page_weight: {
			label: __( 'Page weight', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'page_url', 'page_weight', 'pageviews' ],
			columnsOptions: {
				page_url: {
					label: __( 'Page', 'burst-statistics' ),
					default: true,
					format: 'url',
					align: 'left',
					group_by: true
				},
				page_weight: {
					label: __( 'Weight', 'burst-statistics' ),
					category: 'traffic',
					format: 'filesize',
					align: 'right'
				},
				pageviews: {
					label: __( 'Views', 'burst-statistics' ),
					category: 'traffic',
					align: 'right'
				},
				co2: {
					label: __( 'CO2', 'burst-statistics' ),
					category: 'traffic',
					format: 'co2',
					align: 'right'
				}
			}
		},
		outgoing_links: {
			label: __( 'Outgoing links', 'burst-statistics' ),
			searchable: true,
			pro: true,
			defaultColumns: [ 'url', 'clicks' ],
			columnsOptions: {
				url: {
					label: __( 'URL', 'burst-statistics' ),
					default: true,
					format: 'external_link',
					align: 'left',
					group_by: true
				},
				clicks: {
					label: __( 'Clicks', 'burst-statistics' ),
					category: 'traffic',
					align: 'right'
				},
				previous_clicks: {
					label: __( 'Prev. clicks', 'burst-statistics' ),
					category: 'traffic',
					pro: true,
					align: 'right'
				},
				previous_clicks_yoy: {
					label: __( 'Prev. clicks YoY', 'burst-statistics' ),
					category: 'traffic',
					pro: true,
					align: 'right'
				}
			}
		},
		forms: {
			label: __( 'Forms', 'burst-statistics' ),
			searchable: true,
			pro: true,
			defaultColumns: [ 'form_title', 'submissions', 'conversion_rate' ],
			columnsOptions: {
				form_title: {
					label: __( 'Form', 'burst-statistics' ),
					default: true,
					format: 'form_title',
					align: 'left',
					group_by: true
				},
				form_provider_label: {
					label: __( 'Provider', 'burst-statistics' ),
					default: false,
					format: 'string',
					align: 'left',
					group_by: true
				},
				submissions: {
					label: __( 'Submissions', 'burst-statistics' ),
					category: 'traffic',
					align: 'right'
				},
				pageviews: {
					label: __( 'Visitors', 'burst-statistics' ),
					category: 'traffic',
					align: 'right'
				},
				conversion_rate: {
					label: __( 'Conversion rate', 'burst-statistics' ),
					category: 'engagement',
					format: 'percentage',
					align: 'right'
				},
				previous_submissions: {
					label: __( 'Prev. submissions', 'burst-statistics' ),
					category: 'traffic',
					pro: true,
					align: 'right'
				},
				previous_pageviews: {
					label: __( 'Prev. visitors', 'burst-statistics' ),
					category: 'traffic',
					pro: true,
					align: 'right'
				},
				previous_conversion_rate: {
					label: __( 'Prev. conv. rate', 'burst-statistics' ),
					category: 'engagement',
					format: 'percentage',
					pro: true,
					align: 'right'
				}
			}
		},
		events: {
			label: __( 'Events', 'burst-statistics' ),
			searchable: true,
			defaultColumns: [ 'name', 'count' ],
			columnsOptions: {
				name: {
					label: __( 'Event', 'burst-statistics' ),
					default: true,
					format: 'string',
					align: 'left',
					group_by: true
				},
				count: {
					label: __( 'Count', 'burst-statistics' ),
					align: 'right'
				}
			}
		}
	};

	// Use the DataTable store.
	const {
		getSelectedConfig,
		setSelectedConfig: setSelectedConfigStore,
		getColumns: getColumnsStore,
		setColumns: setColumnsStore,
		rememberKnownColumns,
		getSortConfig,
		setSortConfig,
		getParameterVariations,
		setParameterVariations,
		getRowsPerPage,
		setRowsPerPage: setRowsPerPageStore
	} = useDataTableStore();

	const [ selectedConfig, setSelectedConfigState ] = useState( () => getSelectedConfig( id, defaultConfig ) );

	// Per-block toggle that controls whether parameter variations are shown
	// as expandable rows under each page row. Only meaningful for the pages
	// config and only available to Pro users.
	const [ paramVariationsToggle, setParamVariationsToggle ] = useState( () =>
		getParameterVariations( id )
	);

	const paramVariationsEnabled =
		isPro && 'pages' === selectedConfig && paramVariationsToggle;

	const handleParamVariationsToggle = useCallback(
		( value ) => {
			setParamVariationsToggle( value );
			setParameterVariations( id, value );
		},
		[ id, setParameterVariations ]
	);

	const configDetails = useMemo( () => config[selectedConfig], [ selectedConfig, isLicenseValid ]); // eslint-disable-line react-hooks/exhaustive-deps

	const columnsOptions = useMemo( () => configDetails?.columnsOptions || {}, [ configDetails ]);

	const defaultColumns = useMemo(
		() => ( focusConversions ? getConversionColumns( configDetails ) : configDetails?.defaultColumns || []),
		[ configDetails, focusConversions ]
	);

	// A table focused on conversions (the goal breakdowns) keeps its own column
	// and sort choices, so it does not change the same table on other pages.
	const preferenceKey = focusConversions ? `goal_${ selectedConfig }` : selectedConfig;
	const defaultSort = focusConversions ? CONVERSIONS_SORT : undefined;

	const [ columns, setColumnsState ] = useState( () => {
		return getColumnsStore( preferenceKey, defaultColumns, columnsOptions );
	});

	// Re-sync column state without persisting when the table key or license status updates.
	useEffect( () => {
		const storedColumns = getColumnsStore( preferenceKey, defaultColumns, columnsOptions );

		// Keep the current array when nothing changed, so mounting does not render twice.
		setColumnsState( ( current ) => ( JSON.stringify( current ) === JSON.stringify( storedColumns ) ? current : storedColumns ) );
	}, [ preferenceKey, isLicenseValid ]); // eslint-disable-line react-hooks/exhaustive-deps

	// Record the existing columns for a legacy saved selection, without changing it.
	useEffect( () => {
		rememberKnownColumns( preferenceKey, Object.keys( columnsOptions ) );
	}, [ preferenceKey, columnsOptions, rememberKnownColumns ]);

	// Filter out pro columns if the license is not valid to prevent empty pro columns from showing on deactivation.
	const activeColumns = useMemo( () => {
		return getLicensedColumns( columns, columnsOptions, isLicenseValid );
	}, [ columns, columnsOptions, isLicenseValid ]);

	// Sort state: initialize from localStorage
	const [ sortField, setSortFieldState ] = useState( () => {
		const saved = getSortConfig( preferenceKey, defaultSort );
		return saved?.fieldId ?? 2;
	});

	const [ sortDirection, setSortDirectionState ] = useState( () => {
		const saved = getSortConfig( preferenceKey, defaultSort );
		return saved?.direction ?? 'desc';
	});

	const setColumns = useCallback(
		( value ) => {
			const orderedColumns = value.filter( ( key ) =>
				Object.keys( columnsOptions ).includes( key )
			);

			if ( JSON.stringify( orderedColumns ) !== JSON.stringify( columns ) ) {
				setColumnsState( orderedColumns );
				setColumnsStore( preferenceKey, orderedColumns, Object.keys( columnsOptions ) );
			}
		},
		[ preferenceKey, columns, columnsOptions, setColumnsStore ]
	);

	const setSelectedConfig = useCallback(
		async( value ) => {
			setSelectedConfigState( value );
			setSelectedConfigStore( id, value );
		},
		[ id, setSelectedConfigStore ]
	);

	useEffect( () => {
		const savedSort = getSortConfig( preferenceKey, defaultSort );
		if ( savedSort ) {
			setSortFieldState( savedSort.fieldId );
			setSortDirectionState( savedSort.direction );
		} else {
			setSortFieldState( 2 );
			setSortDirectionState( 'desc' );
		}
	}, [ preferenceKey, getSortConfig ]); // eslint-disable-line react-hooks/exhaustive-deps


	const handleSort = useCallback(
		( column, sortDirection ) => {
			const fieldId = column.id || column.selector;
			const direction = sortDirection.toLowerCase();

			setSortFieldState( fieldId );
			setSortDirectionState( direction );
			setSortConfig( preferenceKey, {
				fieldId,
				direction
			});
		},
		[ preferenceKey, setSortConfig ]
	);

	const [ filterText, setFilterText ] = useState( '' );

	const ROWS_PER_PAGE_OPTIONS = [ 10, 25, 50, 100, 200 ];
	const [ currentPage, setCurrentPage ] = useState( 1 );
	const [ rowsPerPage, setRowsPerPageState ] = useState( () => {
		if ( isInOverlay ) {
			return getRowsPerPage( id, 100 );
		}
		return 10;
	});

	const setRowsPerPage = useCallback(
		( value ) => {
			setRowsPerPageState( value );
			if ( isInOverlay ) {
				setRowsPerPageStore( id, value );
			}
		},
		[ id, isInOverlay, setRowsPerPageStore ]
	);

	// Only add select options that are allowed, only allow key and label.
	const selectOptions = useMemo( () => {
		return Object.keys( config )
			.filter( ( key ) => allowedConfigs.includes( key ) )
			.map( ( key ) => ({
				key,
				label: config[key].label,
				pro: !! config[key].pro,
				upsellPopover: config[key].upsellPopover || null
			}) );
	}, [ allowedConfigs ]); // eslint-disable-line react-hooks/exhaustive-deps

	const args = useMemo( () => {
		const queryArgs = {
			filters,
			metrics: Object.keys( columnsOptions ).filter( ( column ) =>
				activeColumns.includes( column )
			),
			id: id,
			group_by: []
		};

		// Add group by based on the columnOptions.
		activeColumns.forEach( ( column ) => {
			if ( columnsOptions[column]?.group_by ) {
				queryArgs.group_by.push( column );
			}
		});

		if ( 'referrers' === selectedConfig && isPro ) {
			if ( ! queryArgs.metrics.includes( 'source_category' ) ) {
				queryArgs.metrics.push( 'source_category' );
			}
		}

		return queryArgs;
	}, [ filters, columnsOptions, activeColumns, id, selectedConfig, isPro ]);

	const query = useQuery({
		queryKey: [ selectedConfig, startDate, endDate, args ],
		queryFn: () =>
			getDataTableData({
				type: isEcommerce ? 'ecommerce-datatable' : 'datatable',
				startDate,
				endDate,
				range,
				args,
				columnsOptions
			}),
		enabled: !! selectedConfig // The query will run only if selectedConfig is truthy
	});

	// Fired in parallel with the main pages query when parameter variations are
	// enabled. Keeps the main pages query untouched and lightweight.
	const parameterCountsQuery = useQuery({
		queryKey: [ 'page-parameter-counts', startDate, endDate ],
		queryFn: () =>
			getPageParameterCounts({
				startDate,
				endDate,
				range
			}),
		enabled: paramVariationsEnabled && !! startDate && !! endDate,
		staleTime: 1000 * 60 * 5
	});

	const parameterCounts = useMemo(
		() => parameterCountsQuery.data || {},
		[ parameterCountsQuery.data ]
	);

	const data = query.data || {};
	const hiddenTerms = useSearchTermDeletionStore( ( state ) => state.hiddenTerms );
	const tableData = useMemo( () => {
		const rows = data.data || [];
		return 'search_terms' === selectedConfig && Array.isArray( rows ) ? withoutHiddenTerms( rows, hiddenTerms ) : rows;
	}, [ data.data, selectedConfig, hiddenTerms ]);
	const canDeleteSearchTerms = useCanDeleteSearchTerms();
	const showDeleteTerm = canDeleteSearchTerms && isInOverlay && ! isReport && 'search_terms' === selectedConfig;
	const columnsData = data.columns;
	const campaignLinksMeta = data.campaignLinksMeta || null;
	const isCampaignBuilderEnabled = isPro && isLicenseValidFor( 'sources' ) && 'campaigns' === selectedConfig && ! isReport && ! isShareableLinkViewer;
	const [ enhanceCampaignsFn, setEnhanceCampaignsFn ] = useState( null );

	useEffect( () => {
		if ( ! isCampaignBuilderEnabled || enhanceCampaignsFn ) {
			return;
		}
		let cancelled = false;
		import( '@/components/CampaignBuilder/campaignTableEnhancer' )
			.then( ( module ) => {
				if ( ! cancelled ) {
					setEnhanceCampaignsFn( () => module.enhanceCampaignsColumns );
				}
			})
			.catch( () => {

				// Leave enhanceCampaignsFn null if optional enhancer chunk fails to load.
			});
		return () => {
			cancelled = true;
		};
	}, [ isCampaignBuilderEnabled, enhanceCampaignsFn ]);

	/**
	 * To enable searching on formatted values, we need to get the formatted value.
	 *
	 * @param value - the original value from the data
	 * @param format - the format of the column, used to determine which formatter to use
	 * @param columnId - the column id, used for some specific formatters that need it (e.g. url)
	 *
	 * @returns {*|string|string} - the formatted value to be used for searching, or the original value as a string if no formatter is found
	 */
	// fallow-ignore-next-line complexity
	const getSearchableValue = ( value, format, columnId ) => {
		if ( null === value || value === undefined ) {
			return '';
		}

		const formatter = COLUMN_FORMATTERS[format];
		if ( ! formatter ) {
			return value.toString();
		}

		const formatted = formatter( value, columnId );
		if ( null === formatted || formatted === undefined ) {
			return '';
		}

		if ( 'object' === typeof formatted ) {
			if ( format === FORMATS.COUNTRY ) {
				return getCountryName( value ) || value;
			}
			if ( format === FORMATS.CONTINENT ) {
				return getContinentName( value ) || value;
			}
			return value.toString();
		}

		return formatted.toString();
	};

	// Add a useMemo to sort columnsData based on columnsOptions order.
	const sortedColumnsData = useMemo( () => {

		// Check if columnsData and columnsOptions are valid.
		if ( ! columnsData || ! columnsOptions ) {
			return [];
		}

		// Filter out elements that are not in activeColumns.
		const filteredColumnsData = columnsData.filter( ( col ) =>
			activeColumns.includes( col.id )
		);

		// Create an array from columnsOptions keys to define the order.
		const order = Object.keys( columnsOptions );

		// Sort columnsData based on the order of columns in columnsOptions.
		return filteredColumnsData.sort( ( a, b ) => {
			const orderA = order.indexOf( a.id );
			const orderB = order.indexOf( b.id );

			return orderA - orderB;
		});
	}, [ columnsData, columnsOptions, activeColumns ]);


	// Memoize the filtered data to avoid recalculations.
	// fallow-ignore-next-line complexity
	const filteredData = useMemo( () => {
		let filtered = [];
		if ( configDetails?.searchable && Array.isArray( tableData ) ) {
			if ( '' === filterText.trim() ) {
				filtered = tableData;
			} else {
				const searchTerm = filterText.toLowerCase();

				// Get searchable columns (those with group_by: true).
				const searchableColumns = Object.keys( columnsOptions ).filter(
					( column ) => columnsOptions[column]?.group_by
				);

				filtered = tableData.filter( ( item ) => {

					// Search through all searchable columns.
					return searchableColumns.some( ( column ) => {
						const value = item[column];
						if ( null === value || value === undefined ) {
							return false;
						}
						const format = columnsOptions[column]?.format;
						const searchValue = getSearchableValue( value, format, column );
						return searchValue.toLowerCase().includes( searchTerm );
					});
				});
			}
		} else {
			filtered = tableData;
		}

		// Sort the filtered data.
		// Safety check: ensure sortedColumnsData exists and has items.
		if ( ! sortedColumnsData || ! Array.isArray( sortedColumnsData ) || 0 === sortedColumnsData.length ) {
			return filtered;
		}

		// fallow-ignore-next-line complexity
		filtered = [ ...filtered ].sort( ( a, b ) => {
			let actualSortField = sortField;

			// If sortField is not in sortedColumnsData, use a metric column as default.
			if ( ! actualSortField || ! sortedColumnsData.some( col => col.id === actualSortField ) ) {
				const metricCol = sortedColumnsData.find( col =>
					[ 'visitors', 'pageviews', 'sessions' ].includes( col.id )
				);
				actualSortField = metricCol ? metricCol.id : ( sortedColumnsData[1]?.id || '' );
			}

			// An "Unknown" location row aggregates many unresolved cities or
			// states, so ranking it against real locations is meaningless:
			// pin it to the bottom regardless of sort field and direction.
			const aUnknownLocation = isUnknownLocationRow( a );
			const bUnknownLocation = isUnknownLocationRow( b );
			if ( aUnknownLocation !== bUnknownLocation ) {
				return aUnknownLocation ? 1 : -1;
			}

			const aValue = a[actualSortField];
			const bValue = b[actualSortField];

			// Handle null/undefined values.
			if ( null === aValue || aValue === undefined ) {
				return 1;
			}

			if ( null === bValue || bValue === undefined ) {
				return -1;
			}

			// Check if both values are numeric (including numeric strings).
			const aNum = Number( aValue );
			const bNum = Number( bValue );
			const aIsNumeric = ! isNaN( aNum ) && '' !== aValue && null !== aValue;
			const bIsNumeric = ! isNaN( bNum ) && '' !== bValue && null !== bValue;

			// If both are numeric, do numeric comparison
			if ( aIsNumeric && bIsNumeric ) {
				return 'asc' === sortDirection ? aNum - bNum : bNum - aNum;
			}

			// String comparison for non-numeric values.
			const aStr = String( aValue ).toLowerCase();
			const bStr = String( bValue ).toLowerCase();

			if ( 'asc' === sortDirection ) {
				return aStr.localeCompare( bStr );
			} else {
				return bStr.localeCompare( aStr );
			}
		});

		return Array.isArray( filtered ) ? filtered : [];
	}, [ sortField, sortDirection, tableData, filterText, configDetails?.searchable, columnsOptions, sortedColumnsData ]);

	// Inject the parameter variation count for each row so we can drive the
	// expandable-row indicator and the badge from a single source. Only runs
	// when the parameter variations toggle is enabled (paid Pro feature).
	const enrichedFilteredData = useMemo( () => {
		if ( ! paramVariationsEnabled ) {
			return filteredData;
		}
		return filteredData.map( ( row ) => ({
			...row,
			parameter_count: parameterCounts[row.page_url] || 0
		}) );
	}, [ filteredData, paramVariationsEnabled, parameterCounts ]);

	// Replace column cell renderers when needed:
	// 1. In pages table: inject parameter variations badge if enabled.
	// 2. In not_found_pages table: inject referrers popover on hits column.
	// 3. In campaigns table: inject NEW badge, waiting state, and Copy link button.
	const dataColumns = useMemo( () => {
		let nextColumns = sortedColumnsData;

		if ( paramVariationsEnabled || 'not_found_pages' === selectedConfig ) {
			nextColumns = sortedColumnsData.map( ( col ) => {
				if ( paramVariationsEnabled && 'page_url' === col.id ) {
					return {
						...col,
						cell: ( row ) => {
							const value = row[col.id];
							const count = Number( row?.parameter_count ?? 0 );
							const badge = 0 < count ? (
								<span className="shrink-0 rounded-full border border-blue-100 bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700">
									{sprintf(

										// translators: %d is the number of parameter variations recorded for this page.
										_n( '%d parameter', '%d parameters', count, 'burst-statistics' ),
										count
									)}
								</span>
							) : null;

							return (
								<ClickToFilter
									filter="page_url"
									filterValue={value}
									row={row}
									afterChildren={badge}
								>
									{safeDecodeURI( value )}
								</ClickToFilter>
							);
						}
					};
				}

				if ( 'not_found_pages' === selectedConfig && 'hits' === col.id ) {
					const originalCell = col.cell;
					return {
						...col,
						minWidth: '120px',
						cell: ( row ) => (
							<NotFoundHitsCell
								pageUrl={row.page_url}
								hits={row.hits}
								formattedHits={originalCell ? originalCell( row ) : undefined}
							/>
						)
					};
				}

				return col;
			});
		}

		if ( isCampaignBuilderEnabled && enhanceCampaignsFn ) {
			return enhanceCampaignsFn( nextColumns, activeColumns, campaignLinksMeta );
		}

		return nextColumns;
	}, [ sortedColumnsData, paramVariationsEnabled, selectedConfig, isCampaignBuilderEnabled, enhanceCampaignsFn, activeColumns, campaignLinksMeta ]);

	const enhancedColumnsData = useMemo(
		() => ( showDeleteTerm && 0 < dataColumns.length ? [ ...dataColumns, deleteTermColumn ] : dataColumns ),
		[ dataColumns, showDeleteTerm ]
	);

	// Reset to page 1 when the dataset changes. Deleting a row keeps the page:
	// the expanded search_terms table is the only one that removes rows itself.
	const resetPageKey = showDeleteTerm ? JSON.stringify([ startDate, endDate, args ]) : enrichedFilteredData.length;
	useEffect( () => {
		setCurrentPage( 1 );
	}, [ resetPageKey, selectedConfig, filterText ]);

	const totalRows = enrichedFilteredData.length;
	const rowsPerPageLimit = 'all' === rowsPerPage ? Math.max( 1, totalRows ) : Number( rowsPerPage );
	const totalPages = Math.max( 1, Math.ceil( totalRows / rowsPerPageLimit ) );

	// Deleting the only row on the last page leaves that page empty.
	useEffect( () => {
		setCurrentPage( ( page ) => Math.min( page, totalPages ) );
	}, [ totalPages ]);

	const activeGroupByColumns = useMemo( () => {
		return activeColumns.filter( ( col ) => columnsOptions[col]?.group_by );
	}, [ activeColumns, columnsOptions ]);

	// Paginate the enriched data so the parameter-variations badge and the
	// expandable rows still work correctly inside the current page slice.
	const paginatedData = useMemo( () => {
		const start = ( currentPage - 1 ) * rowsPerPageLimit;
		const slice = enrichedFilteredData.slice( start, start + rowsPerPageLimit );
		return assignRowIds( slice, selectedConfig, start, activeGroupByColumns );
	}, [ enrichedFilteredData, currentPage, rowsPerPageLimit, selectedConfig, activeGroupByColumns ]);

	const isLoading = query.isLoading || query.isFetching;
	const error = query.error;
	const noData = 0 === enrichedFilteredData.length;

	// Google Search Console reports data with a delay of about two days, so a
	// range that only covers today and/or yesterday can never have data yet.
	const searchConsoleLagMessage =
		'search_console' === selectedConfig &&
		format( subDays( getDateWithOffset(), 1 ), 'yyyy-MM-dd' ) <= startDate ?
			__(
				'Google Search Console data arrives with a delay of about two days, so there is no data for today and yesterday yet. Select an earlier date range to see search data.',
				'burst-statistics'
			) :
			'';

	// sortedColumns the first column should have overflow true.
	if ( 0 < enhancedColumnsData.length ) {
		enhancedColumnsData[0] = {
			...enhancedColumnsData[0],
			allowOverflow: true,
			wrap: false,
			grow: 2
		};
	}

	// Memoize DataTable props to prevent unnecessary re-renders.
	const dataTableProps = useMemo(

		() => {
			const sortFieldId = getActiveSortFieldId( enhancedColumnsData, sortField );

			const baseProps = {
				keyField: 'id',
				className: showDeleteTerm ? 'burst-data-table burst-row-actions' : 'burst-data-table',
				columns: enhancedColumnsData,
				data: paginatedData,
				sortServer: true,
				defaultSortFieldId: sortFieldId,
				defaultSortAsc: 'asc' === sortDirection,
				onSort: handleSort,
				pagination: false,
				noDataComponent: (
					<EmptyDataTable
						noData={noData}
						data={[]}
						isLoading={isLoading}
						error={error}
						emptyStateMessage={searchConsoleLagMessage}
						isInOverlay={isInOverlay}
					/>
				),

				progressPending: isLoading,
				progressComponent: (
					<EmptyDataTable
						noData={noData}
						data={[]}
						isLoading={isLoading}
						error={error}
						isInOverlay={isInOverlay}
					/>
				)
			};

			return {
				...baseProps,
				...getExpandableRowsProps({ paramVariationsEnabled, isPro, selectedConfig, startDate, endDate, range, activeColumns })
			};
		},
		[
			enhancedColumnsData,
			paginatedData,
			sortField,
			sortDirection,
			handleSort,
			noData,
			isLoading,
			error,
			searchConsoleLagMessage,
			paramVariationsEnabled,
			startDate,
			endDate,
			range,
			isInOverlay,
			isPro,
			selectedConfig,
			activeColumns,
			showDeleteTerm
		]
	);

	const navigate = useNavigate();
	const location = useRouterState({ select: ( s ) => s.location });
	const { deleteFilter } = useFilters();

	const handleShowAllCampaigns = useCallback( () => {
		deleteFilter( 'utm_campaign' );
	}, [ deleteFilter ]);

	/**
	 * Open this datatable in the fullscreen overlay.
	 * Passes the current route as the return destination, along with the
	 * current variant, allowed configs, block id, and date/filter context.
	 */
	const handleExpand = useCallback( () => {
		navigate({
			to: '/table/$variant',
			params: { variant: selectedConfig },
			search: {
				from: location.pathname,
				allowed: allowedConfigs.join( ',' ),
				dataTableId: id,
				...location.search
			}
		});
	}, [ navigate, location, selectedConfig, allowedConfigs, id ]);

	// Render function for the extra section inside PopoverFilter. Receives the
	// pending value and setter from PopoverFilter so the toggle state only
	// applies when the user clicks "Apply", consistent with the column checkboxes.
	const renderVariationsToggle =
		isPro && 'pages' === selectedConfig ?
			( pendingValue, setPendingValue ) => (
				<label className="flex cursor-pointer items-start gap-2.5 py-1">
					<Checkbox.Root
						className="focus:ring-blue-500 mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded border-2 border-gray-300 bg-white transition-colors hover:border-gray-400 focus:outline-hidden focus:ring-2 focus:ring-offset-2"
						id={`burst-param-variations-${id}`}
						checked={pendingValue}
						aria-label={__(
							'Show parameters',
							'burst-statistics'
						)}
						onCheckedChange={( checked ) =>
							setPendingValue( true === checked )
						}
					>
						<Checkbox.Indicator>
							<Icon
								name="check"
								size={14}
								color="green"
								strokeWidth={2}
							/>
						</Checkbox.Indicator>
					</Checkbox.Root>
					<span className="flex flex-col gap-0.5">
						<span className="text-sm font-medium text-text-black">
							{__( 'Show parameters', 'burst-statistics' )}
						</span>
						<span className="text-xs text-text-gray">
							{__(
								'Expand a page row to see all parameter variations that were recorded for this page.',
								'burst-statistics'
							)}
						</span>
					</span>
				</label>
			) : null;

	// Early return if config details are not available.
	if ( ! configDetails ) {
		return null;
	}

	const siteUrl = window.burst_settings?.site_url;
	const safeDomain = resolveHostname( siteUrl )
		.replace( /\./g, '-' )
		.replace( /[^a-zA-Z0-9-]/g, '' );

	const fileName = `${safeDomain}-${selectedConfig}-${startDate}-${endDate}`;

	return (
		<Block feedbackId={id} data-tour="data-table" id={id} className={ isInOverlay ? 'flex-1 min-h-0 group/root' : 'row-span-2 overflow-hidden @xl:col-span-6 group/root' }>
			<BlockHeading
				className="border-b border-gray-200"
				isReport={isReport}
				reportBlockIndex={index}
				isLoading={isLoading}
				pro={configDetails?.pro}
				title={
					<DataTableSelect
						value={selectedConfig}
						onChange={setSelectedConfig}
						options={selectOptions}
						disabled={[]}
					/>
				}
				actions={
					allowBlockFilters ? (
						<>
							{/* The expanded table reads its filters from the URL, which has no goal on the goals dashboard. */}
							{ ! isInOverlay && ! isReport && ! focusConversions && (
								<ExpandTableButton onClick={ handleExpand } data-tour="data-table-expand" />
							) }

							{/* Sits with the expand button by the title, so the right side keeps the same controls as other tables. */}
							{ isCampaignBuilderEnabled && (
								<CampaignLazyErrorBoundary fallback={ null }>
									<Suspense fallback={ null }>
										<CampaignsCreateLinkButton
											activeCampaignFilter={ filters?.utm_campaign || '' }
											isInOverlay={ isInOverlay }
										/>
									</Suspense>
								</CampaignLazyErrorBoundary>
							) }
						</>
					) : undefined
				}
				controls={
					allowBlockFilters ? (
						<div className="flex items-center gap-4">
							{configDetails?.searchable && (
								<div data-tour="data-table-search" className="flex items-center">
									<SearchButton
										value={filterText}
										onChange={setFilterText}
									/>
								</div>
							)}

							<div data-tour="data-table-export" className="flex items-center">
								<DownloadCsvButton
									data={enrichedFilteredData}
									filename={fileName}
								/>
							</div>

							<div data-tour="data-table-columns" className="flex items-center">
								<PopoverFilter
									selectedOptions={columns}
									options={columnsOptions}
									defaultOptions={defaultColumns}
									onApply={setColumns}
									extraSection={renderVariationsToggle}
									extraSectionValue={paramVariationsToggle}
									onExtraSectionChange={handleParamVariationsToggle}
								/>
							</div>
						</div>
					) : undefined
				}
			/>
			<BlockContent className="px-0 py-0 overflow-y-auto min-h-0">
				<DataTable key={ `${ selectedConfig }-${ currentPage }-${ rowsPerPage }` } { ...dataTableProps } />
			</BlockContent>
			{ 'search_terms' === selectedConfig && isSmartMatchActive && activeColumns.includes( 'ai_match' ) && (
				<SmartMatchSummary rows={ tableData } />
			) }
			{ isCampaignBuilderEnabled && (
				<CampaignLazyErrorBoundary fallback={ null }>
					<Suspense fallback={ null }>
						<CampaignsBlockFooterNotice
							createdCount={ Number( campaignLinksMeta?.created_total_count ?? 0 ) }
							activeCampaignFilter={ filters?.utm_campaign || '' }
							onShowAllCampaigns={ handleShowAllCampaigns }
						/>
					</Suspense>
				</CampaignLazyErrorBoundary>
			) }
			{ 0 < totalRows && (
				<BlockFooter className={`border-t border-gray-200 gap-4 ${ ! isInOverlay ? 'justify-center' : '' }`}>
					{ isInOverlay && (
						<div className="flex items-center gap-2 text-sm text-gray-600">
							<span>{ __( 'Rows per page:', 'burst-statistics' ) }</span>
							<select
								className="rounded border border-gray-300 bg-white px-2 py-1 pr-6 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
								value={ rowsPerPage }
								onChange={ ( e ) => {
									const val = e.target.value;
									const value = 'all' === val ? 'all' : Number( val );
									setRowsPerPage( value );
									setCurrentPage( 1 );
								} }
							>
								{ ROWS_PER_PAGE_OPTIONS.map( ( option ) => (
									<option key={ option } value={ option }>
										{ option }
									</option>
								) ) }
								<option value="all">
									{ __( 'All', 'burst-statistics' ) }
								</option>
							</select>
						</div>
					) }

					<div className="flex items-center gap-1">
						<span className="mr-2 text-sm text-gray-600">
							{ `${ ( currentPage - 1 ) * rowsPerPageLimit + 1 }-${ Math.min( currentPage * rowsPerPageLimit, totalRows ) } ${ __( 'of', 'burst-statistics' ) } ${ totalRows }` }
						</span>
						<button
							type="button"
							className="inline-flex items-center justify-center rounded p-1 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-gray-500"
							onClick={ () => setCurrentPage( 1 ) }
							disabled={ 1 === currentPage }
							aria-label={ __( 'First page', 'burst-statistics' ) }
						>
							<Icon name="chevrons-left" size={ 22 } />
						</button>
						<button
							type="button"
							className="inline-flex items-center justify-center rounded p-1 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-gray-500"
							onClick={ () => setCurrentPage( ( p ) => Math.max( 1, p - 1 ) ) }
							disabled={ 1 === currentPage }
							aria-label={ __( 'Previous page', 'burst-statistics' ) }
						>
							<Icon name="chevron-left" size={ 22 } />
						</button>
						<button
							type="button"
							className="inline-flex items-center justify-center rounded p-1 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-gray-500"
							onClick={ () => setCurrentPage( ( p ) => Math.min( totalPages, p + 1 ) ) }
							disabled={ currentPage === totalPages }
							aria-label={ __( 'Next page', 'burst-statistics' ) }
						>
							<Icon name="chevron-right" size={ 22 } />
						</button>
						<button
							type="button"
							className="inline-flex items-center justify-center rounded p-1 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-gray-500"
							onClick={ () => setCurrentPage( totalPages ) }
							disabled={ currentPage === totalPages }
							aria-label={ __( 'Last page', 'burst-statistics' ) }
						>
							<Icon name="chevrons-right" size={ 22 } />
						</button>
					</div>
				</BlockFooter>
			) }
		</Block>
	);
};

// Export a memoized version of the component to prevent unnecessary re-renders
export default memo( DataTableBlock ) ;
