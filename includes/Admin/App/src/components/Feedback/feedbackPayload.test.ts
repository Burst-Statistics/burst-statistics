import assert from 'node:assert/strict';
import test from 'node:test';
import { buildFeedbackPayload, canSendFeedback } from './feedbackPayload';

const EMPTY = { helpful: '' as const, message: '', email: '' };

test( 'an empty form or one with only an email cannot be sent', () => {
	assert.equal( canSendFeedback( EMPTY ), false );
	assert.equal( canSendFeedback({ ...EMPTY, message: '   ' }), false );
	assert.equal( canSendFeedback({ ...EMPTY, email: 'a@example.com' }), false );
});

test( 'an answer or a message is enough to send', () => {
	assert.equal( canSendFeedback({ ...EMPTY, helpful: 'no' }), true );
	assert.equal( canSendFeedback({ ...EMPTY, message: 'Bounce rate is unclear' }), true );
});

test( 'the payload trims what the user typed and sends the block id, not its title', () => {
	const payload = buildFeedbackPayload(
		{ type: 'block', blockId: 'statistics_pages', title: ' 12 visits on Pages ' },
		'/statistics',
		{ helpful: 'yes', message: ' Clear ', email: ' a@example.com ' }
	);

	assert.deepEqual( payload, {
		type: 'block',
		block_id: 'statistics_pages',
		page: '/statistics',
		helpful: 'yes',
		message: 'Clear',
		email: 'a@example.com'
	});
});
