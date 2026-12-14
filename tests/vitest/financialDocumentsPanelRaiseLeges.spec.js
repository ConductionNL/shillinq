/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * "Raise leges request" in the financial documents panel, the panel a case
 * page mounts (leges-at-intake, REQ-SOPR-008): offered with the amount when
 * the leaf reports a published fee and the raiseLeges grant, and no leges
 * request on the record is outstanding; it needs no form, posts only the
 * record and reads again. Only HTTP is replaced.
 *
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ShillinqFinancialDocumentsPanel, {
	ALL_ACTIONS,
	ALL_KINDS,
} from '../../src/integrations/ShillinqFinancialDocumentsPanel.vue'

const HOST = { register: 'dossiq', schema: 'case', objectId: 'c-1' }
const FEE = { amount: 125.5, currency: 'EUR', typeValue: 'omgevingsvergunning' }
const LEGES = {
	id: 'p-1',
	kind: 'payment-request',
	requestType: 'leges',
	amount: 125.5,
	currency: 'EUR',
	paymentState: 'outstanding',
	restricted: false,
	path: '',
	dueOn: '',
}

/**
 * A fake panel instance: its props, data, own and mixin methods, and computed as getters.
 *
 * @param {object} props The props.
 * @return {object} The instance.
 */
function panel(props = {}) {
	const component = ShillinqFinancialDocumentsPanel
	const full = {
		...HOST,
		integrationContext: {},
		kinds: ALL_KINDS,
		actions: ALL_ACTIONS,
		objectType: 'case',
		...props,
	}
	const vm = { $props: full, ...full, onHeader: null, onSummary: null }
	Object.assign(vm, component.data.call(vm))
	for (const part of [...component.mixins, component]) {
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

/**
 * The ids of the top acts offered.
 *
 * @param {object} vm The instance.
 * @return {string[]} The ids.
 */
function topIds(vm) {
	return vm.topActs.map((act) => act.id)
}

describe('financial documents panel: Raise leges request', () => {
	beforeEach(() => {
		vi.restoreAllMocks()
	})

	it('reads the fee off the leaf and offers the act with the amount', async () => {
		vi.spyOn(axios, 'get').mockResolvedValue({
			data: { items: [], acts: { raiseLeges: true }, fee: FEE },
		})
		const vm = panel()

		await vm.load()

		expect(vm.fee).toEqual(FEE)
		expect(topIds(vm)).toContain('raise-leges')
		const act = vm.topActs.find((a) => a.id === 'raise-leges')
		expect(act.label).toContain('Raise leges request (')
		expect(act.label).toContain('125,50')
	})

	it('is not offered without the grant, without a fee, outside the placement, or while leges is outstanding', () => {
		const vm = panel()
		vm.fee = FEE
		expect(topIds(vm)).not.toContain('raise-leges')

		vm.acts = { ...vm.acts, raiseLeges: true }
		vm.fee = null
		expect(topIds(vm)).not.toContain('raise-leges')

		vm.fee = FEE
		vm.rows = [LEGES]
		expect(topIds(vm)).not.toContain('raise-leges')

		vm.rows = [
			{ ...LEGES, paymentState: 'paid' },
			{ ...LEGES, id: 'p-2', requestType: 'invoice' },
		]
		expect(topIds(vm)).toContain('raise-leges')

		const narrowed = panel({ actions: ['issue-invoice'] })
		narrowed.acts = { ...narrowed.acts, raiseLeges: true }
		narrowed.fee = FEE
		expect(topIds(narrowed)).not.toContain('raise-leges')
	})

	it('raises without a form: posts only the record, reads again, says so', async () => {
		const post = vi
			.spyOn(axios, 'post')
			.mockResolvedValue({ data: { request: { id: 'p-1' }, fee: FEE } })
		const get = vi
			.spyOn(axios, 'get')
			.mockResolvedValue({
				data: { items: [LEGES], acts: { raiseLeges: true }, fee: FEE },
			})
		const vm = panel()
		vm.acts = { ...vm.acts, raiseLeges: true }
		vm.fee = FEE

		await vm.runTopAct('raise-leges')

		expect(vm.formFor).toBe('')
		expect(post).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/payment-requests/leges',
			HOST,
		)
		expect(get).toHaveBeenCalledTimes(1)
		expect(vm.raiseNotice).toBe('The leges request is on the record.')
		expect(vm.raising).toBe(false)
		expect(topIds(vm)).not.toContain('raise-leges')
	})

	it('words the refusal, and other top acts still open their form', async () => {
		vi.spyOn(axios, 'post').mockRejectedValue({
			response: {
				data: {
					error: 'Raising a payment request needs the payment.request action.',
				},
			},
		})
		const vm = panel()
		vm.fee = FEE

		await vm.raise()
		expect(vm.raiseNotice).toBe(
			'Raising a payment request needs the payment.request action.',
		)

		vm.runTopAct('issue-invoice')
		expect(vm.formFor).toBe('issue-invoice')
	})

	it('hands a card the act, which raises when run', async () => {
		const post = vi.spyOn(axios, 'post').mockResolvedValue({ data: {} })
		vi.spyOn(axios, 'get').mockResolvedValue({ data: { items: [] } })
		const vm = panel()
		vm.acts = { ...vm.acts, raiseLeges: true }
		vm.fee = FEE

		const action = vm.leafReport.actions.find((a) =>
			a.label.startsWith('Raise leges request'),
		)
		await action.run()

		expect(post).toHaveBeenCalledTimes(1)
	})
})
