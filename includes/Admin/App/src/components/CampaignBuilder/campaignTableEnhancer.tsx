import React from 'react';
import { __ } from '@wordpress/i18n';
import { buildCampaignRowKey, buildCampaignUrl } from './campaignUrl';
import { CampaignRowCopyButton } from './CampaignRowCopyButton';
import { resolveSiteHomeBase } from './popoverPosition';

export interface CampaignLinksMeta {
	created_total_count?: number;
	new_keys?: Record<string, boolean>;
	row_links?: Record<string, { url?: string; post_id?: number; preset?: string }>;
}

interface DataTableColumn {
	id: string;
	name?: React.ReactNode;
	cell?: ( row: Record<string, unknown> ) => React.ReactNode;
	[key: string]: unknown;
}

const METRIC_PLACEHOLDER_COLS = [
	'bounce_rate',
	'conversions',
	'conversion_rate',
	'sales',
	'revenue',
	'sales_conversion_rate',
	'page_value'
];

/**
 * Read the first non-nullish property value from a table row as string.
 *
 * @param {Record<string, unknown>} row  - Table row object.
 * @param {string[]}                keys - Ordered property names to try.
 * @return {string} String value or empty string.
 */
function readRowField( row: Record<string, unknown>, ...keys: string[]): string {
	for ( const key of keys ) {
		const value = row[key];
		if ( null !== value && undefined !== value ) {
			return String( value );
		}
	}
	return '';
}

/**
 * Read a field value only when its corresponding column is active in the table.
 *
 * @param {Record<string, unknown>} row           - Table row object.
 * @param {string[]}                activeColumns - Currently visible column IDs.
 * @param {string}                  columnId      - Column ID to check.
 * @param {string[]}                keys          - Property keys to read.
 * @return {string} Field value or empty string.
 */
function readActiveField(
	row: Record<string, unknown>,
	activeColumns: string[],
	columnId: string,
	...keys: string[]
): string {
	return activeColumns.includes( columnId ) ? readRowField( row, ...keys ) : '';
}

/**
 * Resolve composite key matching PHP Campaign_Builder::build_row_key_for_metrics.
 *
 * @param {Record<string, unknown>} row           - Table row.
 * @param {string[]}                activeColumns - Currently displayed column IDs.
 * @return {string} Composite lookup key.
 */
function resolveCampaignRowKey( row: Record<string, unknown>, activeColumns: string[]): string {
	return buildCampaignRowKey({
		campaign: readActiveField( row, activeColumns, 'campaign', 'campaign' ),
		source: readActiveField( row, activeColumns, 'utm_source', 'utm_source', 'source' ),
		medium: readActiveField( row, activeColumns, 'medium', 'medium' ),
		term: readActiveField( row, activeColumns, 'term', 'term' ),
		content: readActiveField( row, activeColumns, 'content', 'content' )
	});
}

/**
 * Determine whether a row represents an unvisited created link with zero hits in range.
 *
 * @param {Record<string, unknown>} row           - Table row.
 * @param {string[]}                activeColumns - Selected column IDs.
 * @param {CampaignLinksMeta|null}  meta          - Datatable campaign links metadata.
 * @return {boolean} True when row has zero visits and was injected from saved links.
 */
function isWaitingNewRow(
	row: Record<string, unknown>,
	activeColumns: string[],
	meta: CampaignLinksMeta | null
): boolean {
	if ( ! meta?.new_keys ) {
		return false;
	}
	const key = resolveCampaignRowKey( row, activeColumns );
	return Boolean( meta.new_keys[key]) && 0 === Number( row.visitors || 0 );
}

/**
 * Resolve the copyable full URL for any row in the Campaigns datatable.
 *
 * @param {Record<string, unknown>} row           - Table row.
 * @param {string[]}                activeColumns - Selected column IDs.
 * @param {CampaignLinksMeta|null}  meta          - Saved link URL metadata.
 * @return {string} Full campaign URL.
 */
function resolveRowCopyUrl(
	row: Record<string, unknown>,
	activeColumns: string[],
	meta: CampaignLinksMeta | null
): string {
	const key = resolveCampaignRowKey( row, activeColumns );
	const storedUrl = meta?.row_links?.[key]?.url;
	if ( storedUrl ) {
		return storedUrl;
	}
	const homeBase = resolveSiteHomeBase();
	return buildCampaignUrl( homeBase, {
		campaign: readRowField( row, 'campaign' ),
		source: readRowField( row, 'utm_source', 'source' ),
		medium: readRowField( row, 'medium' ),
		term: readRowField( row, 'term' ),
		content: readRowField( row, 'content' )
	});
}

/**
 * Enhance Campaigns datatable columns with NEW badges, waiting state text, and row Copy buttons.
 *
 * @param {DataTableColumn[]}       columns       - Sorted datatable columns.
 * @param {string[]}                activeColumns - Visible column IDs.
 * @param {CampaignLinksMeta|null}  meta          - Saved campaign link metadata.
 * @return {DataTableColumn[]} Enhanced columns.
 */
export function enhanceCampaignsColumns(
	columns: DataTableColumn[],
	activeColumns: string[],
	meta: CampaignLinksMeta | null
): DataTableColumn[] {
	const updated = columns.map( ( col ): DataTableColumn => {
		const originalCell = col.cell;

		if ( 'campaign' === col.id ) {
			return {
				...col,
				cell: ( row ) => {
					const rendered = originalCell ? originalCell( row ) : String( row.campaign ?? '' );
					if ( ! isWaitingNewRow( row, activeColumns, meta ) ) {
						return rendered;
					}
					return (
						<div className="inline-flex min-w-0 items-center gap-2">
							{ rendered }
							<span className="inline-flex h-[18px] shrink-0 items-center rounded-full border border-yellow-400 bg-yellow-50 px-1.5 text-[10px] font-bold tracking-wide text-yellow-950 uppercase">
								{ __( 'New', 'burst-statistics' ) }
							</span>
						</div>
					);
				}
			};
		}

		if ( 'visitors' === col.id ) {
			return {
				...col,
				cell: ( row ) => {
					if ( isWaitingNewRow( row, activeColumns, meta ) ) {
						return (
							<span className="whitespace-nowrap text-sm font-normal text-text-gray">
								{ __( 'Waiting for the first visit', 'burst-statistics' ) }
							</span>
						);
					}
					return originalCell ? originalCell( row ) : String( row.visitors ?? 0 );
				}
			};
		}

		if ( METRIC_PLACEHOLDER_COLS.includes( col.id ) ) {
			return {
				...col,
				cell: ( row ) => {
					if ( isWaitingNewRow( row, activeColumns, meta ) ) {
						return <span className="text-text-gray-light">—</span>;
					}
					return originalCell ? originalCell( row ) : String( row[col.id] ?? '' );
				}
			};
		}

		return col;
	});

	updated.push({
		id: '__campaign_copy',
		name: '',
		width: '52px',
		right: true,
		sortable: false,
		allowOverflow: true,
		cell: ( row: Record<string, unknown> ) => (
			<CampaignRowCopyButton
				url={ resolveRowCopyUrl( row, activeColumns, meta ) }
				label={ readRowField( row, 'utm_source', 'source', 'campaign' ) || __( 'campaign', 'burst-statistics' ) }
			/>
		)
	});

	return updated;
}
