import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getBurstSetting } from '@/utils/formatting';

/**
 * Fills a translated sentence. Each `<name/>` placeholder becomes its value as
 * a text node, emphasised unless it is listed in `plain`. Values never pass
 * through the sentence string, so a page title or product name that holds
 * markup shows as text.
 *
 * @param sentence A translated sentence with self-closing placeholders.
 * @param values   Values by placeholder name.
 * @param plain    Placeholders shown without emphasis.
 */
export const fill = ( sentence: string, values: Record<string, string>, plain: string[] = []) =>
	createInterpolateElement(
		sentence,
		Object.fromEntries(
			Object.entries( values ).map( ([ name, value ]) => [
				name,
				plain.includes( name ) ? <span>{value}</span> : <strong>{value}</strong>
			])
		)
	);

/**
 * The display name of a source category.
 *
 * @param key A category key, such as search.
 */
export const categoryLabel = ( key: string ): string => {
	const categories = getBurstSetting<Record<string, { label: string }>>( 'source_categories', {});
	if ( categories?.[key]?.label ) {
		return categories[key].label;
	}
	return 'direct' === key ? __( 'Direct / unknown', 'burst-statistics' ) : key;
};

/**
 * The name to show for a source: its own name, or its category when it has
 * none, such as direct visits.
 *
 * @param source A source with a name and a category.
 */
export const sourceLabel = ( source: { name: string; category: string }): string =>
	'' !== source.name ? source.name : categoryLabel( source.category );
