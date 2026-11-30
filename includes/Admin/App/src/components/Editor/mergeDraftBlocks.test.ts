import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DraftBlock, mergeDraftBlocks, mergeDraftTitle, recordDraftInsert } from './mergeDraftBlocks';

const block = ( clientId: string, name: string, content: string ): DraftBlock => ({ clientId, name, attributes: { content } });
const ids = ( blocks: DraftBlock[]): string[] => blocks.map( ( item ) => item.clientId );

const outline = [ block( 'o1', 'core/heading', 'Soil' ), block( 'o2', 'core/paragraph', '' ) ];
const fullDraft = [ block( 'f1', 'core/heading', 'Soil' ), block( 'f2', 'core/paragraph', 'Use loose soil.' ) ];

test( 'a new post with only an empty paragraph is filled with the draft', () => {
	assert.deepStrictEqual( ids( mergeDraftBlocks([ block( 'e', 'core/paragraph', '' ) ], outline, null ) ), [ 'o1', 'o2' ]);
	assert.deepStrictEqual( ids( mergeDraftBlocks([], outline, null ) ), [ 'o1', 'o2' ]);
});

test( 'text the author wrote stays and the draft goes below it', () => {
	const existing = [ block( 'a', 'core/paragraph', 'My own intro.' ) ];
	assert.deepStrictEqual( ids( mergeDraftBlocks( existing, outline, null ) ), [ 'a', 'o1', 'o2' ]);
});

test( 'headings the author typed are not treated as an outline to replace', () => {
	const existing = [ block( 'a', 'core/heading', 'My plan' ), block( 'b', 'core/paragraph', '' ) ];
	assert.deepStrictEqual( ids( mergeDraftBlocks( existing, outline, null ) ), [ 'a', 'b', 'o1', 'o2' ]);
});

test( 'a full draft replaces the untouched outline of the previous insert, in place', () => {
	const existing = [ block( 'a', 'core/paragraph', 'Intro.' ), ...outline, block( 'z', 'core/paragraph', 'Outro.' ) ];
	const merged = mergeDraftBlocks( existing, fullDraft, recordDraftInsert( outline, 'Soil guide' ) );
	assert.deepStrictEqual( ids( merged ), [ 'a', 'f1', 'f2', 'z' ]);
});

test( 'an outline the author edited is kept and the draft is added below', () => {
	const edited = [ block( 'o1', 'core/heading', 'Soil for tomatoes' ), outline[1] ];
	const merged = mergeDraftBlocks( edited, fullDraft, recordDraftInsert( outline, 'Soil guide' ) );
	assert.deepStrictEqual( ids( merged ), [ 'o1', 'o2', 'f1', 'f2' ]);
});

test( 'an outline the author partly removed is kept and the draft is added below', () => {
	const merged = mergeDraftBlocks([ outline[0] ], fullDraft, recordDraftInsert( outline, 'Soil guide' ) );
	assert.deepStrictEqual( ids( merged ), [ 'o1', 'f1', 'f2' ]);
});

test( 'the title is only set when it is empty or was set by the previous insert', () => {
	const previous = recordDraftInsert( outline, 'Soil guide' );
	assert.strictEqual( mergeDraftTitle( '', 'New title', null ), 'New title' );
	assert.strictEqual( mergeDraftTitle( 'My plan', 'New title', null ), 'My plan' );
	assert.strictEqual( mergeDraftTitle( 'Soil guide', 'New title', previous ), 'New title' );
	assert.strictEqual( mergeDraftTitle( 'My plan', 'New title', previous ), 'My plan' );
});
