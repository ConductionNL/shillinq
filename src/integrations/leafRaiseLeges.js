// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The desk's one click on a record (leges-at-intake, REQ-SOPR-008), shared by
// the payment requests panel and the financial documents panel: the label
// with the published fee's amount, and raising it. Only the record is sent;
// the amount is the fee schedule's, so a clerk never types a tariff. The host
// component brings `fee`, `load()` and `refusal()` (leafHostPanelMixin).

import { translate as t } from '@nextcloud/l10n'
import { formatAmount, hostIdentity, raiseLeges } from './leafApi.js'

export const leafRaiseLegesMixin = {
	data() {
		return {
			raising: false,
			raiseNotice: '',
		}
	},

	computed: {
		/**
		 * The published fee's amount, formatted, or '' when no fee with an amount is published.
		 *
		 * @return {string} The amount.
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		legesAmount() {
			if (this.fee === null || typeof this.fee !== 'object') {
				return ''
			}
			return formatAmount(this.fee.amount, this.fee.currency)
		},

		/**
		 * The action's label, with the amount the clerk will ask for.
		 *
		 * @return {string} The label, or '' without a fee.
		 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
		 */
		raiseLegesLabel() {
			if (this.legesAmount === '') {
				return ''
			}
			return t('shillinq', 'Raise leges request ({amount})', { amount: this.legesAmount })
		},
	},

	methods: {
		/**
		 * Raise the published fee as one pending leges request on this record,
		 * then read the list again so the request shows (REQ-SOPR-008).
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
	},
}
