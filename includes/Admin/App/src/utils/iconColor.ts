/**
 * Colour of an `Icon`: the `color` prop mapped to a Tailwind colour, or a colour class passed in `className`.
 */

// Colour names of the `color` prop, mapped to the Tailwind colour after `text-` or `fill-`.
export const ICON_COLORS = {
	'black-light': 'black-light',
	black: 'text-black',
	green: 'green',
	yellow: 'yellow',
	red: 'red',
	blue: 'blue',
	gray: 'gray-500',
	lightgray: 'gray-300',
	white: 'white',
	'text-white': 'text-white',
	current: 'current',
	currentColor: 'current',
	inherit: 'inherit',
	gold: 'gold'
};

// Without a `color` prop or a colour class, icons are drawn in the text colour.
const DEFAULT_COLOR = 'black';

// A Tailwind text colour class, optionally behind variants such as `dark:` or `group-hover:`. Size, alignment and
// wrapping utilities (`text-sm`, `text-left`, `text-wrap`) start differently and do not match.
const TEXT_COLOR_CLASS = /(^|\s)([a-z-]+:)*text-(text-|red|green|primary|gray|amber|orange|blue|yellow|white|black|current|inherit|gold)/;

/**
 * Tailwind colour for a colour name, or undefined for colours that follow the surrounding text.
 *
 * @param color Colour name from ICON_COLORS, or any Tailwind colour.
 * @return The Tailwind colour to put after `text-` or `fill-`, or undefined.
 */
const resolveColor = ( color: string ): string | undefined => {
	if ( 'currentColor' === color || 'current' === color || 'inherit' === color ) {
		return undefined;
	}
	return ICON_COLORS[ color as keyof typeof ICON_COLORS ] || color;
};

/**
 * Tailwind colour for the icon's `text-` class.
 *
 * An explicit `color` always adds its class, as before. Without one, a text colour class in `className` sets the
 * colour, so the default black is left out: added after it, `text-text-black` would override it.
 *
 * @param color     The `color` prop, if given.
 * @param className The `className` prop, if given.
 * @return The Tailwind colour, or undefined when `className` sets it.
 */
export const resolveIconColor = ( color: string | undefined, className: string | undefined ): string | undefined => {
	if ( undefined !== color ) {
		return resolveColor( color );
	}
	if ( className && TEXT_COLOR_CLASS.test( className ) ) {
		return undefined;
	}
	return resolveColor( DEFAULT_COLOR );
};

/**
 * Tailwind colour for the fill of the filled icons (bullet, dot, filled star), which do not take `className`.
 *
 * @param color The `color` prop, if given.
 * @return The Tailwind colour, or undefined for colours that follow the surrounding text.
 */
export const resolveFillColor = ( color: string | undefined ): string | undefined => resolveColor( color ?? DEFAULT_COLOR );
