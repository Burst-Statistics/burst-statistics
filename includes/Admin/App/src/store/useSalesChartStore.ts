import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import { type ChartMode, DEFAULT_CHART_MODE, normalizeChartMode } from '@/utils/chartMode';

interface SalesChartState {
	chartMode: ChartMode;
	showComparison: boolean;
	showForecast: boolean;
	setChartMode: ( chartMode: string ) => void;
	toggleComparison: () => void;
	toggleForecast: () => void;
}

/**
 * Zustand store for the Sales tab sales-over-time chart.
 * Persists the chart mode and the comparison/forecast toggles to localStorage
 * so the user's view is remembered across sessions.
 */
export const useSalesChartStore = create<SalesChartState>()(
	persist(
		( set ) => ({
			chartMode: DEFAULT_CHART_MODE,
			showComparison: false,
			showForecast: false,
			setChartMode: ( chartMode ) => {
				set({ chartMode: normalizeChartMode( chartMode ) });
			},
			toggleComparison: () => {
				set( ( state ) => ({ showComparison: ! state.showComparison }) );
			},
			toggleForecast: () => {
				set( ( state ) => ({ showForecast: ! state.showForecast }) );
			}
		}),
		{
			name: 'burst-sales-chart-storage',
			partialize: ( state ) => ({
				chartMode: state.chartMode,
				showComparison: state.showComparison,
				showForecast: state.showForecast
			})
		}
	)
);
