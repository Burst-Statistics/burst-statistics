/**
 * Whether the product tour is active.
 *
 * Reads the check that useTourStore puts on the window instead of importing
 * the store, because the dashboard widget also loads this file through api.js.
 *
 * @return {boolean} True when the tour is active.
 */
export const isTourActive = (): boolean => {
	if ( 'undefined' === typeof window ) {
		return false;
	}

	const { __burst_is_tour_active: storeCheck } = window as unknown as { __burst_is_tour_active?: () => boolean };
	if ( 'function' === typeof storeCheck ) {
		return storeCheck();
	}
	return new URLSearchParams( window.location.search ).has( 'tour' );
};
