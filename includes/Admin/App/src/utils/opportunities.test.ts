import assert from 'node:assert/strict';
import test from 'node:test';
import {
	getOpportunityItemKey,
	getOpportunitySource,
	removeOpportunityByKey,
	sortOpportunitiesByPriority,
	type OpportunityItem
} from './opportunities';

test( 'sortOpportunitiesByPriority places critical, recommended, opportunity, then unknown tiers', () => {
	const items: OpportunityItem[] = [
		{
			key: 'unknown_type',
			source: 'ai',
			type: 'unexpected',
			title: 'Unknown tier',
			message: 'msg',
			recommendation: 'rec'
		},
		{
			key: 'ai_low',
			source: 'ai',
			type: 'opportunity',
			title: 'Low AI',
			message: 'msg',
			recommendation: 'rec'
		},
		{
			key: 'sales_rec',
			source: 'sales',
			type: 'recommended',
			title: 'Rec Sales',
			message: 'msg',
			recommendation: 'rec'
		},
		{
			key: 'ai_crit',
			source: 'ai',
			type: 'critical',
			title: 'Crit AI',
			message: 'msg',
			recommendation: 'rec'
		},
		{
			key: 'sales_crit',
			source: 'sales',
			type: 'critical',
			title: 'Crit Sales',
			message: 'msg',
			recommendation: 'rec'
		},
		{
			key: 'ai_rec',
			source: 'ai',
			type: 'recommended',
			title: 'Rec AI',
			message: 'msg',
			recommendation: 'rec'
		}
	];

	const sorted = sortOpportunitiesByPriority( items );

	assert.deepStrictEqual(
		sorted.map( ( item ) => getOpportunityItemKey( item ) ),
		[
			'ai:ai_crit',
			'sales:sales_crit',
			'sales:sales_rec',
			'ai:ai_rec',
			'ai:ai_low',
			'ai:unknown_type'
		]
	);

	// Does not mutate the original array.
	assert.strictEqual( items[ 0 ].key, 'unknown_type' );
});

test( 'getOpportunitySource defaults to sales when source is omitted', () => {
	assert.strictEqual( getOpportunitySource({ source: 'ai' }), 'ai' );
	assert.strictEqual( getOpportunitySource({ source: 'sales' }), 'sales' );
	assert.strictEqual( getOpportunitySource({}), 'sales' );
});

test( 'removeOpportunityByKey removes only matching key and source', () => {
	const items: OpportunityItem[] = [
		{
			key: 'shared_key',
			source: 'sales',
			type: 'critical',
			title: 'Sales card',
			message: 'msg',
			recommendation: 'rec'
		},
		{
			key: 'shared_key',
			source: 'ai',
			type: 'recommended',
			title: 'AI card',
			message: 'msg',
			recommendation: 'rec'
		}
	];

	const afterDismissAi = removeOpportunityByKey( items, 'shared_key', 'ai' );
	assert.deepStrictEqual(
		afterDismissAi.map( ( item ) => getOpportunityItemKey( item ) ),
		[ 'sales:shared_key' ]
	);

	const afterSnoozeSales = removeOpportunityByKey( afterDismissAi, 'shared_key', 'sales' );
	assert.strictEqual( afterSnoozeSales.length, 0 );
});
