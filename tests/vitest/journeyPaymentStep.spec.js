/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Shillinq's renderer of a `payment` journey step (leges-at-intake 2.2,
 * ADR-085 Decision 8): it posts the written subject to the step route,
 * reports the outcome in the journey's vocabulary, shows what is owed, and
 * refuses to guess a subject that does not name itself. Only HTTP is replaced.
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	evaluatePaymentStep,
	paymentStepTarget,
} from '../../src/journey/paymentStepApi.js'
import {
	PAYMENT_STEP_PROVIDER,
	paymentStepPair,
	registerJourneyPaymentStep,
} from '../../src/journey/registerJourneyPaymentStep.js'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

const { default: Step } =
	await import('../../src/journey/ShillinqJourneyPaymentStep.vue')

const SUBJECT = { as: 'case', id: 'zaak-7', register: 'dossiq', schema: 'Zaak' }
const STEP = {
	id: 'pay',
	type: 'payment',
	provider: 'shillinq',
	subject: 'case',
	gate: 'required',
}
const BLOCKED = {
	outcome: 'blocked',
	requestId: 'pr-1',
	reason: 'This application is only complete once the fee has been paid.',
	payAtIntake: 'required',
	request: {
		id: 'pr-1',
		amount: 245,
		currency: 'EUR',
		description: 'Leges bouwvergunning (Legesverordening 2026)',
		state: 'pending',
	},
}

/**
 * A fake renderer instance with its methods and computed bound.
 *
 * @param {object} props The props.
 * @return {object} The instance.
 */
function renderer(props = {}) {
	const emitted = []
	const vm = {
		step: STEP,
		subject: SUBJECT,
		...props,
		$emit: (name, payload) => emitted.push([name, payload]),
		emitted,
	}
	Object.assign(vm, Step.data.call(vm))
	for (const [name, fn] of Object.entries(Step.methods)) {
		vm[name] = typeof fn === 'function' ? fn.bind(vm) : fn
	}
	for (const [name, getter] of Object.entries(Step.computed)) {
		Object.defineProperty(vm, name, {
			get: () => getter.call(vm),
			configurable: true,
		})
	}
	return vm
}

describe('shillinq payment journey step', () => {
	beforeEach(() => {
		vi.restoreAllMocks()
	})

	it('posts the subject to the step route and reports the outcome and request', async () => {
		const post = vi.spyOn(axios, 'post').mockResolvedValue({ data: BLOCKED })
		const vm = renderer()

		await vm.evaluate()

		expect(post).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/journey/payment-step',
			{
				register: 'dossiq',
				schema: 'Zaak',
				objectId: 'zaak-7',
				intakeChannel: 'portal',
			},
		)
		expect(vm.emitted).toEqual([
			['outcome', { outcome: 'blocked', requestId: 'pr-1' }],
		])
		expect(vm.amountLabel).toContain('245,00')
		expect(vm.isPaid).toBe(false)
		expect(vm.loading).toBe(false)
	})

	it('reports noFee without a request id', async () => {
		vi.spyOn(axios, 'post').mockResolvedValue({
			data: { outcome: 'noFee', requestId: null, request: null },
		})
		const vm = renderer()

		await vm.evaluate()

		expect(vm.emitted).toEqual([
			['outcome', { outcome: 'noFee', requestId: null }],
		])
	})

	it('counts an authorized request as paid', async () => {
		vi.spyOn(axios, 'post').mockResolvedValue({
			data: {
				...BLOCKED,
				outcome: 'complete',
				request: { ...BLOCKED.request, state: 'authorized' },
			},
		})
		const vm = renderer()

		await vm.evaluate()

		expect(vm.isPaid).toBe(true)
		expect(vm.emitted[0][1].outcome).toBe('complete')
	})

	it('names the intake channel the step carries', () => {
		expect(
			paymentStepTarget(SUBJECT, { ...STEP, intakeChannel: 'desk' })
				.intakeChannel,
		).toBe('desk')
	})

	it('does not guess a subject that does not name its register, schema and id', async () => {
		const post = vi.spyOn(axios, 'post')
		const vm = renderer({ subject: { as: 'case', id: 'zaak-7' } })

		await vm.evaluate()

		expect(post).not.toHaveBeenCalled()
		expect(vm.emitted).toEqual([])
		expect(vm.error).not.toBe('')
		expect(paymentStepTarget(null, STEP)).toBeNull()
	})

	it('shows the server refusal and reports nothing', async () => {
		vi.spyOn(axios, 'post').mockRejectedValue({
			response: { data: { error: 'No such object.' } },
		})
		const vm = renderer()

		await vm.evaluate()

		expect(vm.error).toBe('No such object.')
		expect(vm.emitted).toEqual([])
		expect(vm.loading).toBe(false)
	})

	it('refuses an answer outside the journey vocabulary', async () => {
		vi.spyOn(axios, 'post').mockResolvedValue({ data: { outcome: 'paid' } })

		await expect(
			evaluatePaymentStep(paymentStepTarget(SUBJECT, STEP)),
		).rejects.toThrow()
	})

	it('registers a mount pair under the provider id shillinq, for a journey in any bundle', () => {
		const register = vi.fn(() => () => {})

		registerJourneyPaymentStep(register)

		expect(PAYMENT_STEP_PROVIDER).toBe('shillinq')
		expect(register).toHaveBeenCalledWith('shillinq', paymentStepPair)
		expect(typeof paymentStepPair.mount).toBe('function')
		expect(typeof paymentStepPair.unmount).toBe('function')
	})
})
