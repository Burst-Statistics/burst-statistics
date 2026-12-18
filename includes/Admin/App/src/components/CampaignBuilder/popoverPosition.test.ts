import assert from 'node:assert/strict';
import test from 'node:test';
import {
	calculateAnchoredCoords,
	resolveViewportMaxHeight,
	reuseIfUnchangedCoords,
	trimLeadingSlashes,
	trimTrailingSlashes
} from './popoverPosition';

function withMockDomEnv(
	opts: {
		innerWidth: number;
		innerHeight?: number;
		scrollX?: number;
		scrollY?: number;
		bodyPosition?: string;
		bodyRect?: { top: number; left: number };
	},
	fn: () => void
) {
	const g = globalThis as Record<string, unknown>;
	const prevWindow = g.window;
	const prevDocument = g.document;
	const innerHeight = opts.innerHeight ?? 800;

	const bodyNode = {
		clientTop: 0,
		clientLeft: 0,
		getBoundingClientRect: () => ({
			top: opts.bodyRect?.top ?? 0,
			left: opts.bodyRect?.left ?? 0
		})
	};
	const htmlNode = {
		clientWidth: opts.innerWidth,
		clientHeight: innerHeight,
		clientTop: 0,
		clientLeft: 0,
		getBoundingClientRect: () => ({ top: 0, left: 0 })
	};

	g.window = {
		innerWidth: opts.innerWidth,
		innerHeight,
		scrollX: opts.scrollX ?? 0,
		scrollY: opts.scrollY ?? 0,
		getComputedStyle: ( el: unknown ) => ({
			position: el === bodyNode ? ( opts.bodyPosition ?? 'static' ) : 'static'
		})
	};
	g.document = {
		body: bodyNode,
		documentElement: htmlNode
	};

	try {
		fn();
	} finally {
		g.window = prevWindow;
		g.document = prevDocument;
	}
}

function makeTrigger( left: number, width: number, bottom: number ): HTMLElement {
	return {
		getBoundingClientRect: () => ({
			left,
			right: left + width,
			width,
			bottom,
			top: bottom - 22,
			height: 22
		})
	} as unknown as HTMLElement;
}

test( 'trimLeadingSlashes and trimTrailingSlashes strip slashes in linear time', () => {
	assert.strictEqual( trimLeadingSlashes( '///blog/post/' ), 'blog/post/' );
	assert.strictEqual( trimTrailingSlashes( 'https://example.com///' ), 'https://example.com' );
	assert.strictEqual( trimLeadingSlashes( '///' ), '' );
	assert.strictEqual( trimTrailingSlashes( '///' ), '' );
});

test( 'reuseIfUnchangedCoords returns previous reference when rounded coords match', () => {
	const prev = { top: 200, left: 150, arrowLeft: 40, maxHeight: 500 };
	assert.strictEqual( reuseIfUnchangedCoords( prev, { top: 200, left: 150, arrowLeft: 40, maxHeight: 500 }), prev );
	const nextTop = { top: 201, left: 150, arrowLeft: 40, maxHeight: 500 };
	assert.strictEqual( reuseIfUnchangedCoords( prev, nextTop ), nextTop );
	const nextMaxHeight = { top: 200, left: 150, arrowLeft: 40, maxHeight: 420 };
	assert.strictEqual( reuseIfUnchangedCoords( prev, nextMaxHeight ), nextMaxHeight );
});

test( 'calculateAnchoredCoords document mode stays directly under trigger across vertical, RTL, and positioned-body scroll', () => {
	withMockDomEnv({ innerWidth: 1280, scrollY: 420, scrollX: 0 }, () => {
		const coords = calculateAnchoredCoords( makeTrigger( 230, 88, 600 ), 'left', 'document' );
		assert.deepEqual( coords, { top: 1030, left: 230, arrowLeft: 37 });
	});

	// Negative RTL scrollX keeps document-space left aligned without false VIEWPORT_PADDING clamping.
	withMockDomEnv({ innerWidth: 1280, scrollY: 0, scrollX: -200 }, () => {
		const coords = calculateAnchoredCoords( makeTrigger( 12, 88, 120 ), 'left', 'document' );
		assert.deepEqual( coords, { top: 130, left: -188, arrowLeft: 37 });
	});

	// Non-static positioned body (e.g. wp-toolbar offset) resolves coordinates relative to body rect.
	withMockDomEnv(
		{ innerWidth: 1280, scrollY: 200, bodyPosition: 'relative', bodyRect: { top: -168, left: 0 } },
		() => {
			const coords = calculateAnchoredCoords( makeTrigger( 230, 88, 180 ), 'left', 'document' );
			assert.deepEqual( coords, { top: 358, left: 230, arrowLeft: 37 });
		}
	);
});

test( 'calculateAnchoredCoords viewport mode computes dynamic maxHeight and clamps narrow mobile carets', () => {
	withMockDomEnv({ innerWidth: 1280, innerHeight: 720 }, () => {

		// Trigger at bottom=172 inside DataTableOverlay -> top=182, maxHeight=720-182-12=526 (never clips below 720px).
		const overlayCoords = calculateAnchoredCoords( makeTrigger( 1160, 88, 172 ), 'right', 'viewport' );
		assert.deepEqual( overlayCoords, { top: 182, left: 864, arrowLeft: 333, maxHeight: 526 });

		// Near-bottom triggers floor maxHeight at 180px.
		const bottomCoords = calculateAnchoredCoords( makeTrigger( 1200, 60, 680 ), 'right', 'viewport' );
		assert.deepEqual( bottomCoords, { top: 690, left: 868, arrowLeft: 355, maxHeight: 180 });
	});

	withMockDomEnv({ innerWidth: 360, innerHeight: 640 }, () => {
		const coords = calculateAnchoredCoords( makeTrigger( 310, 36, 80 ), 'right', 'viewport' );
		assert.strictEqual( coords.left, 12 );
		assert.strictEqual( coords.top, 90 );
		assert.strictEqual( coords.arrowLeft, 302 );
		assert.strictEqual( coords.maxHeight, 538 );
		assert.strictEqual( resolveViewportMaxHeight( 600 ), 180 );
	});
});

test( 'calculateAnchoredCoords center mode puts the caret on a small icon trigger', () => {
	withMockDomEnv({ innerWidth: 1280, scrollY: 0, scrollX: 0 }, () => {

		// A 26px icon at x=300: its centre is 313, so the caret (14px wide, 20px minimum offset) is centred at 313.
		const coords = calculateAnchoredCoords( makeTrigger( 300, 26, 100 ), 'center', 'document' );
		assert.equal( coords.left, 286 );
		assert.equal( coords.arrowLeft, 20 );
		assert.equal( coords.left + coords.arrowLeft + 7, 313 );
	});
});
