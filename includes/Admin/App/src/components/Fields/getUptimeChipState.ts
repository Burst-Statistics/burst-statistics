export type UptimeChipState = 'pending' | 'confirmed' | 'paused' | 'unregistered' | 'unsaved' | string;

interface ChipContext {

	/** Normalized address => state, as the uptime service reports it. */
	serverMap: Map<string, string>;

	/** Normalized saved addresses. */
	savedRecipients: string[];

	/** Whether monitoring is saved as on. */
	isSavedEnabled: boolean;

	/** Whether the Pro licence expired. */
	isExpired: boolean;
}

/**
 * State of an address the uptime service does not know: saved but gone from it (unsubscribed), or not saved yet.
 *
 * @param {string}   normalized      Lowercase, trimmed address.
 * @param {string[]} savedRecipients Normalized saved addresses.
 * @param {boolean}  isSavedEnabled  Whether monitoring is saved as on.
 * @return {UptimeChipState} 'unregistered' or 'unsaved'.
 */
const getUnknownState = ( normalized: string, savedRecipients: string[], isSavedEnabled: boolean ): UptimeChipState => (
	isSavedEnabled && savedRecipients.includes( normalized ) ? 'unregistered' : 'unsaved'
);

/**
 * State of one uptime recipient chip.
 *
 * @param {string}      address The address as typed.
 * @param {number}      index   Position in the list; the first address is the primary one.
 * @param {ChipContext} context What the chip state depends on.
 * @return {UptimeChipState} Chip state.
 */
export const getChipState = ( address: string, index: number, { serverMap, savedRecipients, isSavedEnabled, isExpired }: ChipContext ): UptimeChipState => {

	// An expired licence pauses every address but the first.
	if ( isExpired && 0 < index ) {
		return 'paused';
	}
	const normalized = address.toLowerCase().trim();
	return serverMap.get( normalized ) ?? getUnknownState( normalized, savedRecipients, isSavedEnabled );
};
