/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The refund estimate the cancel dialog shows follows the server's brackets:
 * the largest threshold the cancellation clears, else the smallest one, with
 * percentage and fixed fees capped at the cost.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
 */

import { describe, expect, it } from 'vitest'
import { estimateRefund } from '../../src/utils/cancellationRefund.js'

const policy = {
	lateFeeBrackets: [
		{ daysBeforeStart: 0, feeType: 'percentage', feeAmount: 20 },
		{ daysBeforeStart: 2, feeType: 'percentage', feeAmount: 0 },
	],
}
const appointment = { appointmentCost: 10000, startTime: '2026-10-08T15:00:00Z', appliedPolicy: policy }

describe('estimateRefund', () => {
	it('charges the late bracket twelve hours before the start: EUR 20 fee, EUR 80 back', () => {
		expect(estimateRefund(appointment, new Date('2026-10-08T03:00:00Z'))).toEqual({ fee: 2000, refund: 8000 })
	})

	it('refunds everything when the free threshold is cleared', () => {
		expect(estimateRefund(appointment, new Date('2026-10-05T15:00:00Z'))).toEqual({ fee: 0, refund: 10000 })
	})

	it('caps a fixed fee and a percentage above 100 at the cost', () => {
		const fixed = { ...appointment, appliedPolicy: { lateFeeBrackets: [{ daysBeforeStart: 5, feeType: 'fixed', feeAmount: 25000 }] } }
		const over = { ...appointment, appliedPolicy: { lateFeeBrackets: [{ daysBeforeStart: 5, feeAmount: 150 }] } }

		expect(estimateRefund(fixed, new Date('2026-10-08T03:00:00Z'))).toEqual({ fee: 10000, refund: 0 })
		expect(estimateRefund(over, new Date('2026-10-08T03:00:00Z'))).toEqual({ fee: 10000, refund: 0 })
	})

	it('refunds the whole cost without brackets, a start or a cost', () => {
		expect(estimateRefund({ ...appointment, appliedPolicy: {} })).toEqual({ fee: 0, refund: 10000 })
		expect(estimateRefund({ ...appointment, startTime: '' })).toEqual({ fee: 0, refund: 10000 })
		expect(estimateRefund({ ...appointment, appointmentCost: 0 })).toEqual({ fee: 0, refund: 0 })
	})
})
