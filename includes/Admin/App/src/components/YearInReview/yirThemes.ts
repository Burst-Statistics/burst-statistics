import type { CSSProperties } from 'react';
import type { YirTheme } from './types';

/**
 * Colours of each card theme, set as CSS variables on the player so Tailwind
 * classes such as `bg-(--yir-bg)` and `text-(--yir-accent)` follow the card.
 */
const THEME_COLORS: Record<YirTheme, { bg: string; fg: string; accent: string; soft: string; line: string; tone: 'dark' | 'light' }> = {
	forest: { bg: '#0d2b1a', fg: '#f4f1e6', accent: '#f6c443', soft: 'rgba(244, 241, 230, .64)', line: 'rgba(244, 241, 230, .16)', tone: 'dark' },
	green: { bg: '#23803a', fg: '#ffffff', accent: '#ffe07a', soft: 'rgba(255, 255, 255, .74)', line: 'rgba(255, 255, 255, .22)', tone: 'dark' },
	sun: { bg: '#f6c443', fg: '#10241a', accent: '#1c6b31', soft: 'rgba(16, 36, 26, .68)', line: 'rgba(16, 36, 26, .18)', tone: 'light' },
	paper: { bg: '#f4f1e6', fg: '#10241a', accent: '#23803a', soft: 'rgba(16, 36, 26, .62)', line: 'rgba(16, 36, 26, .14)', tone: 'light' },
	night: { bg: '#0a1210', fg: '#eaf3ec', accent: '#5fd17a', soft: 'rgba(234, 243, 236, .6)', line: 'rgba(234, 243, 236, .15)', tone: 'dark' }
};

/**
 * The CSS variables of a theme.
 *
 * @param theme The card theme.
 * @return Inline style with the theme's variables.
 */
export const themeStyle = ( theme: YirTheme ): CSSProperties => {
	const colors = THEME_COLORS[theme];
	return {
		'--yir-bg': colors.bg,
		'--yir-fg': colors.fg,
		'--yir-accent': colors.accent,
		'--yir-soft': colors.soft,
		'--yir-line': colors.line
	} as CSSProperties;
};

/** Whether a theme has a dark background. */
export const isDarkTheme = ( theme: YirTheme ): boolean => 'dark' === THEME_COLORS[theme].tone;


/**
 * Inline style that delays an entrance animation by its place on the card.
 *
 * @param step Place of the element on its card, 0 first.
 * @param extraMs Extra delay, for digits within a number.
 */
export const enterDelay = ( step: number, extraMs = 0 ): CSSProperties => ({
	animationDelay: `${340 + step * 70 + extraMs}ms`
});
