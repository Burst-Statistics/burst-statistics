/**
 * Copy text with the legacy copy command, without moving focus.
 *
 * The copy event listener puts the text on the clipboard, so no temporary
 * textarea has to be focused and selected. Focusing an element outside an
 * open popover or dialog closes it (Radix treats it as focus outside), which
 * hid the generated share link on sites without HTTPS.
 *
 * @param {string} text - The text to copy.
 * @return {boolean} Whether the browser ran the copy command.
 */
const copyWithCopyEvent = ( text: string ): boolean => {
    const onCopy = ( event: ClipboardEvent ) => {
        event.clipboardData?.setData( 'text/plain', text );
        event.preventDefault();
    };

    document.addEventListener( 'copy', onCopy );
    try {
        return document.execCommand( 'copy' );
    } finally {
        document.removeEventListener( 'copy', onCopy );
    }
};

/**
 * Copy text to clipboard with fallback for older browsers and sites without HTTPS.
 *
 * @param {string} text - The text to copy.
 * @return {Promise<void>}
 */
export const copyToClipboard = async( text: string ) => {
    try {
        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            await navigator.clipboard.writeText( text );
            return;
        }
    } catch ( err ) {
        console.warn( 'Clipboard API failed, trying fallback', err );
    }

    // Fallback for older browsers or non-HTTPS: the Clipboard API is missing or denied.
    copyWithCopyEvent( text );
};
