<!--
  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  Shillinq's renderer of a `payment` journey step (ADR-085 Decision 8,
  leges-at-intake 2.2). CnJourney hands it the step and the object an earlier
  step wrote; it asks shillinq for the fee on that object, shows what is owed
  and why, and reports the outcome in the journey's vocabulary. The amount is
  never decided here: it is the fee schedule an administrator published.
-->
<template>
	<div class="shillinq-leges-step" data-testid="shillinq-leges-step">
		<NcLoadingIcon v-if="loading" :name="t('shillinq', 'Looking up the fee')" />
		<NcNoteCard
			v-else-if="error"
			type="error"
			data-testid="shillinq-leges-step-error">
			{{ error }}
		</NcNoteCard>
		<template v-else-if="answer">
			<p
				v-if="answer.outcome === 'noFee'"
				data-testid="shillinq-leges-step-no-fee">
				{{ t('shillinq', 'There is no fee for this application.') }}
			</p>
			<p
				v-else-if="answer.outcome === 'unpriced'"
				data-testid="shillinq-leges-step-unpriced">
				{{
					t(
						'shillinq',
						'A fee applies, but its amount is not known yet. Nothing is charged now.',
					)
				}}
			</p>
			<template v-else-if="answer.request">
				<p
					class="shillinq-leges-step__amount"
					data-testid="shillinq-leges-step-amount">
					{{ t('shillinq', 'Fee: {amount}', { amount: amountLabel }) }}
				</p>
				<p
					v-if="answer.request.description"
					data-testid="shillinq-leges-step-description">
					{{ answer.request.description }}
				</p>
				<p v-if="isPaid" data-testid="shillinq-leges-step-paid">
					{{ t('shillinq', 'The fee has been paid.') }}
				</p>
				<template v-else-if="answer.outcome === 'blocked'">
					<p data-testid="shillinq-leges-step-blocked">
						{{
							t(
								'shillinq',
								'Pay the fee under Payments in your portal. Then check again here.',
							)
						}}
					</p>
					<NcButton
						variant="primary"
						data-testid="shillinq-leges-step-check"
						:disabled="loading"
						@click="evaluate">
						{{ t('shillinq', 'Check again') }}
					</NcButton>
				</template>
				<p v-else data-testid="shillinq-leges-step-later">
					{{
						t(
							'shillinq',
							'You can pay the fee later. The payment link comes with your receipt.',
						)
					}}
				</p>
			</template>
		</template>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { formatAmount } from '../integrations/leafApi.js'
import { evaluatePaymentStep, paymentStepTarget } from './paymentStepApi.js'

/**
 * The request states in which the fee counts as paid for this step.
 *
 * @type {string[]}
 */
const PAID_STATES = ['authorized', 'captured']

export default {
	name: 'ShillinqJourneyPaymentStep',

	components: { NcButton, NcLoadingIcon, NcNoteCard },

	// CnJourney also passes `runId` and `previous`. Neither changes the
	// question: the server reuses the request a resumed run already raised,
	// so they are left as attributes and not rendered onto the root.
	inheritAttrs: false,

	props: {
		/** The `payment` step: `{ id, type, provider, subject, gate, intakeChannel? }`. */
		step: { type: Object, required: true },
		/** The object an earlier step wrote: `{ as, id, register, schema }`. */
		subject: { type: Object, default: null },
	},

	emits: ['outcome'],

	data() {
		return {
			loading: false,
			error: '',
			answer: null,
		}
	},

	computed: {
		amountLabel() {
			const request = this.answer && this.answer.request
			return request ? formatAmount(request.amount, request.currency) : ''
		},

		isPaid() {
			const request = this.answer && this.answer.request
			return !!request && PAID_STATES.includes(request.state)
		},
	},

	mounted() {
		this.evaluate()
	},

	methods: {
		t,

		/**
		 * Ask shillinq for the step's outcome and report it to the journey.
		 * A resumed run asks the same question: the server reuses the request
		 * that already stands, so nothing is charged twice.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
		 */
		async evaluate() {
			const target = paymentStepTarget(this.subject, this.step)
			if (target === null) {
				this.error = t(
					'shillinq',
					'The fee cannot be looked up: it is not clear which application it is for.',
				)
				return
			}
			this.loading = true
			this.error = ''
			try {
				this.answer = await evaluatePaymentStep(target)
				this.$emit('outcome', {
					outcome: this.answer.outcome,
					requestId: this.answer.requestId || null,
				})
			} catch (e) {
				this.error =
					(e && e.response && e.response.data && e.response.data.error)
					|| t(
						'shillinq',
						'The fee could not be looked up. Try again later.',
					)
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.shillinq-leges-step__amount {
	font-weight: bold;
}
</style>
