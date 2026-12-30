<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 CancelAppointmentModal: an administrator cancels an appointment
 (bookings-cancellation-rules, board shillinq/ShCancelAppointment).

 The dialog shows the appointment, the cancellation terms recorded on it when
 it was made (`appliedPolicy`), and a reason. Cancelling sends
 DELETE /api/v1/appointments/{appointmentId}; the dialog then shows the
 cancellation fee, the refund and the refund's status as the server set them.

 Opened with spawnDialog from the "Cancel appointment" row action on
 Appointments (src/utils/appointmentCancelActions.js), so it lives in its own
 file (hydra gate-13).

 @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
-->

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect } from '@nextcloud/vue'
import { estimateRefund } from '../utils/cancellationRefund.js'

/**
 * The reasons an administrator can give, as CancellationService::REASONS has them.
 *
 * @type {string[]}
 */
export const CANCEL_REASONS = ['customer_request', 'double_booked', 'schedule_conflict', 'payment_issue', 'no_show', 'other']

export default {
	name: 'CancelAppointmentModal',
	components: { CnDialog, NcButton, NcSelect },
	props: {
		/** The appointment row to cancel. */
		appointment: { type: Object, required: true },
	},

	emits: ['close'],
	data() {
		return { reason: 'customer_request', submitting: false, result: null, error: '' }
	},

	computed: {
		/**
		 * The id of the appointment being cancelled.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		appointmentId() {
			return String(this.appointment?.appointmentId || '')
		},

		/**
		 * The late-fee brackets of the policy recorded on the appointment.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		brackets() {
			const list = this.appointment?.appliedPolicy?.lateFeeBrackets
			return Array.isArray(list) ? list : []
		},

		/**
		 * The appointment time as one line.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		when() {
			const start = this.appointment?.startTime || ''
			const end = this.appointment?.endTime || ''
			return end ? t('shillinq', '{start} to {end}', { start, end }) : (start || '—')
		},

		/**
		 * The fee and refund the recorded policy gives for a cancellation now.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		estimate() {
			return estimateRefund(this.appointment)
		},

		/**
		 * The fee kept once the refund is known.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		fee() {
			return Math.max(0, Number(this.appointment?.appointmentCost || 0) - Number(this.result?.refundAmount || 0))
		},

		/**
		 * The reasons an administrator can pick, labelled.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		reasonOptions() {
			const labels = {
				customer_request: t('shillinq', 'The customer asked for it'),
				double_booked: t('shillinq', 'Double booked'),
				schedule_conflict: t('shillinq', 'Schedule conflict'),
				payment_issue: t('shillinq', 'Payment problem'),
				no_show: t('shillinq', 'No-show'),
				other: t('shillinq', 'Other'),
			}
			return CANCEL_REASONS.map((id) => ({ id, label: labels[id] }))
		},

		/**
		 * The refund status as a label.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		refundStatusLabel() {
			const labels = {
				pending: t('shillinq', 'Pending'),
				processed: t('shillinq', 'Paid'),
				failed: t('shillinq', 'Failed'),
			}
			const status = String(this.result?.refundStatus || '')
			return labels[status] || status
		},
	},

	methods: {
		t,
		/**
		 * An amount in cents as euros.
		 *
		 * @param {number|string} cents The amount in cents.
		 * @return {string} The amount, for example "EUR 80,00".
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		money(cents) {
			return 'EUR ' + (Number(cents || 0) / 100).toFixed(2).replace('.', ',')
		},

		/**
		 * One late-fee bracket as a sentence.
		 *
		 * @param {object} bracket The bracket: daysBeforeStart, feeType, feeAmount.
		 * @return {string} The sentence.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		bracketText(bracket) {
			const days = Number(bracket?.daysBeforeStart || 0)
			if (bracket?.feeType === 'fixed') {
				return t('shillinq', 'Less than {days} days before the start: a fee of {amount}', { days, amount: this.money(bracket.feeAmount) })
			}
			return t('shillinq', 'Less than {days} days before the start: a fee of {percentage} percent', { days, percentage: Number(bracket?.feeAmount || 0) })
		},

		/**
		 * Cancel the appointment through the route and keep the answer.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		async submit() {
			this.submitting = true
			this.error = ''
			try {
				const url = generateUrl('/apps/shillinq/api/v1/appointments/{appointmentId}', { appointmentId: this.appointmentId })
				const response = await axios.delete(url, { params: { reason: this.reason } })
				this.result = response.data
			} catch (error) {
				this.error = String(error?.response?.data?.message || t('shillinq', 'The appointment could not be cancelled.'))
			} finally {
				this.submitting = false
			}
		},

		/**
		 * Close the dialog, handing the result to the opener.
		 *
		 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
		 */
		close() {
			this.$emit('close', this.result)
		},
	},
}
</script>

<template>
	<CnDialog
		:name="t('shillinq', 'Cancel appointment')"
		size="normal"
		data-testid="cancel-appointment-modal"
		@closing="close">
		<div class="cap">
			<dl class="cap__facts">
				<dt>{{ t('shillinq', 'Customer') }}</dt>
				<dd>{{ appointment.customerId || '—' }}</dd>
				<dt>{{ t('shillinq', 'Service') }}</dt>
				<dd>{{ appointment.serviceId || '—' }}</dd>
				<dt>{{ t('shillinq', 'When') }}</dt>
				<dd>{{ when }}</dd>
				<dt>{{ t('shillinq', 'Amount') }}</dt>
				<dd>{{ money(appointment.appointmentCost) }}</dd>
			</dl>

			<section class="cap__terms" data-testid="cancel-appointment-terms">
				<h3>{{ t('shillinq', 'Terms that came with this appointment') }}</h3>
				<ul v-if="brackets.length > 0">
					<li v-for="(bracket, index) in brackets" :key="index">
						{{ bracketText(bracket) }}
					</li>
				</ul>
				<p v-else>
					{{ t('shillinq', 'No cancellation fee: the whole amount is refunded.') }}
				</p>
				<p class="cap__hint">
					{{ t('shillinq', 'The terms were recorded when the appointment was made. A later change to the policy does not change them.') }}
				</p>
			</section>

			<template v-if="!result">
				<p data-testid="cancel-appointment-estimate">
					{{ t('shillinq', 'Cancelling now costs {fee} in cancellation fees. The customer gets {refund} back.', { fee: money(estimate.fee), refund: money(estimate.refund) }) }}
				</p>
				<NcSelect
					v-model="reason"
					:options="reasonOptions"
					label="label"
					:reduce="(option) => option.id"
					:clearable="false"
					:inputLabel="t('shillinq', 'Reason')"
					data-testid="cancel-appointment-reason" />
				<p class="cap__hint">
					{{ t('shillinq', 'After cancelling, the appointment shows who cancelled it, when and why, and the refund goes to the payment provider. This cannot be undone.') }}
				</p>
			</template>

			<dl v-else class="cap__facts" data-testid="cancel-appointment-result">
				<dt>{{ t('shillinq', 'Cancellation fee') }}</dt>
				<dd>{{ money(fee) }}</dd>
				<dt>{{ t('shillinq', 'Refund') }}</dt>
				<dd>{{ money(result.refundAmount) }}</dd>
				<dt>{{ t('shillinq', 'Refund status') }}</dt>
				<dd>{{ refundStatusLabel }}</dd>
			</dl>

			<p
				v-if="error"
				class="cap__error"
				role="alert"
				data-testid="cancel-appointment-error">
				{{ error }}
			</p>
		</div>

		<template #actions>
			<NcButton @click="close">
				{{ result ? t('shillinq', 'Close') : t('shillinq', 'Keep appointment') }}
			</NcButton>
			<NcButton
				v-if="!result"
				variant="error"
				:disabled="submitting || appointmentId === ''"
				data-testid="cancel-appointment-submit"
				@click="submit">
				{{ t('shillinq', 'Cancel appointment') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<style scoped>
.cap {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline, 4px);
	padding-block-end: calc(var(--default-grid-baseline, 4px) * 2);
}

.cap__facts {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: var(--default-grid-baseline, 4px) calc(var(--default-grid-baseline, 4px) * 4);
}

.cap__facts dt {
	font-weight: bold;
}

.cap__hint {
	color: var(--color-text-maxcontrast);
}

.cap__error {
	color: var(--color-error-text);
}
</style>
