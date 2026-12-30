/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The "Cancel appointment" row handler opens the cancel dialog for the row's
 * appointment, and nothing for a row without one.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
 */

import { describe, expect, it, vi } from 'vitest'

const dialog = vi.hoisted(() => ({ spawnDialog: vi.fn(() => Promise.resolve('closed')) }))

vi.mock('@nextcloud/vue/functions/dialog', () => dialog)
vi.mock('../../src/modals/CancelAppointmentModal.vue', () => ({ default: { name: 'CancelAppointmentModal' } }))

const { openCancelAppointment } = await import('../../src/utils/appointmentCancelActions.js')

describe('openCancelAppointment', () => {
	it('opens the dialog with the row as the appointment', async () => {
		const item = { appointmentId: 'a1', status: 'confirmed' }

		await expect(openCancelAppointment({ actionId: 'cancel-appointment', item })).resolves.toBe('closed')
		expect(dialog.spawnDialog).toHaveBeenCalledWith({ name: 'CancelAppointmentModal' }, { appointment: item })
	})

	it('opens nothing for a row without an appointment id', () => {
		dialog.spawnDialog.mockClear()

		expect(openCancelAppointment({ item: { status: 'confirmed' } })).toBeUndefined()
		expect(openCancelAppointment(undefined)).toBeUndefined()
		expect(dialog.spawnDialog).not.toHaveBeenCalled()
	})
})
