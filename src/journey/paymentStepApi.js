// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The one call shillinq's `payment` journey step makes (leges-at-intake 2.2).

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The outcomes the journey understands (ADR-085 Decision 8).
 *
 * @type {string[]}
 */
export const STEP_OUTCOMES = ['noFee', 'complete', 'blocked', 'unpriced']

/**
 * What the route needs from the journey's subject and step, or null when the
 * subject does not name its register, schema and id.
 *
 * @param {object|null} subject The written object: `{ id, register, schema }`.
 * @param {object|null} step    The step; its `intakeChannel` defaults to `portal`.
 *
 * @return {{register: string, schema: string, objectId: string, intakeChannel: string}|null}
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */
export function paymentStepTarget(subject, step) {
	const [register, schema, objectId] = [
		subject?.register,
		subject?.schema,
		subject?.id,
	].map(asText)
	if ([register, schema, objectId].includes('')) {
		return null
	}
	return { register, schema, objectId, intakeChannel: channelOf(step) }
}

/**
 * A value as text, '' for nothing.
 *
 * @param {*} value The value.
 *
 * @return {string}
 */
function asText(value) {
	return String(value || '')
}

/**
 * The step's intake channel; `portal` when it names none.
 *
 * @param {object|null} step The step.
 *
 * @return {string}
 */
function channelOf(step) {
	const channel = step?.intakeChannel
	return typeof channel === 'string' && channel !== '' ? channel : 'portal'
}

/**
 * Ask shillinq to decide the step for the subject.
 *
 * @param {{register: string, schema: string, objectId: string, intakeChannel: string}} target The subject.
 *
 * @return {Promise<{outcome: string, requestId: ?string, reason: string, request: ?object, payAtIntake: ?string}>}
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */
export async function evaluatePaymentStep(target) {
	const { data } = await axios.post(
		generateUrl('/apps/shillinq/api/journey/payment-step'),
		target,
	)
	if (!data || STEP_OUTCOMES.includes(data.outcome) === false) {
		throw new Error('The fee answer was not understood.')
	}
	return data
}
