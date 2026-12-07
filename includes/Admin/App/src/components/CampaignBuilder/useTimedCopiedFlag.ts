import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Manage a temporary boolean "copied" indicator with automatic unmount timer cleanup.
 *
 * @param {number} durationMs - How long the copied indicator stays active in milliseconds.
 * @return {{ copied: boolean; triggerCopied: () => void; resetCopied: () => void }} Copy indicator state and helpers.
 */
export function useTimedCopiedFlag( durationMs: number = 1800 ) {
	const [ copied, setCopied ] = useState<boolean>( false );
	const timerRef = useRef<ReturnType<typeof setTimeout> | null>( null );

	useEffect( () => {
		return () => {
			if ( timerRef.current ) {
				clearTimeout( timerRef.current );
			}
		};
	}, []);

	const resetCopied = useCallback( () => {
		if ( timerRef.current ) {
			clearTimeout( timerRef.current );
		}
		setCopied( false );
	}, []);

	const triggerCopied = useCallback( () => {
		if ( timerRef.current ) {
			clearTimeout( timerRef.current );
		}
		setCopied( true );
		timerRef.current = setTimeout( () => setCopied( false ), durationMs );
	}, [ durationMs ]);

	return { copied, triggerCopied, resetCopied };
}

/**
 * Manage a temporary per-ID "copied" indicator with automatic unmount timer cleanup.
 *
 * @param {number} durationMs - How long the copied indicator stays active in milliseconds.
 * @return {{ copiedId: number|null; markCopied: ( id: number ) => void }} Per-ID copy indicator state and trigger.
 */
export function useTimedCopiedId( durationMs: number = 1600 ) {
	const [ copiedId, setCopiedId ] = useState<number | null>( null );
	const timerRef = useRef<ReturnType<typeof setTimeout> | null>( null );

	useEffect( () => {
		return () => {
			if ( timerRef.current ) {
				clearTimeout( timerRef.current );
			}
		};
	}, []);

	const markCopied = useCallback( ( id: number ) => {
		setCopiedId( id );
		if ( timerRef.current ) {
			clearTimeout( timerRef.current );
		}
		timerRef.current = setTimeout( () => setCopiedId( null ), durationMs );
	}, [ durationMs ]);

	return { copiedId, markCopied };
}
