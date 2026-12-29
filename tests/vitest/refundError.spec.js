/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * refundError shows a refusal's words: a refusal body carries them in
 * `message` and a slug in `error` (REQ-003); an older body only `error`.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const { refundError } = await import('../../src/utils/refundApi.js')

describe('refundError', () => {
	it('prefers the words over the slug', () => {
		const error = { response: { data: { message: 'This payment request is not waiting for a refund.', error: 'refund-not-requested' } } }
		expect(refundError(error, 'fallback')).toBe('This payment request is not waiting for a refund.')
	})

	it('reads an older body that only has error', () => {
		expect(refundError({ response: { data: { error: 'Bank reference missing.' } } }, 'fallback')).toBe('Bank reference missing.')
	})

	it('falls back when the server said nothing', () => {
		expect(refundError(new Error('network'), 'The refund could not be saved.')).toBe('The refund could not be saved.')
	})
})
