import assert from 'node:assert/strict';
import test from 'node:test';
import { points, smooth, direction, changeLabel } from './spark';

test( 'a change inside the 3% deadband reads as flat', () => {
	assert.strictEqual( direction( 0.02 ), 'flat' );
	assert.strictEqual( direction( -0.02 ), 'flat' );
});

test( 'a change of 3% or more reads as a rise or a drop', () => {
	assert.strictEqual( direction( 0.03 ), 'up' );
	assert.strictEqual( direction( -0.03 ), 'down' );
});

test( 'no previous period reads as flat', () => {
	assert.strictEqual( direction( null ), 'flat' );
});

test( 'a drop is written with a real minus sign', () => {
	assert.strictEqual( changeLabel( -0.42 ), '−42%' );
});

test( 'a rise gets a plus and an unchanged value gets neither sign', () => {
	assert.strictEqual( changeLabel( 0.18 ), '+18%' );
	assert.strictEqual( changeLabel( 0 ), '0%' );
});

test( 'points spread a series across the box, the largest value at the top', () => {
	assert.deepStrictEqual( points([ 0, 5, 10 ], 0, 100, 0, 50 ), [ [ 0, 50 ], [ 50, 25 ], [ 100, 0 ] ]);
});

test( 'a shared maximum draws a quieter series lower', () => {
	assert.deepStrictEqual( points([ 5 ], 0, 10, 0, 50, 10 ), [ [ 0, 25 ] ]);
});

test( 'an empty series has no points and an empty path', () => {
	assert.deepStrictEqual( points([], 0, 10, 0, 10 ), []);
	assert.strictEqual( smooth([], 0, 10 ), '' );
});

test( 'the smoothed path never leaves its box', () => {
	const path = smooth([ [ 0, 5 ], [ 10, 0 ], [ 20, 40 ], [ 30, 5 ] ], 4, 25 );
	const ys = ( path.match( /C(\S+) (\S+) (\S+) (\S+)/g ) ?? []).flatMap( ( curve ) => curve.slice( 1 ).split( ' ' ).filter( ( _, i ) => 1 === i % 2 ).map( Number ) );

	assert.ok( 0 < ys.length );
	assert.ok( ys.every( ( y ) => 4 <= y && 25 >= y ) );
});
