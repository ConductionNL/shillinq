/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { refusalText } from '../../src/utils/refusalText.js'

describe('refusalText', () => {
	it('prefers the refusal sentence over its slug', () => {
		const error = { response: { data: { message: 'Choose a folder', error: 'report-schedule-folder-missing' } } }
		expect(refusalText(error, 'fallback')).toBe('Choose a folder')
	})

	it('shows a fixed-text body that has only error', () => {
		expect(refusalText({ response: { data: { error: 'Not found' } } }, 'fallback')).toBe('Not found')
	})

	it('falls back without a response, a body or any words', () => {
		expect(refusalText(new Error('network'), 'fallback')).toBe('fallback')
		expect(refusalText({ response: {} }, 'fallback')).toBe('fallback')
		expect(refusalText({ response: { data: { message: '', error: '' } } }, 'fallback')).toBe('fallback')
		expect(refusalText(undefined, 'fallback')).toBe('fallback')
	})
})
