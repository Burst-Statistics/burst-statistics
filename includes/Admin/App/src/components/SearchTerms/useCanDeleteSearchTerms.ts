import { useCanManageDashboard } from '@/hooks/useCanManageDashboard';

/**
 * Whether the visitor may delete search terms. The tour shows example terms, which
 * must not delete real ones with the same text.
 *
 * @return {boolean} True for users who can manage Burst, outside share links and the tour.
 */
export function useCanDeleteSearchTerms(): boolean {
	return useCanManageDashboard();
}
