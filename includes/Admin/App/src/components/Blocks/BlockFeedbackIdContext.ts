import { createContext, useContext } from 'react';

/**
 * The feedback id of the enclosing Block, such as statistics_pages. Feedback
 * is grouped by it, so it stays the same across languages and data, unlike
 * the title. Undefined outside a Block or for a block without an id.
 */
export const BlockFeedbackIdContext = createContext<string | undefined>( undefined );

/**
 * Read the feedback id of the enclosing Block.
 *
 * @return {string|undefined} The id, or undefined when the block has none.
 */
export const useBlockFeedbackId = (): string | undefined => useContext( BlockFeedbackIdContext );
