import clsx from 'clsx';
import ErrorBoundary from '../Common/ErrorBoundary';
import { memo } from 'react';
import { useDeferredMount } from '@/hooks/useDeferredMount';
import { BlockFeedbackIdContext } from './BlockFeedbackIdContext';

type BlockProps = React.ComponentPropsWithoutRef<'div'> & {
	className?: string;
	children: React.ReactNode;

	/**
	 * Stable snake_case id the Burst team groups feedback by. Only blocks with
	 * an id show the feedback button.
	 */
	feedbackId?: string;
};

export const Block = memo( ({ className = '', children, feedbackId, ...props }: BlockProps ) => {

	// Children — and thus their data queries — mount when the block is
	// (nearly) in view, or after a grace period for background loading.
	// Off-screen blocks no longer compete with visible ones for the
	// browser's connection budget on first paint.
	const { ref, mounted } = useDeferredMount();

	return (
		<ErrorBoundary>
			<div
				ref={ref}
				className={clsx(
					'group/block col-span-12 flex flex-col rounded-xl bg-white shadow-xs relative border dark:border-gray-100 border-gray-200 @container',
					! mounted && 'min-h-52',

					// Added on mount, so the entrance plays when the content arrives.
					mounted && 'burst-block-enter',
					className // later so should override the above
				)}
				data-burst-block=""
				{...props}
			>
				<BlockFeedbackIdContext.Provider value={feedbackId}>
					{mounted ? children : null}
				</BlockFeedbackIdContext.Provider>
			</div>
		</ErrorBoundary>
	);
});

Block.displayName = 'Block';
