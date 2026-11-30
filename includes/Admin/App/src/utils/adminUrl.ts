/**
 * Build a url into this site's wp-admin.
 *
 * @param path - Path below wp-admin, such as `post-new.php?post_title=…`.
 * @return The absolute url, or the relative path when no admin url is localized.
 */
export const adminUrl = ( path: string ): string => `${ window.burst_settings?.admin_url ?? '' }${ path }`;

/**
 * Url of the editor for a new post with a prefilled title.
 *
 * @param title - Title for the new post.
 * @return The absolute url.
 */
export const newPostUrl = ( title: string ): string => adminUrl( `post-new.php?post_title=${ encodeURIComponent( title ) }` );
