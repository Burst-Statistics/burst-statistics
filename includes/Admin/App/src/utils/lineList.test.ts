import assert from 'node:assert/strict';
import test from 'node:test';
import { appendUniqueLine, hasLine } from './lineList';

test( 'hasLine normalizes CRLF and matches trimmed entries per line', () => {
	assert.equal( hasLine( ' 127.0.0.1 \r\n\r\nChrome/153.0.0.0\r', 'Chrome/153.0.0.0' ), true );
	assert.equal( hasLine( 'Chrome/153.0.0.0\n/bot/i', '  Chrome/153.0.0.0  ' ), true );
	assert.equal( hasLine( 'Chrome/153.0.0.0', 'Chrome/153' ), false );
	assert.equal( hasLine( 'anything', '' ), true );
});

test( 'appendUniqueLine appends cleanly without duplicating existing lines', () => {
	assert.equal( appendUniqueLine( '', 'Chrome/153.0.0.0' ), 'Chrome/153.0.0.0' );
	assert.equal( appendUniqueLine( '   \n  ', 'Chrome/153.0.0.0' ), 'Chrome/153.0.0.0' );
	assert.equal( appendUniqueLine( 'bad-bot', 'Chrome/153.0.0.0' ), 'bad-bot\nChrome/153.0.0.0' );
	assert.equal( appendUniqueLine( 'bad-bot\n', 'Chrome/153.0.0.0' ), 'bad-bot\nChrome/153.0.0.0' );
	assert.equal( appendUniqueLine( 'bad-bot\nChrome/153.0.0.0', 'Chrome/153.0.0.0' ), 'bad-bot\nChrome/153.0.0.0' );
});
