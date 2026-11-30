/**
 * Classes for a red panel that flags a problem or a destructive step: a failed uptime check, or a disconnect to
 * confirm.
 *
 * The dark theme inverts the red ladder, so red-950 turns into a pale pink that reads as brown over a dark card.
 * A saturated red at low opacity gives the same light tint as the light theme. Text inside the panel uses plain
 * red-700 to red-900 classes, which the theme turns into light reds on dark.
 */
export const ALERT_PANEL_CLASS = 'border-red-200 bg-red-50/60 dark:border-red-500/30 dark:bg-red-500/10';
