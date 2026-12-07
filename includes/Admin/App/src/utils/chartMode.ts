/** Chart modes of the Sales and Subscriptions charts. */
export type ChartMode = 'revenue' | 'sales';

/** Mode used when none, or an unknown one, is stored. */
export const DEFAULT_CHART_MODE: ChartMode = 'revenue';

/**
 * Normalize a chart mode, falling back to the default for unknown values.
 *
 * @param {string} chartMode Raw chart mode.
 * @return {ChartMode} Either 'revenue' or 'sales'.
 */
export const normalizeChartMode = ( chartMode: string ): ChartMode => {
	return 'sales' === chartMode ? 'sales' : DEFAULT_CHART_MODE;
};
