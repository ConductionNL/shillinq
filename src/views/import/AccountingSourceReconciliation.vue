<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The trial balance of one period, the accounting source next to shillinq,
during the parallel run. Board: shillinq/ShReconciliation.

@spec openspec/specs/administration-import-migration/spec.md
-->
<template>
	<div class="as-reconciliation" data-testid="accounting-source-reconciliation">
		<header class="as-reconciliation__header">
			<h2>{{ t('shillinq', 'Reconciliation with the accounting source') }}</h2>
			<p class="as-reconciliation__hint">
				{{
					t(
						'shillinq',
						'Trial balance per period: the accounting source next to Shillinq, while you use both packages.',
					)
				}}
			</p>
		</header>

		<NcNoteCard v-if="error" type="error" data-testid="as-reconciliation-error">
			{{ error }}
		</NcNoteCard>

		<div class="as-reconciliation__controls">
			<NcSelect
				v-model="period"
				class="as-reconciliation__period"
				:options="periods"
				label="name"
				:inputLabel="t('shillinq', 'Period')"
				:clearable="false"
				data-testid="as-reconciliation-period" />
			<NcButton
				:disabled="!period || loading"
				data-testid="as-reconciliation-compare"
				@click="compare">
				{{ t('shillinq', 'Compare again') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="loading" />

		<template v-else-if="result">
			<ul class="as-reconciliation__cards">
				<li>
					<span>{{ t('shillinq', 'Accounts compared') }}</span>
					<strong data-testid="as-reconciliation-compared">{{
						counts.compared
					}}</strong>
				</li>
				<li>
					<span>{{ t('shillinq', 'Match') }}</span>
					<strong>{{ counts.matching }}</strong>
				</li>
				<li>
					<span>{{ t('shillinq', 'Differences') }}</span>
					<strong data-testid="as-reconciliation-differences">{{
						counts.differences
					}}</strong>
				</li>
				<li>
					<span>{{ t('shillinq', 'In one package only') }}</span>
					<strong>{{ counts.oneSide }}</strong>
				</li>
			</ul>

			<NcNoteCard
				v-if="result.reconciled"
				type="success"
				data-testid="as-reconciliation-status">
				{{ t('shillinq', 'This period reconciles: every account matches.') }}
			</NcNoteCard>
			<NcNoteCard v-else type="warning" data-testid="as-reconciliation-status">
				{{
					n(
						'shillinq',
						'{count} account differs. While there is a difference, the period does not reconcile.',
						'{count} accounts differ. While there is a difference, the period does not reconcile.',
						counts.differences + counts.oneSide,
						{ count: counts.differences + counts.oneSide },
					)
				}}
			</NcNoteCard>

			<NcCheckboxRadioSwitch
				v-model="differencesOnly"
				data-testid="as-reconciliation-only-differences">
				{{ t('shillinq', 'Differences only') }}
			</NcCheckboxRadioSwitch>

			<table class="as-reconciliation__table">
				<caption class="hidden-visually">
					{{
						t('shillinq', 'Trial balance of the period')
					}}
				</caption>
				<thead>
					<tr>
						<th scope="col">
							{{ t('shillinq', 'Account') }}
						</th>
						<th scope="col" class="num">
							{{ t('shillinq', 'Accounting source') }}
						</th>
						<th scope="col" class="num">
							{{ t('shillinq', 'Shillinq') }}
						</th>
						<th scope="col" class="num">
							{{ t('shillinq', 'Difference') }}
						</th>
						<th scope="col">
							{{ t('shillinq', 'Status') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in rows"
						:key="row.code"
						:data-testid="`as-reconciliation-row-${row.code}`">
						<td>{{ row.code }}</td>
						<td class="num">
							{{
								row.side === sides.SHILLINQ_ONLY
									? ''
									: formatAmount(row.sourceBalance)
							}}
						</td>
						<td class="num">
							{{
								row.side === sides.SOURCE_ONLY
									? ''
									: formatAmount(row.shillinqBalance)
							}}
						</td>
						<td class="num">
							{{ formatAmount(row.difference) }}
						</td>
						<td>{{ statusLabel(row) }}</td>
					</tr>
				</tbody>
			</table>

			<section v-if="result.findings && result.findings.length > 0">
				<h3>{{ t('shillinq', 'Findings from the pull') }}</h3>
				<FindingList :findings="result.findings" />
			</section>
		</template>
	</div>
</template>

<script>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
} from '@nextcloud/vue'
import FindingList from '../../components/import/FindingList.vue'
import { fetchAdministrationContext } from '../../api/administrationApi.js'
import {
	formatAmount,
	loadPeriods,
	loadReconciliation,
	SIDE_BOTH,
	SIDE_SHILLINQ_ONLY,
	SIDE_SOURCE_ONLY,
	summarise,
	visibleRows,
} from '../../utils/accountingSourceReconciliation.js'

/** The row sides, for the template. */
const SIDES = {
	BOTH: SIDE_BOTH,
	SOURCE_ONLY: SIDE_SOURCE_ONLY,
	SHILLINQ_ONLY: SIDE_SHILLINQ_ONLY,
}

export default {
	name: 'AccountingSourceReconciliation',

	components: {
		FindingList,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
	},

	data() {
		return {
			administrationId: '',
			periods: [],
			period: null,
			result: null,
			loading: false,
			error: '',
			differencesOnly: false,
			sides: SIDES,
		}
	},

	computed: {
		/**
		 * The counts for the cards.
		 *
		 * @spec openspec/specs/administration-import-migration/spec.md
		 */
		counts() {
			return summarise(this.result?.rows || [])
		},

		/**
		 * The rows the table shows.
		 *
		 * @spec openspec/specs/administration-import-migration/spec.md
		 */
		rows() {
			return visibleRows(this.result?.rows || [], this.differencesOnly)
		},
	},

	watch: {
		/**
		 * A chosen period is compared at once.
		 *
		 * @spec openspec/specs/administration-import-migration/spec.md
		 */
		period() {
			this.compare()
		},
	},

	/**
	 * Load the administration and its periods; the newest one is compared.
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	async mounted() {
		try {
			const context = await fetchAdministrationContext()
			this.administrationId = String(context?.activeAdministrationId || '')
			if (this.administrationId === '') {
				this.error = t('shillinq', 'Choose an administration first.')
				return
			}
			this.periods = await loadPeriods(this.administrationId)
			this.period = this.periods[0] || null
		} catch {
			this.error = t('shillinq', 'The administration could not be loaded.')
		}
	},

	methods: {
		t,
		n,
		formatAmount,

		/**
		 * Compare the chosen period.
		 *
		 * @spec openspec/specs/administration-import-migration/spec.md
		 */
		async compare() {
			if (!this.period) {
				return
			}
			this.loading = true
			this.error = ''
			try {
				this.result = await loadReconciliation(
					this.administrationId,
					this.period,
				)
			} catch (e) {
				this.result = null
				this.error =
					e?.response?.data?.message
					|| t(
						'shillinq',
						'The accounting source could not be read. Check the connection in Integriq.',
					)
			} finally {
				this.loading = false
			}
		},

		/**
		 * The status text of a row.
		 *
		 * @param {object} row The row.
		 * @return {string} The label.
		 *
		 * @spec openspec/specs/administration-import-migration/spec.md
		 */
		statusLabel(row) {
			if (row.side === SIDE_SOURCE_ONLY) {
				return t('shillinq', 'Only in the accounting source')
			}
			if (row.side === SIDE_SHILLINQ_ONLY) {
				return t('shillinq', 'Only in Shillinq')
			}
			return Number(row.difference) === 0
				? t('shillinq', 'Matches')
				: t('shillinq', 'Difference')
		},
	},
}
</script>

<style scoped>
.as-reconciliation {
	padding: 1rem;
	display: flex;
	flex-direction: column;
	gap: 1rem;
	max-width: 72rem;
}

.as-reconciliation__hint {
	color: var(--color-text-maxcontrast);
	margin: 0.25rem 0 0 0;
}

.as-reconciliation__controls {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 1rem;
}

.as-reconciliation__period {
	min-width: 16rem;
}

.as-reconciliation__cards {
	display: flex;
	flex-wrap: wrap;
	gap: 1rem;
	list-style: none;
	padding: 0;
	margin: 0;
}

.as-reconciliation__cards li {
	flex: 1 1 10rem;
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
	padding: 1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.as-reconciliation__cards strong {
	font-size: 1.75rem;
}

.as-reconciliation__table {
	width: 100%;
	border-collapse: collapse;
}

.as-reconciliation__table th,
.as-reconciliation__table td {
	padding: 0.5rem;
	text-align: start;
	border-top: 1px solid var(--color-border);
}

.as-reconciliation__table .num {
	text-align: end;
	font-variant-numeric: tabular-nums;
}
</style>
