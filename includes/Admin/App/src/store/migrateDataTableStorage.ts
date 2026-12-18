/**
 * The persisted part of the datatable store that the migration touches.
 */
interface PersistedDataTableState {
	columns?: Record<string, string[]>;
	knownColumns?: Record<string, string[]>;
	[key: string]: unknown;
}

/**
 * The version of the persisted datatable store. Bump it together with a step in
 * `migrateDataTableStorage()` when saved selections must change after an update.
 */
export const DATATABLE_STORAGE_VERSION = 1;

/**
 * The Referrers selections that earlier versions saved on their own, without
 * the user choosing them: the table saved its default columns whenever another
 * table was opened in the same block. Keyed by preference key.
 */
const AUTO_SAVED_REFERRER_SELECTIONS: Record<string, string[][]> = {
	referrers: [
		[ 'referrer', 'visitors', 'bounce_rate', 'conversions' ],
		[ 'referrer', 'visitors', 'bounce_rate', 'sales', 'revenue' ]
	],
	goal_referrers: [
		[ 'referrer', 'conversions', 'conversion_rate' ]
	]
};

/**
 * Whether two column lists hold the same columns, in any order.
 *
 * @param {string[]} a First column list.
 * @param {string[]} b Second column list.
 * @return {boolean} True when both hold the same columns.
 */
const hasSameColumns = ( a: string[], b: string[]): boolean =>
	a.length === b.length && a.every( ( column ) => b.includes( column ) );

/**
 * Version 1: Source became the default first column of the Referrers table.
 * A selection that only holds the old defaults was saved automatically, so it
 * is removed and the table falls back to the new, license-aware defaults. A
 * selection the user changed is kept.
 *
 * @param {PersistedDataTableState} state The persisted state.
 * @return {PersistedDataTableState} The state without auto-saved Referrers selections.
 */
const dropAutoSavedReferrerSelections = ( state: PersistedDataTableState ): PersistedDataTableState => {
	const columns = { ...( state.columns ?? {}) };
	const knownColumns = { ...( state.knownColumns ?? {}) };

	Object.entries( AUTO_SAVED_REFERRER_SELECTIONS ).forEach( ([ key, selections ]) => {
		const saved = columns[key];
		if ( ! Array.isArray( saved ) || ! selections.some( ( selection ) => hasSameColumns( saved, selection ) ) ) {
			return;
		}

		delete columns[key];
		delete knownColumns[key];
	});

	return { ...state, columns, knownColumns };
};

/**
 * Migrate the persisted datatable store to the current version.
 *
 * @param {unknown} persistedState The state read from localStorage.
 * @param {number}  version        The version it was saved with.
 * @return {PersistedDataTableState} The migrated state.
 */
export const migrateDataTableStorage = ( persistedState: unknown, version: number ): PersistedDataTableState => {
	let state = ( persistedState && 'object' === typeof persistedState ? persistedState : {}) as PersistedDataTableState;

	if ( 1 > version ) {
		state = dropAutoSavedReferrerSelections( state );
	}

	return state;
};
