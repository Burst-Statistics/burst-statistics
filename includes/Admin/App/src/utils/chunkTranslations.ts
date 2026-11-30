import { setLocaleData } from '@wordpress/i18n';

type LocaleData = Record<string, unknown> & { ''?: Record<string, unknown> };

/**
 * Reads the `burst-statistics` locale data from one JED JSON translation file.
 *
 * @param {string} translationsString JED JSON string.
 * @return {LocaleData | null} The locale data, or null when the file is corrupt or empty.
 */
function parseLocaleData( translationsString: string ): LocaleData | null {
	try {
		const data = JSON.parse( translationsString ).locale_data || {};
		return data['burst-statistics'] || data.messages || null;
	} catch {

		// A corrupt translation file (or a JSON null) must not stop the dashboard from loading.
		return null;
	}
}

/**
 * Registers the translations of the code-split chunks with `@wordpress/i18n`.
 *
 * WordPress only loads the JSON translations of the entry file, so the PHP side
 * passes the chunk translations along as `burst_settings.json_translations`.
 * They must be registered before any module that calls `__()` while it loads
 * (label maps, memoized defaults) runs, or those strings stay in English.
 *
 * Side effect: merges the locale data into the `burst-statistics` domain.
 *
 * @param {string[]} jsonTranslations JED JSON strings, one per chunk.
 * @return {void}
 */
export function applyChunkTranslations( jsonTranslations: string[] | undefined ): void {
	if ( ! Array.isArray( jsonTranslations ) ) {
		return;
	}

	jsonTranslations.forEach( ( translationsString ) => {
		const localeData = parseLocaleData( translationsString );
		if ( ! localeData ) {
			return;
		}

		localeData[''] = { ...localeData[''], domain: 'burst-statistics' };
		setLocaleData( localeData, 'burst-statistics' );
	});
}
