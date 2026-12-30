// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// bookings-cancellation-rules: the named handler for the "Cancel appointment"
// row action on Appointments. CnIndexPage resolves a named row handler against
// `customComponents` (src/main.js) and calls it with `{ actionId, item }`; it
// opens the dialog with spawnDialog.

import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import CancelAppointmentModal from '../modals/CancelAppointmentModal.vue'

/**
 * Row action: open the cancel dialog for the row's appointment.
 *
 * @param {{item: object}} scope The row scope.
 * @return {Promise<unknown>|undefined} The dialog's close payload, or undefined without an appointment.
 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
 */
export function openCancelAppointment(scope) {
	const appointment = scope?.item
	if (!appointment || String(appointment.appointmentId || '') === '') {
		return undefined
	}
	return spawnDialog(CancelAppointmentModal, { appointment })
}
