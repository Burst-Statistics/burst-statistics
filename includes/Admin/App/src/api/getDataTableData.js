import { getDatatableData } from '@/utils/api';
import {
	formatNumber,
	formatPercentage,
	formatTime,
	getCountryName,
	getContinentName,
	formatCurrency, formatCurrencyCompact,
	formatFileSize,
	truncateMiddle
} from '@/utils/formatting';
import Flag from '@/components/Statistics/Flag';
import ClickToFilter from '@/components/Common/ClickToFilter';
import { memo } from 'react';
import { safeDecodeURI } from '@/utils/lib';
import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import HelpTooltip from '@/components/Common/HelpTooltip';
import AiMatchCell from '@/components/SearchTerms/AiMatchCell';
import AiMatchHeader from '@/components/SearchTerms/AiMatchHeader';
import SearchVolume from '@/components/SearchTerms/SearchVolume';
import { formatEmissions } from '@/components/PageWeight/pageWeightFormat';

// Column format constants
const FORMATS = {
	PERCENTAGE: 'percentage',
	TIME: 'time',
	COUNTRY: 'country',
	CONTINENT: 'continent',
	URL: 'url',
	TEXT: 'text',
	CO2: 'co2',
	FILESIZE: 'filesize',
	INTEGER: 'integer',
	REFERRER: 'referrer',
	FLOAT: 'float',
	CURRENCY: 'currency',
	SEARCH_RESULTS: 'search_results',
	AI_MATCH: 'ai_match',
	SEARCH_VOLUME: 'search_volume',
	STRING: 'string',
	EXTERNAL_LINK: 'external_link',
	FORM_TITLE: 'form_title',
	SOURCE_CATEGORY: 'source_category',
	SOURCE: 'source'
};

export const getSourceCategoryMeta = ( key ) => {
	const localized = window.burst_settings?.source_categories?.[ key ];
	if ( localized ) {
		return localized;
	}

	const defaults = {
		search: {
			label: __( 'Search', 'burst-statistics' ),
			color: 'var(--color-blue-500)'
		},
		social: {
			label: __( 'Social', 'burst-statistics' ),
			color: 'var(--color-yellow-500)'
		},
		referral: {
			label: __( 'Referral', 'burst-statistics' ),
			color: 'var(--color-orange-500)'
		},
		aiReferral: {
			label: __( 'AI referral', 'burst-statistics' ),
			color: 'var(--color-primary-500)'
		},
		paid: {
			label: __( 'Paid', 'burst-statistics' ),
			color: 'var(--color-red-500)'
		},
		email: {
			label: __( 'Email', 'burst-statistics' ),
			color: 'var(--color-green-500)'
		},
		direct: {
			label: __( 'Direct / unknown', 'burst-statistics' ),
			color: 'var(--color-gray-500)'
		}
	};

	return defaults[ key ] || {
		label: key || __( 'Unknown', 'burst-statistics' ),
		color: 'var(--color-gray-500)'
	};
};

// Memoized filter components - created once, reused everywhere
const MemoizedClickToFilter = memo( ClickToFilter );

const CountryFilter = memo( ({ value }) => (
	<MemoizedClickToFilter filter="country_code" filterValue={value}>
		<Flag country={value} countryNiceName={getCountryName( value )} />
	</MemoizedClickToFilter>
) );

CountryFilter.displayName = 'CountryFilter';

const ContinentFilter = memo( ({ value, row }) => (
	<MemoizedClickToFilter filter="continent_code" filterValue={value}>
		{getContinentName( value, row?.country_code )}
	</MemoizedClickToFilter>
) );

ContinentFilter.displayName = 'ContinentFilter';

const UrlFilter = memo( ({ value, row }) => (
	<MemoizedClickToFilter filter="page_url" filterValue={value} row={row}>
		{safeDecodeURI( value )}
    </MemoizedClickToFilter>
) );

UrlFilter.displayName = 'UrlFilter';

// Location text fields where an unresolved value renders as "Unknown".
const LOCATION_TEXT_FIELDS = [ 'state', 'city' ];

/**
 * Whether a location text value is unresolved and renders as "Unknown".
 *
 * @param {*} value The city/state value.
 * @return {boolean} True when the value is empty or the literal 'Unknown'.
 */
const isEmptyLocationValue = ( value ) => ! value || 'Unknown' === value;

/**
 * Whether a row represents an unresolved location: any city/state field it
 * carries is empty, so it renders as "Unknown". One such row aggregates many
 * different unresolved locations.
 *
 * @param {Object} row Datatable row.
 * @return {boolean} True when the row has an unresolved city/state field.
 */
export const isUnknownLocationRow = ( row ) =>
	LOCATION_TEXT_FIELDS.some(
		( field ) => field in row && isEmptyLocationValue( row[field])
	);

// fallow-ignore-next-line complexity
const TextFilter = memo( ({ filter, value }) => {
	const isEmptyLocation =
		LOCATION_TEXT_FIELDS.includes( filter ) && isEmptyLocationValue( value );

	if ( isEmptyLocation ) {
		return (
			<HelpTooltip
				content={ __(
					'Burst resolves visitor IP addresses using MaxMind GeoLite2 databases on your server. Certain IPs (such as local networks, VPNs, or unassigned ranges) cannot be resolved and are categorized as Unknown.',
					'burst-statistics'
				) }
			>
				<span className="inline-flex items-center gap-1.5 text-text-gray cursor-help">
					<span>{ __( 'Unknown', 'burst-statistics' ) }</span>
					<Icon
						name="help"
						size={14}
						color="blue"
						className="bg-blue-50 rounded-full shrink-0"
					/>
				</span>
			</HelpTooltip>
		);
	}

	return (
		<MemoizedClickToFilter filter={filter} filterValue={value}>
			{value}
		</MemoizedClickToFilter>
	);
});

TextFilter.displayName = 'TextFilter';

const ReferrerFilter = memo( ({ value }) => (
	<MemoizedClickToFilter filter="referrer" filterValue={value}>
		{safeDecodeURI( value )}
	</MemoizedClickToFilter>
) );

ReferrerFilter.displayName = 'ReferrerFilter';

const SourceFilter = memo( ({ value }) => (
	<MemoizedClickToFilter filter="source" filterValue={value}>
		{value}
	</MemoizedClickToFilter>
) );

SourceFilter.displayName = 'SourceFilter';

const SourceCategoryFilter = memo( ({ value }) => {
	const key = String( value || '' );
	const meta = getSourceCategoryMeta( key );
	return (
		<MemoizedClickToFilter filter="source_category" filterValue={key}>
			<span className="inline-flex items-center gap-2">
				<span
					className="inline-block h-2.5 w-2.5 rounded-full"
					style={{ backgroundColor: meta.color }}
				/>
				<span>{ meta.label }</span>
			</span>
		</MemoizedClickToFilter>
	);
});

SourceCategoryFilter.displayName = 'SourceCategoryFilter';

/**
 * Renders the "Results" cell for the search-terms datatable.
 *
 * Zero results are highlighted with a warning icon so they stand out
 * immediately. Non-zero values are rendered as a link that opens the live
 * site-search results page in a new tab.
 */
const SearchResultsCell = memo( ({ value, term }) => {
	if ( ! value || 0 === parseInt( value, 10 ) ) {
		return (
			<span className="inline-flex items-center gap-1 text-red font-medium">
				<Icon name="warning-triangle" size={ 13 } color="red" />
				{ __( 'None', 'burst-statistics' ) }
			</span>
		);
	}

	const siteUrl =
		window.burst_settings?.site_url?.replace( /\/$/, '' ) ??
		window.location.origin;
	const searchUrl = `${ siteUrl }/?s=${ encodeURIComponent( term ?? '' ) }`;

	return (
		<a
			href={ searchUrl }
			target="_blank"
			rel="noopener noreferrer"
			className="inline-flex items-center gap-1 text-text-black font-medium hover:text-blue-600 transition-colors"
			title={ __( 'View search results', 'burst-statistics' ) }
		>
			{ formatNumber( parseInt( value, 10 ), 0, false ) }
			<Icon name="external-link" size={ 11 } color="gray" />
		</a>
	);
});

SearchResultsCell.displayName = 'SearchResultsCell';

// fallow-ignore-next-line complexity
const CurrencyValue = memo( ({ value }) => {
	const exactValue = value?.value || 0;

	if ( ! value || ! value?.currency || isNaN( exactValue ) ) {
		return '';
	}

	const compactValue = formatCurrencyCompact( value.currency, exactValue );
	let tooltipValue = false;

	if ( 1000 < exactValue ) {
		tooltipValue = formatCurrency( value.currency, exactValue );
	}

	if ( ! tooltipValue ) {
		return compactValue;
	}

	return (
		<HelpTooltip content={tooltipValue} delayDuration={1000}>
			{compactValue}
		</HelpTooltip>
	);
});

CurrencyValue.displayName = 'CurrencyValue';

/**
 * Registry of column formatters - easily extensible
 * @type {Object<string, function>}
 */
const COLUMN_FORMATTERS = {
	[FORMATS.PERCENTAGE]: ( value ) => formatPercentage( value ),
	[FORMATS.TIME]: ( value ) => formatTime( value ),
	[FORMATS.INTEGER]: ( value ) => parseInt( value, 10 ),
	[FORMATS.COUNTRY]: ( value ) => {
		if ( ! value || '' === value ) {
			return __( 'Not set', 'burst-statistics' );
		}
		return <CountryFilter value={value} />;
	},
	[FORMATS.CONTINENT]: ( value, _columnId, row ) => <ContinentFilter value={value} row={row} />,
	[FORMATS.URL]: ( value, columnId, row ) => <UrlFilter filter={columnId} value={value} row={row} />,
	[FORMATS.TEXT]: ( value, columnId, row ) => <TextFilter filter={columnId} value={value} row={row} />,
	[FORMATS.CO2]: ( value ) => (
		isUnmeasuredValue( value ) ? '—' : formatEmissions( Number( value ) )
	),
	[FORMATS.FILESIZE]: ( value ) => (
		isUnmeasuredValue( value ) ? '—' : formatFileSize( Number( value ) )
	),
	[FORMATS.REFERRER]: ( value ) => <ReferrerFilter value={value} />,
	[FORMATS.FLOAT]: ( value ) => parseFloat( value ),
	[FORMATS.CURRENCY]: ( value ) => <CurrencyValue value={value} />,
	[FORMATS.SEARCH_RESULTS]: ( value, _columnId, row ) => (
		<SearchResultsCell value={value} term={ row?.term } />
	),
	[FORMATS.AI_MATCH]: ( _value, _columnId, row ) => <AiMatchCell row={ row } />,
	[FORMATS.SEARCH_VOLUME]: ( value, _columnId, row ) => (
		<SearchVolume volume={ parseInt( value, 10 ) } aiShown={ parseInt( row?.ai_shown ?? 0, 10 ) } />
	),
	[FORMATS.STRING]: ( value ) => value,
	[FORMATS.SOURCE_CATEGORY]: ( value ) => <SourceCategoryFilter value={value} />,
	[FORMATS.SOURCE]: ( value ) => <SourceFilter value={value} />,
	[FORMATS.EXTERNAL_LINK]: ( value ) => {
		let display = value;
		try {
			const parsed = new URL( value );
			display = parsed.hostname + ( '/' !== parsed.pathname ? parsed.pathname : '' );
		} catch {

			// Fall back to the raw URL if parsing fails.
		}

		return (
			<a
				href={ value }
				target="_blank"
				rel="noopener noreferrer"
				className="inline-flex items-center gap-1 text-text-black hover:text-blue-600 transition-colors"
				title={ value }
			>
				<span>{ truncateMiddle( display, 44 ) }</span>
				<Icon name="external-link" size={ 11 } color="gray" className="shrink-0" />
			</a>
		);
	},
	[FORMATS.FORM_TITLE]: ( value, _columnId, row ) => {
		const submissionsUrl = row?.submissions_url;
		const providerLabel = row?.form_provider_label;

		const titleContent = submissionsUrl ? (
			<a
				href={ submissionsUrl }
				target="_blank"
				rel="noopener noreferrer"
				className="inline-flex items-center gap-1 text-text-black hover:text-blue-600 transition-colors font-medium min-w-0"
				title={ value }
			>
				<span className="truncate">{ value }</span>
				<Icon name="external-link" size={ 11 } color="gray" className="shrink-0" />
			</a>
		) : (
			<span
				className="block truncate font-medium text-text-black"
				title={ value }
			>
				{ value }
			</span>
		);

		return (
			<span className="flex flex-col min-w-0">
				{ titleContent }
				{ providerLabel && (
					<span className="text-xs text-text-gray truncate">
						{ providerLabel }
					</span>
				) }
			</span>
		);
	}
};

/**
 * Page weight is sampled, so a page Burst has not measured yet has no value at
 * all. That is different from a measured zero and is shown as such.
 * @param {*} value - The raw cell value.
 * @returns {boolean} Whether the value is missing rather than zero.
 */
const isUnmeasuredValue = ( value ) =>
	null === value || undefined === value || '' === value;

/**
 * Unified sorting function that handles all data types
 * @param {string} columnId - The column identifier
 * @param {string} format - The column format type
 * @returns {function} Sort comparison function
 */
const createSortFunction = ( columnId, format ) => {
	const isNumeric = [
		FORMATS.PERCENTAGE,
		FORMATS.TIME,
		FORMATS.CO2,
		FORMATS.FILESIZE,
		FORMATS.INTEGER,
		FORMATS.FLOAT,
		FORMATS.AI_MATCH,
		FORMATS.SEARCH_VOLUME
	].includes( format );

	const isCurrency = format === FORMATS.CURRENCY;

	// fallow-ignore-next-line complexity
	return ( rowA, rowB ) => {
		const valueA = rowA[columnId];
		const valueB = rowB[columnId];

		// Handle null/undefined values consistently
		if ( null == valueA && null == valueB ) {
			return 0;
		}
		if ( null == valueA ) {
			return 1;
		}
		if ( null == valueB ) {
			return -1;
		}

		// --- CURRENCY SORTING ---
		if ( isCurrency ) {
			const amountA = 'object' === typeof valueA ? parseFloat( valueA.value ) : parseFloat( valueA );
			const amountB = 'object' === typeof valueB ? parseFloat( valueB.value ) : parseFloat( valueB );

			if ( isNaN( amountA ) && isNaN( amountB ) ) {
				return 0;
			}
			if ( isNaN( amountA ) ) {
				return 1;
			}
			if ( isNaN( amountB ) ) {
				return -1;
			}

			return amountA - amountB;
		}

		// --- NUMERIC SORTING ---
		if ( isNumeric ) {
			const numA = parseFloat( valueA );
			const numB = parseFloat( valueB );

			if ( isNaN( numA ) && isNaN( numB ) ) {
				return 0;
			}
			if ( isNaN( numA ) ) {
				return 1;
			}
			if ( isNaN( numB ) ) {
				return -1;
			}

			return numA - numB;
		}

		return String( valueA ).toLowerCase().localeCompare( String( valueB ).toLowerCase() );
	};
};

// fallow-ignore-next-line complexity
const addABTestIcon = ( content, row ) => {
	if ( ! row.is_ab_test ) {
		return content;
	}

	let name;
	let color;
	let tooltip;
	let styleClass = '';

	if ( 'no_winner' === row.significant ) {
		tooltip = __( 'The test resulted in a tie. More hits might still result in a winner, but the difference will probably be small.', 'burst-statistics' );
		color = 'gold';
		name = 'scale';
		styleClass = 'text-yellow-500 font-medium';
	} else if ( 'still_running' === row.significant ) {
		tooltip = __( 'Not enough data yet to declare a winner or tie.', 'burst-statistics' );
		color = 'gray';
		name = 'hourglass';
		styleClass = 'text-text-gray';
	} else if ( row.winner ) {
		tooltip = __( 'Winner of the A/B test with a probability of >95%.', 'burst-statistics' );
		color = 'gold';
		name = 'trophy';
		styleClass = 'text-primary font-semibold';
	} else {
		tooltip = __( 'Least performant version of the A/B test with a probability of >95%.', 'burst-statistics' );
		color = 'gray';
		name = 'frown';
		styleClass = 'text-text-gray';
	}

	return (
		<span
			data-tour="ab-testing-badge"
			className={`inline-flex items-center gap-1.5 ${styleClass}`}
		>
			<Icon name={name} color={color} tooltip={tooltip} size={15} />
			<span>{content}</span>
		</span>
	);
};

/**
 * Creates a cell formatter function for a specific column
 * @param {string} format - The column format type
 * @param {string} columnId - The column identifier
 * @returns {function} Cell formatter function
 */
const createCellFormatter = ( format, columnId ) => {
	const formatter = COLUMN_FORMATTERS[format];

	if ( ! formatter ) {
		console.warn( `Unknown column format: ${format}. Using default text formatter.` );
		return ( row ) => row[columnId] || '';
	}

	// fallow-ignore-next-line complexity
	return ( row ) => {
		try {
			const value = row[columnId] ?? '';
			if ( format === FORMATS.PERCENTAGE && ( null === row[columnId] || undefined === row[columnId] || '' === row[columnId]) ) {
				return __( 'N/A', 'burst-statistics' );
			}
			const formatted = formatter( value, columnId, row );

			// Add a-b test icon when conversion_rate or conversions column are present, but not both.
			if (
				( 'conversion_rate' === columnId ) ||
				( 'sales_conversion_rate' === columnId ) ||
				( 'conversions' === columnId && ! ( 'conversion_rate' in row ) )
			) {
				return addABTestIcon( formatted, row );
			}

			return formatted;
		} catch ( error ) {
			console.error( `Error formatting cell value for column ${columnId}:`, error );
			return row[columnId] || '';
		}
	};
};

/**
 * Transforms a single column configuration
 * @param {Object} column - Column definition from API
 * @param {Object} columnOptions - Column configuration options
 * @returns {Object} Transformed column for data table
 */
const transformColumn = ( column, columnOptions ) => {
	const options = columnOptions[column.id];

	// Return original column if no options configured
	if ( ! options ) {
		return column;
	}

	const format = options.format || FORMATS.INTEGER;
	const align = options.align || 'left';

	const transformedColumn = {
		...column,
		selector: ( row ) => row[column.id],
		right: 'left' !== align,
		sortFunction: createSortFunction( column.id, format ),
		cell: createCellFormatter( format, column.id )
	};

	// The AI match column carries its own header and needs room for the page title.
	if ( FORMATS.AI_MATCH === format ) {
		transformedColumn.name = <AiMatchHeader />;
		transformedColumn.minWidth = '220px';
		transformedColumn.grow = 2;
	}

	return transformedColumn;
};

/**
 * Validates API response structure
 * @param {*} response - API response to validate
 * @throws {Error} If response is invalid
 */
const validateResponse = ( response ) => {
	if ( ! response || 'object' !== typeof response ) {
		throw new Error( 'Invalid response: expected object' );
	}

	if ( ! Array.isArray( response.columns ) ) {
		throw new Error( 'Invalid response: columns must be an array' );
	}

	if ( ! Array.isArray( response.data ) ) {
		throw new Error( 'Invalid response: data must be an array' );
	}
};

/**
 * Transforms API response data for data table consumption
 * @param {Object} response - Raw API response
 * @param {Object} columnOptions - Column configuration options
 * @returns {Object} Transformed data with columns and data arrays
 */
const transformDataTableData = ( response, columnOptions ) => {
	try {
		validateResponse( response );

		return {
			columns: response.columns.map( column => transformColumn( column, columnOptions ) ),
			data: [ ...response.data ],
			...( response.campaign_links_meta ? { campaignLinksMeta: response.campaign_links_meta } : {})
		};
	} catch ( error ) {
		console.error( 'Data transformation error:', error );
		return {
			columns: [],
			data: [],
			error: error.message
		};
	}
};

/**
 * Validates input parameters for data fetching
 * @param {Object} params - Input parameters
 * @throws {Error} If required parameters are missing
 */
// fallow-ignore-next-line complexity
const validateParams = ({ startDate, endDate, range, columnsOptions }) => {
	if ( ! startDate || ! endDate || ! range ) {
		throw new Error( 'Missing required parameters: startDate, endDate, range' );
	}

	if ( ! columnsOptions || 'object' !== typeof columnsOptions ) {
		throw new Error( 'Missing or invalid columnsOptions parameter' );
	}
};

/**
 * Fetches and transforms data table data
 * @param {Object} params - Request parameters
 * @param {string} params.startDate - Start date for data range
 * @param {string} params.endDate - End date for data range
 * @param {string} params.range - Date range identifier
 * @param {Object} params.args - Additional query arguments
 * @param {Object} params.columnsOptions - Column configuration options
 *
 * @returns {Promise<Object>} Transformed data table data
 */
const getDataTableData = async( params ) => {
	try {
		validateParams( params );

		const { startDate, endDate, range, args, columnsOptions, type } = params;

		const isEcommerce = 'ecommerce-datatable' === type;
		const response = await getDatatableData( args.id, isEcommerce, startDate, endDate, range, args );
		const data = response?.data;

		if ( ! data ) {
			throw new Error( 'No data received from API' );
		}

		// Transform data for table consumption.
		return transformDataTableData( data, columnsOptions );

	} catch ( error ) {
		console.error( 'Error fetching data table data:', error );

		return {
			columns: [],
			data: [],
			error: error.message
		};
	}
};

export {
	FORMATS,
	COLUMN_FORMATTERS
};

export default getDataTableData;
