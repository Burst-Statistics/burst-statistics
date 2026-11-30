// Sub-dependency @wordpress/element missing types for createInterpolateElement
import type { Element as ReactElement } from '@wordpress/element';

/// <reference path="./types/burst-settings.d.ts" />

declare module '@wordpress/element' {
    export function createInterpolateElement(
        text: string,
        components: Record< string, ReactElement >
    ): ReactElement;
}

// React 18 has no `inert` prop type. Pass an empty string to set it; leave it undefined to drop it.
declare module 'react' {

    // Merging requires the same type parameter as the original interface, even unused.
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface HTMLAttributes<T> {
        inert?: '' | undefined;
    }
}
