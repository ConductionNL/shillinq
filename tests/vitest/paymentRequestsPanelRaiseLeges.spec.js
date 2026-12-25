/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * "Raise leges request" in the payment requests panel (leges-at-intake,
 * REQ-SOPR-008): offered with the amount when the leaf reports a published
 * fee and no leges request is still open on the record; one click posts only
 * the record to the leges route and reads the list again; a refusal shows the
 * server's words. Only HTTP is replaced.
 *
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { renderTemplate, standIn } from './helpers/renderTemplate.js'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

globalThis.t = (_app, value, vars = {}) =>
	value.replace(/{(\w+)}/g, (m, key) => (key in vars ? String(vars[key]) : m))

const { default: Panel } =
	await import('../../src/integrations/ShillinqPaymentRequestsPanel.vue')

const HOST = { register: 'dossiq', schema: 'case', objectId: 'c-1' }
const FEE = { amount: 125.5, currency: 'EUR', typeValue: 'bouwvergunning' }
const LEGES = {
	id: 'r1',
	requestType: 'leges',
	amount: 125.5,
	currency: 'EUR',
	state: 'pending',
	description: 'Leges bouwvergunning',
}

/**
 * A fake panel instance with its own and its mixins' methods and computed.
 *
 * @return {object} The instance.
 */
function panel() {
	const vm = {
		$props: { integrationContext: {}, ...HOST },
		...HOST,
		onHeader: null,
		onSummary: null,
	}
	Object.assign(vm, Panel.data.call(vm))
	for (const part of [...Panel.mixins, Panel]) {
		for (const [name, fn] of Object.entries(part.methods || {})) {
			vm[name] = fn.bind(vm)
		}
		for (const [name, getter] of Object.entries(part.computed || {})) {
			Object.defineProperty(vm, name, {
				get: () => getter.call(vm),
				configurable: true,
			})
		}
	}
	return vm
}

const components = {
	NcButton: standIn('NcButton'),
	NcLoadingIcon: standIn('NcLoadingIcon'),
}

describe('payment requests panel: Raise leges request', () => {
	beforeEach(() => {
		vi.restoreAllMocks()
	})

	it('is offered with the amount when a fee is published and nothing is raised yet', () => {
		const vm = panel()
		vm.fee = FEE

		expect(vm.canRaiseLeges).toBe(true)
		expect(vm.raiseLegesLabel).toContain('Raise leges request (')
		expect(vm.raiseLegesLabel).toContain('125,50')
	})

	it('is not offered without a fee, or while a leges request stands open', () => {
		const vm = panel()
		expect(vm.canRaiseLeges).toBe(false)

		vm.fee = { amount: 'n/a', currency: 'EUR' }
		expect(vm.canRaiseLeges).toBe(false)

		vm.fee = FEE
		vm.requests = [LEGES]
		expect(vm.canRaiseLeges).toBe(false)
	})

	it('is offered again once the earlier leges request is closed, and ignores other request types', () => {
		const vm = panel()
		vm.fee = FEE
		vm.requests = [
			{ ...LEGES, state: 'expired' },
			{ id: 'r2', requestType: 'invoice', state: 'pending' },
		]

		expect(vm.canRaiseLeges).toBe(true)
	})

	it('posts only the record, then reads the list again and says so', async () => {
		const post = vi
			.spyOn(axios, 'post')
			.mockResolvedValue({ data: { request: LEGES, fee: FEE } })
		const get = vi
			.spyOn(axios, 'get')
			.mockResolvedValue({ data: { items: [LEGES], fee: FEE } })
		const vm = panel()
		vm.fee = FEE

		await vm.raise()

		expect(post).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/payment-requests/leges',
			HOST,
		)
		expect(get).toHaveBeenCalledTimes(1)
		expect(vm.requests).toEqual([LEGES])
		expect(vm.raiseNotice).toBe('The leges request is on the record.')
		expect(vm.raising).toBe(false)
		expect(vm.canRaiseLeges).toBe(false)
	})

	it("shows the server's refusal", async () => {
		vi.spyOn(axios, 'post').mockRejectedValue({
			response: {
				data: {
					error: 'This type has no published fee, so there is nothing to raise.',
				},
			},
		})
		const vm = panel()
		vm.fee = FEE

		await vm.raise()

		expect(vm.raiseNotice).toBe(
			'This type has no published fee, so there is nothing to raise.',
		)
		expect(vm.raising).toBe(false)
	})

	it('renders the action next to the fee line', async () => {
		const html = await renderTemplate(Panel, {
			props: HOST,
			data: { requests: [], fee: FEE },
			components,
		})

		expect(html).toContain('data-testid="shillinq-raise-leges"')
		expect(html).toContain('Raise leges request (')
	})

	it('renders no action while a leges request stands open', async () => {
		const html = await renderTemplate(Panel, {
			props: HOST,
			data: { requests: [LEGES], fee: FEE },
			components,
		})

		expect(html).not.toContain('data-testid="shillinq-raise-leges"')
	})
})
