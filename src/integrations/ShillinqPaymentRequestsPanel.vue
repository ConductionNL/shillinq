<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 ShillinqPaymentRequestsPanel — the render surface of the
 `shillinq-payment-requests-panel` leaf (REQ-SOPR-004).

 It shows the payment requests standing on the host object and offers the two
 actions the requirement names: send the payment link to the debtor, and
 record that the money arrived another way. It reads through OpenRegister's
 generic per-object integration endpoint, so the host object identity arrives
 from the registry and no case app is ever named here.

 Both actions run against shillinq's own controller, which refuses a caller
 without `payment.administer` before it writes anything. The panel shows that
 refusal as the server words it.
-->
<template>
	<div
		v-if="!summarised"
		class="shillinq-payment-requests-panel"
		data-testid="shillinq-payment-requests-panel">
		<NcLoadingIcon v-if="loading" :size="24" />

		<div v-else-if="error" class="shillinq-leaf__error" role="alert">
			{{ error }}
		</div>

		<template v-else>
			<p v-if="feeLine" class="shillinq-leaf__fee">
				{{ feeLine }}
			</p>

			<div v-if="canRaiseLeges" class="shillinq-leaf__actions">
				<NcButton
					:disabled="raising"
					variant="primary"
					data-testid="shillinq-raise-leges"
					@click="raise">
					{{ raiseLabel }}
				</NcButton>
			</div>

			<p
				v-if="raiseNotice"
				class="shillinq-leaf__notice"
				role="status"
				data-testid="shillinq-raise-leges-notice">
				{{ raiseNotice }}
			</p>

			<p
				v-if="onlinePaymentOff"
				class="shillinq-leaf__notice"
				role="status"
				data-testid="shillinq-online-payment-off">
				{{ onlinePaymentOffLabel }}
			</p>

			<p
				v-if="requests.length === 0 && !carded"
				class="shillinq-leaf__empty"
				data-testid="shillinq-payment-requests-empty">
				{{ emptyLabel }}
			</p>

			<ul v-else-if="requests.length > 0" class="shillinq-leaf__list">
				<li
					v-for="request in requests"
					:key="request.id"
					class="shillinq-leaf__row"
					:data-testid="`shillinq-payment-request-${request.id}`">
					<div class="shillinq-leaf__row-head">
						<span class="shillinq-leaf__amount">{{
							amountOf(request)
						}}</span>
						<span class="shillinq-leaf__state">{{
							stateOf(request)
						}}</span>
					</div>

					<p v-if="request.description" class="shillinq-leaf__description">
						{{ request.description }}
					</p>

					<p v-if="dueLine(request)" class="shillinq-leaf__due">
						{{ dueLine(request) }}
					</p>

					<div class="shillinq-leaf__actions">
						<NcButton
							:disabled="busyId === request.id || onlinePaymentOff"
							:title="onlinePaymentOff ? onlinePaymentOffLabel : undefined"
							variant="secondary"
							:data-testid="`shillinq-send-link-${request.id}`"
							@click="send(request)">
							{{ sendLabel }}
						</NcButton>
						<NcButton
							:disabled="busyId === request.id"
							variant="tertiary"
							:data-testid="`shillinq-settle-${request.id}`"
							@click="openSettle(request)">
							{{ settleLabel }}
						</NcButton>
					</div>

					<form
						v-if="settleFor === request.id"
						class="shillinq-leaf__settle"
						@submit.prevent="settle(request)">
						<label :for="`shillinq-settle-method-${request.id}`">
							{{ methodLabel }}
						</label>
						<select
							:id="`shillinq-settle-method-${request.id}`"
							v-model="settleForm.method">
							<option
								v-for="option in settlementMethods"
								:key="option.value"
								:value="option.value">
								{{ option.label }}
							</option>
						</select>

						<label :for="`shillinq-settle-reference-${request.id}`">
							{{ referenceLabel }}
						</label>
						<input
							:id="`shillinq-settle-reference-${request.id}`"
							v-model="settleForm.settlementReference"
							type="text"
							:placeholder="referencePlaceholder" />

						<label :for="`shillinq-settle-reason-${request.id}`">
							{{ reasonLabel }}
						</label>
						<input
							:id="`shillinq-settle-reason-${request.id}`"
							v-model="settleForm.reason"
							type="text" />

						<div class="shillinq-leaf__actions">
							<NcButton
								:disabled="busyId === request.id"
								variant="primary"
								type="submit">
								{{ confirmSettleLabel }}
							</NcButton>
							<NcButton variant="tertiary" @click="closeSettle">
								{{ cancelLabel }}
							</NcButton>
						</div>
					</form>

					<p
						v-if="notices[request.id]"
						class="shillinq-leaf__notice"
						role="status">
						{{ notices[request.id] }}
					</p>
				</li>
			</ul>
		</template>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import {
	formatAmount,
	PAYMENT_REQUESTS_DATA_LEAF,
	hostIdentity,
	raiseLeges,
	sendPaymentLink,
	settleByOtherMeans,
} from './leafApi.js'
import { leafHostPanelMixin } from './leafHostPanel.js'
import { leafReportMixin } from './leafReport.js'

/**
 * States in which a leges request no longer stands open, so the fee may be
 * raised again.
 *
 * @type {string[]}
 */
const CLOSED_STATES = ['failed', 'expired', 'voided', 'refunded', 'credited']

/**
 * The payment-request panel mounted by the `shillinq-payment-requests-panel`
 * leaf. See the file-level comment for what it shows and what it refuses.
 */
export default {
	name: 'ShillinqPaymentRequestsPanel',

	components: {
		NcButton,
		NcLoadingIcon,
	},

	mixins: [leafReportMixin, leafHostPanelMixin],

	data() {
		return {
			requests: [],
			fee: null,
			onlinePayment: null,
			loading: false,
			error: '',
			busyId: '',
			raising: false,
			raiseNotice: '',
			settleFor: '',
			notices: {},
			settleForm: {
				method: 'pin',
				settlementReference: '',
				reason: '',
			},
		}
	},

	computed: {
		/**
		 * What this leaf reports to a carding host or a "linked" card.
		 *
		 * @return {object} The report.
		 * @spec openspec/specs/leaves-library-card/spec.md#requirement-the-finance-leaves-report-to-the-library-card-and-the-linked-card
		 */
		leafReport() {
			return {
				count: this.requests.length,
				emptyLabel: this.emptyLabel,
				noun: t('shillinq', 'fees and payments'),
				rows: this.requests.map((request) => ({
					label: [this.amountOf(request), this.stateOf(request)]
						.filter((part) => part !== '')
						.join(' · '),
					icon: 'CashMultiple',
				})),
			}
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		emptyLabel() {
			return t(
				'shillinq',
				'Nobody has been asked to pay anything on this record yet.',
			)
		},

		/**
		 * Whether the leaf reports that no live payment provider is bound, so
		 * no payment link can be created and Send payment link is disabled.
		 *
		 * @return {boolean} True when online payment is not set up.
		 * @spec openspec/changes/receivables-payment-links/tasks.md#task-3.3
		 */
		onlinePaymentOff() {
			return Boolean(this.onlinePayment) && this.onlinePayment.live === false
		},

		/**
		 * Why Send payment link is disabled, and where to set it up.
		 *
		 * @return {string} The reason.
		 * @spec openspec/changes/receivables-payment-links/tasks.md#task-3.3
		 */
		onlinePaymentOffLabel() {
			return t('shillinq', 'Online payment is not set up: configure a payment source in integriq.')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		sendLabel() {
			return t('shillinq', 'Send payment link')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		settleLabel() {
			return t('shillinq', 'Mark paid by other means')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		confirmSettleLabel() {
			return t('shillinq', 'Record the payment')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		cancelLabel() {
			return t('shillinq', 'Cancel')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		methodLabel() {
			return t('shillinq', 'How the money arrived')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		referenceLabel() {
			return t('shillinq', 'Reference')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		referencePlaceholder() {
			return t('shillinq', 'What the bank statement will show')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		reasonLabel() {
			return t('shillinq', 'Reason, which a waiver needs')
		},

		/** @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004) */
		settlementMethods() {
			return [
				{ value: 'pin', label: t('shillinq', 'Pin at the counter') },
				{ value: 'cash', label: t('shillinq', 'Cash at the counter') },
				{ value: 'bank-transfer', label: t('shillinq', 'Bank transfer') },
				{ value: 'waived', label: t('shillinq', 'Waived') },
				{ value: 'other', label: t('shillinq', 'Another way') },
			]
		},

		/**
		 * The published fee for this record's type, so a clerk reads the tariff
		 * here instead of in a verordening (REQ-SOPR-008).
		 *
		 * @return {string} The line, or an empty string when no fee is published.
		 *
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		feeLine() {
			if (this.fee === null || typeof this.fee !== 'object') {
				return ''
			}
			const amount = formatAmount(this.fee.amount, this.fee.currency)
			if (amount === '') {
				return ''
			}
			return t('shillinq', 'Published fee for this record: {amount}', {
				amount,
			})
		},

		/**
		 * Whether the desk may raise the published fee here: a fee with an
		 * amount is published for this record's type and no leges request is
		 * still open on it, so one click cannot ask twice (REQ-SOPR-008).
		 *
		 * @return {boolean} True when "Raise leges request" is offered.
		 *
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		canRaiseLeges() {
			if (this.feeLine === '') {
				return false
			}
			return this.requests.some((request) => request.requestType === 'leges'
				&& CLOSED_STATES.includes(String(request.state || '')) === false) === false
		},

		/**
		 * The action's label, with the amount the clerk will ask for.
		 *
		 * @return {string} The label.
		 *
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		raiseLabel() {
			return t('shillinq', 'Raise leges request ({amount})', {
				amount: formatAmount(this.fee.amount, this.fee.currency),
			})
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the requests standing on the host object.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		async load() {
			await this.readHostLeaf(PAYMENT_REQUESTS_DATA_LEAF, {
				apply: (envelope) => {
					this.requests = Array.isArray(envelope.items) ? envelope.items : []
					this.fee = envelope.fee || null
					this.onlinePayment = envelope.onlinePayment && typeof envelope.onlinePayment === 'object'
						? envelope.onlinePayment
						: null
				},
				failedText: () => t('shillinq', 'The payment requests could not be read.'),
			})
		},

		/**
		 * The amount, formatted.
		 *
		 * @param {object} request One request.
		 * @return {string} The amount.
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		amountOf(request) {
			return formatAmount(request.amount, request.currency)
		},

		/**
		 * What the request reports once counter payments are counted in.
		 *
		 * @param {object} request One request.
		 * @return {string} The reported state.
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		stateOf(request) {
			const reported = request.reported
			if (reported && typeof reported === 'object' && reported.state) {
				return String(reported.state)
			}
			return String(request.state || '')
		},

		/**
		 * The due line, when the request carries a date.
		 *
		 * @param {object} request One request.
		 * @return {string} The line, or an empty string.
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		dueLine(request) {
			if (!request.dueAt) {
				return ''
			}
			return t('shillinq', 'Due {date}', {
				date: String(request.dueAt).slice(0, 10),
			})
		},

		/**
		 * Mail the payment link to the debtor.
		 *
		 * @param {object} request The request to send.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		async send(request) {
			this.busyId = request.id
			this.notices = { ...this.notices, [request.id]: '' }
			try {
				await sendPaymentLink(request.id)
				this.notices = {
					...this.notices,
					[request.id]: t(
						'shillinq',
						'The payment link went out to the debtor.',
					),
				}
			} catch (e) {
				this.notices = { ...this.notices, [request.id]: this.refusal(e) }
			} finally {
				this.busyId = ''
			}
		},

		/**
		 * Open the settlement form for one request.
		 *
		 * @param {object} request The request.
		 * @return {void}
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		openSettle(request) {
			this.settleFor = request.id
			this.settleForm = { method: 'pin', settlementReference: '', reason: '' }
		},

		/**
		 * Close the settlement form.
		 *
		 * @return {void}
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		closeSettle() {
			this.settleFor = ''
		},

		/**
		 * Raise the published fee as one pending leges request on this record,
		 * then read the list again so the panel shows it with its link
		 * (REQ-SOPR-008).
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		async raise() {
			this.raising = true
			this.raiseNotice = ''
			try {
				await raiseLeges(hostIdentity(this.$props))
				this.raiseNotice = t('shillinq', 'The leges request is on the record.')
				await this.load()
			} catch (e) {
				this.raiseNotice = this.refusal(e)
			} finally {
				this.raising = false
			}
		},

		/**
		 * Record that the money arrived another way.
		 *
		 * @param {object} request The request to settle.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
		 */
		async settle(request) {
			this.busyId = request.id
			this.notices = { ...this.notices, [request.id]: '' }
			try {
				await settleByOtherMeans(request.id, {
					method: this.settleForm.method,
					settlementReference: this.settleForm.settlementReference,
					amount: 0,
					reason: this.settleForm.reason,
				})
				this.settleFor = ''
				this.notices = {
					...this.notices,
					[request.id]: t('shillinq', 'The payment is on the record.'),
				}
				await this.load()
			} catch (e) {
				this.notices = { ...this.notices, [request.id]: this.refusal(e) }
			} finally {
				this.busyId = ''
			}
		},

	},
}
</script>

<style scoped src="./leafPanel.css"></style>

<style scoped>
.shillinq-payment-requests-panel {
	padding: 8px;
}

.shillinq-leaf__state {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.shillinq-leaf__description,
.shillinq-leaf__due,
.shillinq-leaf__fee,
.shillinq-leaf__empty {
	color: var(--color-text-maxcontrast);
	margin: 4px 0;
}

.shillinq-leaf__actions {
	display: flex;
	gap: 8px;
	margin-top: 8px;
	flex-wrap: wrap;
}

.shillinq-leaf__settle {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-top: 8px;
}

.shillinq-leaf__settle input,
.shillinq-leaf__settle select {
	width: 100%;
}
</style>
