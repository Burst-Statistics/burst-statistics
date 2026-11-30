import assert from 'node:assert/strict';
import test from 'node:test';
import { resolveFillColor, resolveIconColor } from './iconColor';

test( 'an explicit color always adds its class', () => {
	assert.equal( resolveIconColor( 'red', 'text-green-700' ), 'red' );
	assert.equal( resolveIconColor( 'black', undefined ), 'text-black' );
	assert.equal( resolveIconColor( 'gray', 'shrink-0' ), 'gray-500' );
});

test( 'a colour class sets the colour when no color is given', () => {
	assert.equal( resolveIconColor( undefined, 'text-red-700' ), undefined );
	assert.equal( resolveIconColor( undefined, 'text-text-gray-light' ), undefined );
	assert.equal( resolveIconColor( undefined, 'shrink-0 text-amber-600 mt-0.5' ), undefined );
	assert.equal( resolveIconColor( undefined, 'dark:text-amber-400' ), undefined );
	assert.equal( resolveIconColor( undefined, 'group-hover:text-primary' ), undefined );
});

test( 'without a color or colour class the icon is black', () => {
	assert.equal( resolveIconColor( undefined, undefined ), 'text-black' );
	assert.equal( resolveIconColor( undefined, 'shrink-0 mt-0.5' ), 'text-black' );
});

test( 'size, alignment and wrapping classes are not colours', () => {
	assert.equal( resolveIconColor( undefined, 'text-sm' ), 'text-black' );
	assert.equal( resolveIconColor( undefined, 'text-left text-center' ), 'text-black' );
});

test( 'colours that follow the surrounding text have no class', () => {
	assert.equal( resolveIconColor( 'currentColor', undefined ), undefined );
	assert.equal( resolveIconColor( 'inherit', 'text-red' ), undefined );
});

test( 'filled icons keep a black fill by default', () => {
	assert.equal( resolveFillColor( undefined ), 'text-black' );
	assert.equal( resolveFillColor( 'green' ), 'green' );
});
