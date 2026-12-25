/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Board ShPaymentRun draws two ways out of an approved payment run, side by
 * side in the header: "Exporteren naar bank" (the pain.001 file) and
 * "Betalen via bank" (submitted to the bank through integriq,
 * fees-payments-and-the-contract-register REQ-FPCR-004). Both are server
 * calls on the run, offered only while it is approved, and the second one's
 * route exists.
 */

import { describe, expect, it } from 'vitest'

const fs = await import('node:fs')
const manifest = (
	await import('../../src/manifest.d/bookkeeping-accounts-payable-core.json')
).default
const routes = fs.readFileSync(
	new URL('../../appinfo/routes.php', import.meta.url),
	'utf8',
)
const nl = JSON.parse(
	fs.readFileSync(new URL('../../l10n/source/nl.json', import.meta.url), 'utf8'),
).translations
const page = manifest.pages.find((p) => p.id === 'PaymentRunDetail')
const action = (id) => page.config.headerActions.find((a) => a.id === id)

describe('PaymentRunDetail: Pay via bank', () => {
	it('sits right after Export to bank, both only while the run is approved', () => {
		const ids = page.config.headerActions.map((a) => a.id)
		expect(ids.indexOf('pay-via-bank')).toBe(ids.indexOf('export-to-bank') + 1)
		for (const id of ['export-to-bank', 'pay-via-bank']) {
			expect(action(id).visibleWhen).toEqual({
				field: 'lifecycleState',
				op: 'eq',
				value: 'approved',
			})
		}
	})

	it('posts the run to the submit route the server declares', () => {
		expect(action('pay-via-bank')).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: '/apps/shillinq/api/v1/payment-runs/@objectId/submit',
		})
		expect(routes).toContain(
			"['name' => 'paymentRunSubmission#submit', 'url' => '/api/v1/payment-runs/{id}/submit', 'verb' => 'POST']",
		)
	})

	it('reads as the board words it in Dutch', () => {
		const pay = action('pay-via-bank')
		expect(nl[pay.label]).toBe('Betalen via bank')
		expect(nl[action('export-to-bank').label]).toBe('Exporteren naar bank')
		expect(nl[pay.successMessage]).toBeTruthy()
		expect(nl[pay.errorMessage]).toBeTruthy()
	})
})
