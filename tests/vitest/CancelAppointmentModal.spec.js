/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * CancelAppointmentModal.vue driven through its template: the terms recorded
 * on the appointment, the DELETE with the chosen reason, the fee and refund
 * the server answered, and the refusal the server gives. Only HTTP and
 * Nextcloud globals are mocked.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { renderWithStandIns, vnodeText } from './helpers/standInRender.js'

const http = vi.hoisted(() => ({ delete: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (all, key) =>
			key in vars ? String(vars[key]) : all,
		),
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		'/index.php' + url.replace(/\{(\w+)\}/g, (all, key) => encodeURIComponent(params[key] ?? all)),
}))
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: (await import('@nextcloud/vue')).CnDialog,
}))
vi.mock('@nextcloud/vue', async () => {
	const { standIn } = await import('./helpers/standInRender.js')
	return {
		NcButton: standIn('NcButton'),
		CnDialog: standIn('CnDialog'),
		NcSelect: standIn('NcSelect'),
	}
})

const { default: CancelAppointmentModal } =
	await import('../../src/modals/CancelAppointmentModal.vue')

const appointment = {
	appointmentId: 'a 1',
	customerId: 'Sanne de Vries',
	serviceId: 'Betalingsregeling bespreken',
	startTime: '2026-10-08T15:00:00Z',
	endTime: '2026-10-08T15:45:00Z',
	appointmentCost: 10000,
	appliedPolicy: {
		lateFeeBrackets: [
			{ daysBeforeStart: 2, feeType: 'percentage', feeAmount: 20 },
			{ daysBeforeStart: 0, feeType: 'fixed', feeAmount: 10000 },
		],
	},
}

beforeEach(() => {
	http.delete.mockReset()
})

describe('CancelAppointmentModal', () => {
	it('shows the appointment and the terms recorded on it', async () => {
		const view = await renderWithStandIns(CancelAppointmentModal, { props: { appointment } })

		expect(view.standIns('CnDialog')[0].name).toBe('Cancel appointment')
		const terms = vnodeText(view.byTestId('cancel-appointment-terms'))
		expect(terms).toContain('Less than 2 days before the start: a fee of 20 percent')
		expect(terms).toContain('Less than 0 days before the start: a fee of EUR 100,00')
		expect(view.html).toContain('EUR 100,00')
	})

	it('shows the fee and refund a cancellation now would give', async () => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date('2026-10-08T03:00:00Z'))
		const late = {
			...appointment,
			appliedPolicy: { lateFeeBrackets: [{ daysBeforeStart: 0, feeType: 'percentage', feeAmount: 20 }, { daysBeforeStart: 2, feeAmount: 0 }] },
		}
		const view = await renderWithStandIns(CancelAppointmentModal, { props: { appointment: late } })
		vi.useRealTimers()

		expect(vnodeText(view.byTestId('cancel-appointment-estimate'))).toBe(
			'Cancelling now costs EUR 20,00 in cancellation fees. The customer gets EUR 80,00 back.',
		)
	})

	it('says a policy without brackets refunds everything', async () => {
		const view = await renderWithStandIns(CancelAppointmentModal, {
			props: { appointment: { ...appointment, appliedPolicy: {} } },
		})

		expect(vnodeText(view.byTestId('cancel-appointment-terms'))).toContain('No cancellation fee: the whole amount is refunded.')
	})

	it('cancels with the chosen reason and shows the fee and refund the server set', async () => {
		const onClose = vi.fn()
		const view = await renderWithStandIns(CancelAppointmentModal, { props: { appointment, onClose } })
		view.standIns('NcSelect')[0]['onUpdate:modelValue']('double_booked')
		http.delete.mockResolvedValue({ data: { refundAmount: 8000, refundStatus: 'pending', cancelledBy: 'fleur' } })

		await view.byTestId('cancel-appointment-submit').props.onClick()

		expect(http.delete).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/v1/appointments/a%201',
			{ params: { reason: 'double_booked' } },
		)
		const result = vnodeText((await view.rerender()).byTestId('cancel-appointment-result'))
		expect(result).toContain('EUR 20,00')
		expect(result).toContain('EUR 80,00')
		expect(result).toContain('Pending')

		view.vm.close()
		expect(onClose).toHaveBeenCalledWith({ refundAmount: 8000, refundStatus: 'pending', cancelledBy: 'fleur' })
	})

	it('shows the refusal the server gave, or a general line', async () => {
		const view = await renderWithStandIns(CancelAppointmentModal, { props: { appointment } })
		http.delete.mockRejectedValueOnce({ response: { data: { message: 'Appointment is already cancelled' } } })

		await view.byTestId('cancel-appointment-submit').props.onClick()
		expect(vnodeText((await view.rerender()).byTestId('cancel-appointment-error'))).toBe('Appointment is already cancelled')

		http.delete.mockRejectedValueOnce(new Error('network'))
		await view.byTestId('cancel-appointment-submit').props.onClick()
		expect(view.vm.error).toBe('The appointment could not be cancelled.')
		expect(view.vm.result).toBe(null)
	})

	it('offers the reasons the server accepts', async () => {
		const view = await renderWithStandIns(CancelAppointmentModal, { props: { appointment } })

		expect(view.standIns('NcSelect')[0].options.map((option) => option.id)).toEqual(
			['customer_request', 'double_booked', 'schedule_conflict', 'payment_issue', 'no_show', 'other'],
		)
	})
})
