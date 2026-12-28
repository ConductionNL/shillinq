<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 PrepareIcpStatementModal: prepare the ICP statement of a period from the
 books (tax-icp-and-reverse-charge REQ-ICR-002, task 2.3).

 The bookkeeper picks a quarter or a month. The server adds up the posted
 intra-EU supplies of that period per buyer VAT number and supply type,
 writes them as the period's draft statement and compares the total with box
 3b of the VAT return. The dialog then shows the lines and that comparison.
 A filed statement is never replaced; the server refuses and the dialog says
 to file a correction.

 Opened with spawnDialog from the "Prepare statement" header action on the
 ICP page (src/utils/icpStatementActions.js), so it lives in its own file
 (hydra gate-13).

 @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/specs/bookkeeping-icp-opgaaf/spec.md
-->

<template>
	<CnDialog
		:name="t('shillinq', 'Prepare ICP statement')"
		size="normal"
		data-testid="prepare-icp-modal"
		@closing="close">
		<div class="picp">
			<template v-if="!result">
				<p
					v-if="periodicityBanner"
					class="picp__periodicity"
					role="status"
					data-testid="prepare-icp-periodicity">
					{{ periodicityBanner }}
				</p>
				<div
					v-if="revertQuestion"
					class="picp__revert"
					data-testid="prepare-icp-revert">
					<p>{{ revertQuestion }}</p>
					<NcButton
						:disabled="reverting"
						data-testid="prepare-icp-revert-confirm"
						@click="confirmRevert">
						{{ t('shillinq', 'Go back to quarterly') }}
					</NcButton>
				</div>
				<p class="picp__hint">
					{{
						t(
							'shillinq',
							'The statement adds up the posted intra-EU supplies of the period per buyer VAT number and supply type. It is saved as a draft and compared with box 3b of the VAT return.',
						)
					}}
				</p>
				<NcSelect
					v-model="kind"
					:options="kindOptions"
					:reduce="(option) => option.id"
					label="label"
					:clearable="false"
					:inputLabel="t('shillinq', 'Period kind')"
					data-testid="prepare-icp-kind"
					@update:modelValue="resetPeriod" />
				<NcTextField
					v-model="year"
					type="number"
					:label="t('shillinq', 'Year')"
					data-testid="prepare-icp-year" />
				<NcTextField
					v-model="number"
					type="number"
					:label="numberLabel"
					data-testid="prepare-icp-number" />
			</template>

			<template v-else>
				<p data-testid="prepare-icp-created">
					{{
						n(
							'shillinq',
							'Draft statement {period}: {count} line, total EUR {total}.',
							'Draft statement {period}: {count} lines, total EUR {total}.',
							lines.length,
							{
								period: result.statement.period,
								count: lines.length,
								total: Number(result.statement.total || 0).toFixed(
									2,
								),
							},
						)
					}}
				</p>
				<table
					v-if="lines.length > 0"
					class="picp__lines"
					data-testid="prepare-icp-lines">
					<thead>
						<tr>
							<th scope="col">
								{{ t('shillinq', 'Buyer VAT number') }}
							</th>
							<th scope="col">
								{{ t('shillinq', 'Supply type') }}
							</th>
							<th scope="col" class="picp__amount">
								{{ t('shillinq', 'Amount excl. VAT') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="line in lines"
							:key="line.buyerVatId + line.supplyType">
							<td>{{ line.buyerVatId }}</td>
							<td>{{ supplyTypeLabel(line.supplyType) }}</td>
							<td class="picp__amount">
								{{ Number(line.amountExclVat || 0).toFixed(2) }}
							</td>
						</tr>
					</tbody>
				</table>
				<p
					class="picp__reconciliation"
					:class="'picp__reconciliation--' + reconciliation.kind"
					role="status"
					data-testid="prepare-icp-reconciliation">
					{{ reconciliation.text }}
				</p>
			</template>

			<p
				v-if="error"
				class="picp__error"
				role="alert"
				data-testid="prepare-icp-error">
				{{ error }}
			</p>
		</div>

		<template #actions>
			<NcButton @click="close">
				{{ result ? t('shillinq', 'Close') : t('shillinq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="!result"
				variant="primary"
				:disabled="!canSubmit || submitting"
				data-testid="prepare-icp-submit"
				@click="submit">
				{{ t('shillinq', 'Prepare') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	fetchActiveAdministrationId,
	fetchIcpPeriodicity,
	icpErrorText,
	icpPeriod,
	icpPeriodicityBanner,
	icpPeriodKinds,
	icpRevertQuestion,
	lastFinishedIcpPeriod,
	prepareIcpStatement,
	reconciliationMessage,
	revertIcpPeriodicity,
} from '../utils/icpStatementApi.js'

export default {
	name: 'PrepareIcpStatementModal',

	components: { NcButton, CnDialog, NcSelect, NcTextField },

	emits: ['close'],

	data() {
		const last = lastFinishedIcpPeriod('quarter')
		return {
			administrationId: '',
			kind: 'quarter',
			year: String(last.year),
			number: String(last.number),
			submitting: false,
			result: null,
			error: '',
			periodicity: null,
			reverting: false,
		}
	},

	computed: {
		/**
		 * The period kinds.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		kindOptions() {
			const labels = {
				quarter: t('shillinq', 'Quarter'),
				month: t('shillinq', 'Month'),
			}
			return icpPeriodKinds(this.periodicity).map((id) => ({
				id,
				label: labels[id],
			}))
		},

		/**
		 * The banner that says monthly filing is required.
		 *
		 * @return {string}
		 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
		 */
		periodicityBanner() {
			return icpPeriodicityBanner(this.periodicity)
		},

		/**
		 * The question that offers going back to quarterly filing this year.
		 *
		 * @return {string}
		 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
		 */
		revertQuestion() {
			return icpRevertQuestion(this.periodicity, new Date().getFullYear())
		},

		/**
		 * The label of the period number field.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		numberLabel() {
			return this.kind === 'month'
				? t('shillinq', 'Month (1 to 12)')
				: t('shillinq', 'Quarter (1 to 4)')
		},

		/**
		 * The chosen period, or '' when it is incomplete.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		period() {
			return icpPeriod(this.kind, this.year, this.number)
		},

		/**
		 * Whether the form is complete.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		canSubmit() {
			return this.administrationId !== '' && this.period !== ''
		},

		/**
		 * The prepared lines.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		lines() {
			return Array.isArray(this.result?.statement?.lines)
				? this.result.statement.lines
				: []
		},

		/**
		 * The comparison with box 3b, in words.
		 *
		 * @return {{kind: string, text: string}}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		reconciliation() {
			return reconciliationMessage(this.result?.reconciliation)
		},
	},

	/**
	 * Load the active administration.
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
	 */
	async mounted() {
		if (await this.loadAdministration()) {
			await this.loadPeriodicity()
		}
	},

	methods: {
		t,
		n,

		/**
		 * Load the active administration; say why when there is none.
		 *
		 * @return {Promise<boolean>} Whether an administration is active.
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		async loadAdministration() {
			try {
				this.administrationId = await fetchActiveAdministrationId()
			} catch {
				this.error = t('shillinq', 'The administration could not be loaded.')
				return false
			}
			if (this.administrationId === '') {
				this.error = t('shillinq', 'Choose an administration first.')
			}
			return this.administrationId !== ''
		},

		/**
		 * Read the periodicity in force today; while it is monthly, only months can be picked.
		 *
		 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
		 */
		async loadPeriodicity() {
			try {
				this.periodicity = await fetchIcpPeriodicity(
					this.administrationId,
					new Date().toISOString().slice(0, 10),
				)
			} catch {
				this.periodicity = null
				return
			}
			if (!icpPeriodKinds(this.periodicity).includes(this.kind)) {
				this.kind = 'month'
				this.resetPeriod()
			}
		},

		/**
		 * Go back to quarterly filing from 1 January of this year.
		 *
		 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
		 */
		async confirmRevert() {
			this.error = ''
			this.reverting = true
			try {
				await revertIcpPeriodicity(
					this.administrationId,
					new Date().getFullYear(),
				)
				await this.loadPeriodicity()
			} catch (error) {
				this.error = icpErrorText(error)
			} finally {
				this.reverting = false
			}
		},

		/**
		 * The name of a supply type.
		 *
		 * @param {string} code L, S or T.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		supplyTypeLabel(code) {
			const labels = {
				L: t('shillinq', 'Goods'),
				S: t('shillinq', 'Services'),
				T: t('shillinq', 'Triangulation'),
			}
			return labels[code] || code
		},

		/**
		 * Put the period back on the last finished one of the chosen kind.
		 *
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		resetPeriod() {
			const last = lastFinishedIcpPeriod(this.kind)
			this.year = String(last.year)
			this.number = String(last.number)
		},

		/**
		 * Prepare the statement.
		 *
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		async submit() {
			this.error = ''
			this.submitting = true
			try {
				this.result = await prepareIcpStatement({
					administrationId: this.administrationId,
					period: this.period,
				})
			} catch (error) {
				this.error = icpErrorText(error)
			} finally {
				this.submitting = false
			}
		},

		/**
		 * Close the dialog.
		 *
		 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.3
		 */
		close() {
			this.$emit('close', this.result)
		},
	},
}
</script>

<style scoped>
.picp {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.picp__hint {
	color: var(--color-text-maxcontrast);
}

.picp__periodicity {
	padding: 8px 12px;
	border-radius: var(--border-radius-large);
	background: var(--color-warning-element-light, var(--color-background-dark));
	color: var(--color-warning-text);
}

.picp__revert {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
}

.picp__lines {
	width: 100%;
	border-collapse: collapse;
}

.picp__lines th,
.picp__lines td {
	padding: 4px 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.picp__amount {
	text-align: end;
}

.picp__lines th.picp__amount,
.picp__lines td.picp__amount {
	text-align: end;
}

.picp__reconciliation--success {
	color: var(--color-success-text);
}

.picp__reconciliation--warning {
	color: var(--color-warning-text);
}

.picp__reconciliation--error,
.picp__error {
	color: var(--color-error-text);
}
</style>
