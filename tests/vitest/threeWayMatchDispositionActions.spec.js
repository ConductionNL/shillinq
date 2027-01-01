/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The three dispositions of a 3-way match exception (accept, dispute, reject)
 * are api-call actions on the 3-way matches index. Each posts to the endpoint
 * the old exception panel posted to, carries the match id and the reason the
 * endpoint reads, and shows only while the match has no resolution.
 *
 * @spec openspec/changes/declarative-pages-g2/specs/declarative-pages/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const index = manifest.pages.find((page) => page.id === 'ThreeWayMatches')
const actions = index.config.actions

describe('3-way match disposition actions', () => {
	it.each([
		['accept-match-exception', 'accept', 'resolutionNotes'],
		['dispute-match-exception', 'dispute', 'disputeReason'],
		['reject-match-exception', 'reject', 'rejectionReason'],
	])('%s posts to the %s endpoint with the %s reason', (id, verb, field) => {
		const action = actions.find((entry) => entry.id === id)
		expect(action.type).toBe('api-call')
		expect(action.method).toBe('POST')
		expect(action.url).toBe(`/apps/shillinq/api/three-way-match/exceptions/${verb}`)
		expect(action.params.matchId).toBe('@objectId')
		expect(action.reason).toMatchObject({ field, required: true })
	})

	it('shows each disposition only on an unresolved match', () => {
		for (const action of actions) {
			expect(action.visibleWhen).toEqual({ field: 'resolutionAction', filled: false })
		}
	})

	it('asks before rejecting, because rejecting blocks payment', () => {
		expect(actions.find((entry) => entry.id === 'reject-match-exception').confirm).toBe(true)
	})
})
