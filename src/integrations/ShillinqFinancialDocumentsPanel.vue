<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 ShillinqFinancialDocumentsPanel: the render surface of the
 `shillinq-financial-documents-panel` leaf (REQ-FDO-003, REQ-FDO-004).

 It lists the quotes, invoices, credit notes, payment requests and payouts
 linked to the host object and offers the acts the caller holds: issue an
 invoice on the object, request payment of an outstanding invoice, send a
 payment link, and record money that arrived another way. A placement narrows
 it with `kinds` and `actions`. The server refuses every act on its own
 grant; the panel shows the refusal as the server words it.
-->
<template>
	<div
		v-if="!summarised"
		class="shillinq-financial-documents-panel"
		data-testid="shillinq-financial-documents-panel">
		<NcLoadingIcon v-if="loading" :size="24" />

		<div v-else-if="error" class="shillinq-leaf__error" role="alert">
			{{ error }}
		</div>

		<template v-else>
			<div v-if="topActs.length > 0 && !carded" class="shillinq-leaf__actions">
				<NcButton
					v-for="topAct in topActs"
					:key="topAct.id"
					variant="secondary"
					:data-testid="`shillinq-${topAct.id}`"
					:disabled="topAct.id === 'raise-leges' && raising"
					@click="runTopAct(topAct.id)">
					{{ topAct.label }}
				</NcButton>
			</div>

			<p
				v-if="raiseNotice"
				class="shillinq-leaf__notice"
				role="status"
				data-testid="shillinq-raise-leges-notice">
				{{ raiseNotice }}
			</p>

			<form
				v-if="formFor !== ''"
				class="shillinq-leaf__form"
				:data-testid="`shillinq-${formFor}-form`"
				@submit.prevent="submitForm">
				<label for="shillinq-form-amount">{{ amountLabel }}</label>
				<input
					id="shillinq-form-amount"
					v-model="form.amount"
					type="number"
					min="0.01"
					step="0.01"
					required />
				<label for="shillinq-form-description">{{ descriptionLabel }}</label>
				<input
					id="shillinq-form-description"
					v-model="form.description"
					type="text" />
				<label for="shillinq-form-name">{{
					formFor === 'raise-payout' ? payeeNameLabel : debtorNameLabel
				}}</label>
				<input
					id="shillinq-form-name"
					v-model="form.name"
					type="text"
					required />
				<template v-if="formFor === 'raise-payout'">
					<label for="shillinq-form-iban">{{ ibanLabel }}</label>
					<input
						id="shillinq-form-iban"
						v-model="form.iban"
						type="text"
						required />
				</template>
				<template v-else>
					<label for="shillinq-form-email">{{ debtorEmailLabel }}</label>
					<input
						id="shillinq-form-email"
						v-model="form.email"
						type="email"
						autocomplete="email"
						required />
				</template>
				<div class="shillinq-leaf__actions">
					<NcButton
						:disabled="busyId === 'form'"
						variant="primary"
						type="submit">
						{{ confirmLabelFor(formFor) }}
					</NcButton>
					<NcButton variant="tertiary" @click="formFor = ''">
						{{ cancelLabel }}
					</NcButton>
				</div>
			</form>

			<p v-if="notices.form" class="shillinq-leaf__notice" role="status">
				{{ notices.form }}
			</p>

			<p
				v-if="visibleRows.length === 0 && !carded"
				class="shillinq-leaf__empty"
				data-testid="shillinq-financial-documents-empty">
				{{ emptyLabel }}
			</p>

			<ul v-else-if="visibleRows.length > 0" class="shillinq-leaf__list">
				<li
					v-for="row in visibleRows"
					:key="row.id"
					class="shillinq-leaf__row"
					:data-testid="`shillinq-financial-document-${row.id}`">
					<div class="shillinq-leaf__row-head">
						<span>{{ titleOf(row) }}</span>
						<span class="shillinq-leaf__state">{{ stateOf(row) }}</span>
					</div>

					<p v-if="row.restricted" class="shillinq-leaf__description">
						{{ restrictedLabel }}
					</p>
					<p v-else-if="dueLine(row)" class="shillinq-leaf__due">
						{{ dueLine(row) }}
					</p>

					<div
						v-if="row.path || rowActs(row).length > 0"
						class="shillinq-leaf__actions">
						<NcButton
							v-if="row.path"
							variant="tertiary"
							:href="pageOf(row)">
							{{ openLabel }}
						</NcButton>
						<NcButton
							v-if="rowActs(row).includes('request-payment')"
							:disabled="busyId === row.id"
							variant="secondary"
							:data-testid="`shillinq-request-payment-${row.id}`"
							@click="requestPayment(row)">
							{{ requestPaymentLabel }}
						</NcButton>
						<NcButton
							v-if="rowActs(row).includes('credit-invoice')"
							:disabled="busyId === row.id"
							variant="tertiary"
							:data-testid="`shillinq-credit-invoice-${row.id}`"
							@click="credit(row)">
							{{ creditLabel }}
						</NcButton>
						<NcButton
							v-if="rowActs(row).includes('send-link')"
							:disabled="busyId === row.id"
							variant="secondary"
							:data-testid="`shillinq-send-link-${row.id}`"
							@click="send(row)">
							{{ sendLabel }}
						</NcButton>
						<NcButton
							v-if="rowActs(row).includes('record-payment')"
							:disabled="busyId === row.id"
							variant="tertiary"
							:data-testid="`shillinq-settle-${row.id}`"
							@click="openSettle(row)">
							{{ settleLabel }}
						</NcButton>
					</div>

					<form
						v-if="settleFor === row.id"
						class="shillinq-leaf__form"
						@submit.prevent="settle(row)">
						<label :for="`shillinq-settle-method-${row.id}`">{{
							methodLabel
						}}</label>
						<select
							:id="`shillinq-settle-method-${row.id}`"
							v-model="settleForm.method">
							<option
								v-for="option in settlementMethods"
								:key="option.value"
								:value="option.value">
								{{ option.label }}
							</option>
						</select>
						<label :for="`shillinq-settle-reference-${row.id}`">{{
							referenceLabel
						}}</label>
						<input
							:id="`shillinq-settle-reference-${row.id}`"
							v-model="settleForm.settlementReference"
							type="text" />
						<label :for="`shillinq-settle-reason-${row.id}`">{{
							reasonLabel
						}}</label>
						<input
							:id="`shillinq-settle-reason-${row.id}`"
							v-model="settleForm.reason"
							type="text" />
						<div class="shillinq-leaf__actions">
							<NcButton
								:disabled="busyId === row.id"
								variant="primary"
								type="submit">
								{{ confirmSettleLabel }}
							</NcButton>
							<NcButton variant="tertiary" @click="settleFor = ''">
								{{ cancelLabel }}
							</NcButton>
						</div>
					</form>

					<p
						v-if="notices[row.id]"
						class="shillinq-leaf__notice"
						role="status">
						{{ notices[row.id] }}
					</p>
				</li>
			</ul>
		</template>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import {
	createQuote,
	creditInvoice,
	FINANCIAL_DOCUMENTS_DATA_LEAF,
	formatAmount,
	hostIdentity,
	issueInvoice,
	raiseLeges,
	raisePayout,
	requestInvoicePayment,
	sendPaymentLink,
	settleByOtherMeans,
} from './leafApi.js'
import { leafHostPanelMixin } from './leafHostPanel.js'
import { leafReportMixin } from './leafReport.js'

/**
 * Every kind the leaf lists, in the order a placement names them.
 *
 * @type {string[]}
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
 */
export const ALL_KINDS = [
	'quote',
	'invoice',
	'credit-note',
	'payment-request',
	'payout',
]

/**
 * Every act the panel can offer.
 *
 * @type {string[]}
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
 */
export const ALL_ACTIONS = [
	'issue-invoice',
	'new-quote',
	'raise-payout',
	'raise-leges',
	'request-payment',
	'credit-invoice',
	'send-link',
	'record-payment',
]

/**
 * The row acts in the order they are offered: the row kind and payment
 * states they apply to, and the grant that must be exactly true.
 */
const ROW_ACTS = [
	{ kind: 'invoice', states: ['outstanding'], grant: 'requestPayment', acts: ['request-payment'] },
	{ kind: 'invoice', states: ['outstanding', 'paid'], grant: 'creditInvoice', acts: ['credit-invoice'] },
	{ kind: 'payment-request', states: ['outstanding'], grant: 'administerPayments', acts: ['send-link', 'record-payment'] },
]

/**
 * Which acts a row offers, given the caller's grants and the placement's actions.
 *
 * @param {object} row One row of the leaf.
 * @param {object} acts The grants the leaf reported: issueInvoice, requestPayment, administerPayments.
 * @param {string[]} allowed The acts the placement allows.
 *
 * @return {string[]} The acts.
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
 */
export function actsForRow(row, acts, allowed) {
	if (!row || row.restricted === true) {
		return []
	}
	return ROW_ACTS
		.filter((rule) => rule.kind === row.kind
			&& rule.states.includes(row.paymentState)
			&& acts[rule.grant] === true)
		.flatMap((rule) => rule.acts)
		.filter((act) => allowed.includes(act))
}

/**
 * The panel mounted by the `shillinq-financial-documents-panel` leaf.
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
 */
export default {
	name: 'ShillinqFinancialDocumentsPanel',

	components: {
		NcButton,
		NcLoadingIcon,
	},

	mixins: [leafReportMixin, leafHostPanelMixin],

	props: {
		/** The kinds this placement shows. */
		kinds: { type: Array, default: () => ALL_KINDS },
		/** The acts this placement offers. */
		actions: { type: Array, default: () => ALL_ACTIONS },
		/** The semantic type of the host object, written on an issued invoice. */
		objectType: { type: String, default: '' },
	},

	data() {
		return {
			rows: [],
			acts: {
				issueInvoice: false,
				requestPayment: false,
				administerPayments: false,
				createQuote: false,
				creditInvoice: false,
				raisePayout: false,
				raiseLeges: false,
			},

			fee: null,
			raising: false,
			raiseNotice: '',

			loading: false,
			error: '',
			busyId: '',
			notices: {},
			formFor: '',
			form: { amount: '', description: '', name: '', email: '', iban: '' },
			settleFor: '',
			settleForm: { method: 'pin', settlementReference: '', reason: '' },
		}
	},

	computed: {
		/**
		 * @return {object[]} The rows of the kinds this placement shows.
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		visibleRows() {
			return this.rows.filter((row) => this.kinds.includes(row.kind))
		},

		/**
		 * @return {object} What this leaf reports to a carding host or a "linked" card.
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		leafReport() {
			const actions = this.topActs.map((act) => ({
				label: act.label,
				run: () => this.runTopAct(act.id),
			}))
			return {
				count: this.visibleRows.length,
				emptyLabel: this.emptyLabel,
				noun: t('shillinq', 'financial documents'),
				rows: this.visibleRows.map((row) => ({
					label: [this.titleOf(row), this.stateOf(row)]
						.filter((part) => part !== '')
						.join(' · '),
					icon: 'FileDocumentOutline',
				})),

				actions,
			}
		},

		/**
		 * The acts not tied to a row that the caller holds and the placement allows.
		 *
		 * @return {Array<{id: string, label: string}>} The acts.
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		topActs() {
			return [
				{ id: 'issue-invoice', label: this.issueLabel },
				{ id: 'new-quote', label: this.newQuoteLabel },
				{ id: 'raise-payout', label: this.raisePayoutLabel },
				{ id: 'raise-leges', label: this.raiseLegesLabel },
			].filter((act) => this.offers(act.id))
		},

		/**
		 * Whether the published fee may be raised here: the leaf reports a fee
		 * with an amount for this record's type and no leges request on it is
		 * still outstanding, so one click cannot ask twice (REQ-SOPR-008).
		 *
		 * @return {boolean} True when the fee can be raised.
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		legesRaisable() {
			if (this.fee === null || typeof this.fee !== 'object'
				|| formatAmount(this.fee.amount, this.fee.currency) === '') {
				return false
			}
			return this.rows.some((row) => row.kind === 'payment-request'
				&& row.requestType === 'leges'
				&& row.paymentState === 'outstanding') === false
		},

		/**
		 * The raise act's label, with the amount the clerk will ask for.
		 *
		 * @return {string} The label.
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		raiseLegesLabel() {
			if (this.legesRaisable === false) {
				return ''
			}
			return t('shillinq', 'Raise leges request ({amount})', {
				amount: formatAmount(this.fee.amount, this.fee.currency),
			})
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		newQuoteLabel() {
			return t('shillinq', 'New quote')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		raisePayoutLabel() {
			return t('shillinq', 'Raise payout')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		creditLabel() {
			return t('shillinq', 'Credit invoice')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		payeeNameLabel() {
			return t('shillinq', 'Who is paid')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		ibanLabel() {
			return t('shillinq', 'IBAN')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		emptyLabel() {
			return t(
				'shillinq',
				'No quotes, invoices or payments are linked to this record.',
			)
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		issueLabel() {
			return t('shillinq', 'Issue invoice')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		confirmIssueLabel() {
			return t('shillinq', 'Issue the invoice')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		amountLabel() {
			return t('shillinq', 'Amount')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		descriptionLabel() {
			return t('shillinq', 'What it is for')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		debtorNameLabel() {
			return t('shillinq', 'Who pays')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		debtorEmailLabel() {
			return t('shillinq', 'Their email address')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		requestPaymentLabel() {
			return t('shillinq', 'Request payment')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		sendLabel() {
			return t('shillinq', 'Send payment link')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		settleLabel() {
			return t('shillinq', 'Mark paid by other means')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		confirmSettleLabel() {
			return t('shillinq', 'Record the payment')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		cancelLabel() {
			return t('shillinq', 'Cancel')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		openLabel() {
			return t('shillinq', 'Open in Shillinq')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		restrictedLabel() {
			return t(
				'shillinq',
				'You cannot open this document; the finance administration holds it.',
			)
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		methodLabel() {
			return t('shillinq', 'How the money arrived')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		referenceLabel() {
			return t('shillinq', 'Reference')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		reasonLabel() {
			return t('shillinq', 'Reason, which a waiver needs')
		},

		/** @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003) */
		settlementMethods() {
			return [
				{ value: 'pin', label: t('shillinq', 'Pin at the counter') },
				{ value: 'cash', label: t('shillinq', 'Cash at the counter') },
				{ value: 'bank-transfer', label: t('shillinq', 'Bank transfer') },
				{ value: 'waived', label: t('shillinq', 'Waived') },
				{ value: 'other', label: t('shillinq', 'Another way') },
			]
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the documents linked to the host object.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async load() {
			await this.readHostLeaf(FINANCIAL_DOCUMENTS_DATA_LEAF, {
				apply: (envelope) => {
					this.rows = Array.isArray(envelope.items) ? envelope.items : []
					this.acts = { ...this.acts, ...(envelope.acts || {}) }
					this.fee = envelope.fee || null
				},
				failedText: () => t(
					'shillinq',
					'The financial documents could not be read.',
				),
			})
		},

		/**
		 * Whether the panel offers an act that is not tied to a row.
		 *
		 * @param {string} act The act.
		 * @return {boolean} True when the caller holds it and the placement allows it.
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		offers(act) {
			const grants = {
				'issue-invoice': 'issueInvoice',
				'new-quote': 'createQuote',
				'raise-payout': 'raisePayout',
				'raise-leges': 'raiseLeges',
			}
			if (act === 'raise-leges' && this.legesRaisable === false) {
				return false
			}
			return (
				grants[act] !== undefined
				&& this.acts[grants[act]] === true
				&& this.actions.includes(act)
			)
		},

		/**
		 * The acts one row offers.
		 *
		 * @param {object} row One row.
		 * @return {string[]} The acts.
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		rowActs(row) {
			return actsForRow(row, this.acts, this.actions)
		},

		/**
		 * The row's title: its kind, its number and its amount.
		 *
		 * @param {object} row One row.
		 * @return {string} The title.
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		titleOf(row) {
			const kinds = {
				quote: t('shillinq', 'Quote'),
				invoice: t('shillinq', 'Invoice'),
				'credit-note': t('shillinq', 'Credit note'),
				'payment-request': t('shillinq', 'Payment request'),
				payout: t('shillinq', 'Payout'),
			}
			return [
				kinds[row.kind] || row.kind,
				row.number || '',
				row.amount === null ? '' : formatAmount(row.amount, row.currency),
			]
				.filter((part) => part !== '')
				.join(' ')
		},

		/**
		 * The payment state in words.
		 *
		 * @param {object} row One row.
		 * @return {string} The state, or an empty string when nothing is owed.
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		stateOf(row) {
			const states = {
				outstanding: t('shillinq', 'Outstanding'),
				paid: t('shillinq', 'Paid'),
				waived: t('shillinq', 'Waived'),
			}
			return states[row.paymentState] || ''
		},

		/**
		 * The due line, when the row carries a date.
		 *
		 * @param {object} row One row.
		 * @return {string} The line, or an empty string.
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		dueLine(row) {
			if (!row.dueOn) {
				return ''
			}
			return t('shillinq', 'Due {date}', { date: row.dueOn })
		},

		/**
		 * The document's page in shillinq.
		 *
		 * @param {object} row One row with a path.
		 * @return {string} The URL.
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		pageOf(row) {
			return generateUrl(row.path)
		},

		/**
		 * Run one act not tied to a row: raising the published fee needs no
		 * form, every other act opens its own.
		 *
		 * @param {string} act The act.
		 * @return {Promise<void>|void}
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		runTopAct(act) {
			if (act === 'raise-leges') {
				return this.raise()
			}
			this.openForm(act)
		},

		/**
		 * Raise the published fee as one pending leges request on this record,
		 * then read the list again so the request shows with its acts
		 * (REQ-SOPR-008). Only the record is sent: the amount is the schedule's.
		 *
		 * @return {Promise<void>}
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
		 * Open the form for one act not tied to a row.
		 *
		 * @param {string} act The act: issue-invoice, new-quote or raise-payout.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		openForm(act) {
			this.form = {
				amount: '',
				description: '',
				name: '',
				email: '',
				iban: '',
			}
			this.formFor = act
		},

		/**
		 * The confirm label of a form.
		 *
		 * @param {string} act The act.
		 * @return {string} The label.
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		confirmLabelFor(act) {
			const labels = {
				'issue-invoice': this.confirmIssueLabel,
				'new-quote': t('shillinq', 'Start the quote'),
				'raise-payout': t('shillinq', 'Raise the payout'),
			}
			return labels[act] || ''
		},

		/**
		 * Submit the open form: issue an invoice, start a quote or raise a payout on the host object.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async submitForm() {
			const host = hostIdentity(this.$props)
			const debtor = { name: this.form.name, email: this.form.email }
			const base = {
				amount: Number(this.form.amount),
				description: this.form.description,
				objectType: this.objectType,
			}
			const calls = {
				'issue-invoice': [
					() => issueInvoice(host, { ...base, debtor }),
					t('shillinq', 'The invoice is issued.'),
				],

				'new-quote': [
					() => createQuote(host, { ...base, debtor }),
					t('shillinq', 'The quote is started.'),
				],

				'raise-payout': [
					() =>
						raisePayout(host, {
							...base,
							payeeName: this.form.name,
							iban: this.form.iban,
						}),
					t('shillinq', 'The payout is raised.'),
				],
			}
			const [call, done] = calls[this.formFor]
			this.busyId = 'form'
			this.notices = { ...this.notices, form: '' }
			try {
				await call()
				this.formFor = ''
				this.notices = { ...this.notices, form: done }
				await this.load()
			} catch (e) {
				this.notices = { ...this.notices, form: this.refusal(e) }
			} finally {
				this.busyId = ''
			}
		},

		/**
		 * Issue a credit note for an invoice.
		 *
		 * @param {object} row The invoice row.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async credit(row) {
			await this.act(
				row,
				() => creditInvoice(row.id),
				t('shillinq', 'The credit note is issued.'),
			)
		},

		/**
		 * Ask for payment of an outstanding invoice.
		 *
		 * @param {object} row The invoice row.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async requestPayment(row) {
			await this.act(
				row,
				() => requestInvoicePayment(row.id),
				t('shillinq', 'The payment request is raised.'),
			)
		},

		/**
		 * Mail the payment link to the debtor.
		 *
		 * @param {object} row The payment request row.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async send(row) {
			await this.act(
				row,
				() => sendPaymentLink(row.id),
				t('shillinq', 'The payment link went out to the debtor.'),
			)
		},

		/**
		 * Open the settlement form for one row.
		 *
		 * @param {object} row The payment request row.
		 * @return {void}
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		openSettle(row) {
			this.settleFor = row.id
			this.settleForm = { method: 'pin', settlementReference: '', reason: '' }
		},

		/**
		 * Record that the money arrived another way.
		 *
		 * @param {object} row The payment request row.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async settle(row) {
			const settlement = { ...this.settleForm, amount: 0 }
			await this.act(
				row,
				() => settleByOtherMeans(row.id, settlement),
				t('shillinq', 'The payment is on the record.'),
			)
			this.settleFor = ''
		},

		/**
		 * Run one act on a row, show the outcome, and read the list again.
		 *
		 * @param {object} row The row.
		 * @param {() => Promise<object>} call The request.
		 * @param {string} done What to say when it went through.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
		 */
		async act(row, call, done) {
			this.busyId = row.id
			this.notices = { ...this.notices, [row.id]: '' }
			try {
				await call()
				this.notices = { ...this.notices, [row.id]: done }
				await this.load()
			} catch (e) {
				this.notices = { ...this.notices, [row.id]: this.refusal(e) }
			} finally {
				this.busyId = ''
			}
		},

	},
}
</script>

<style scoped src="./leafPanel.css"></style>

<style scoped>
.shillinq-financial-documents-panel {
	padding: 8px;
}

.shillinq-leaf__state,
.shillinq-leaf__description,
.shillinq-leaf__due,
.shillinq-leaf__empty {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	margin: 4px 0;
}

.shillinq-leaf__actions {
	display: flex;
	gap: 8px;
	margin-top: 8px;
	flex-wrap: wrap;
}

.shillinq-leaf__form {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-top: 8px;
}

.shillinq-leaf__form input,
.shillinq-leaf__form select {
	width: 100%;
}
</style>
