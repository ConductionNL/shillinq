/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The reconciliation screen as it renders (server side, so no DOM is needed)
 * for a period that does and one that does not reconcile.
 *
 * @spec openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'

vi.mock('../../src/api/administrationApi.js', () => ({
	fetchAdministrationContext: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/vue', () => {
	const slotted = (name, tag = 'div') => ({
		name,
		props: ['type', 'disabled', 'modelValue', 'options', 'inputLabel'],
		render() {
			const attrs = { 'data-stub': name }
			if (this.type) {
				attrs['data-type'] = this.type
			}
			return h(tag, attrs, this.$slots.default?.())
		},
	})
	return {
		NcButton: slotted('NcButton', 'button'),
		NcCheckboxRadioSwitch: slotted('NcCheckboxRadioSwitch', 'label'),
		NcLoadingIcon: slotted('NcLoadingIcon', 'span'),
		NcNoteCard: slotted('NcNoteCard'),
		NcSelect: slotted('NcSelect'),
	}
})

const { default: Reconciliation } =
	await import('../../src/views/import/AccountingSourceReconciliation.vue')

/**
 * Render the screen with the given state.
 *
 * @param {object} state Data overrides.
 * @return {Promise<string>} The HTML.
 */
async function render(state) {
	const app = createSSRApp({
		...Reconciliation,
		data: () => ({
			...Reconciliation.data.call({}),
			administrationId: 'adm-1',
			period: { periodId: '2026-11', name: 'November 2026' },
			...state,
		}),
	})
	return renderToString(app)
}

describe('AccountingSourceReconciliation', () => {
	it('shows the differences and the warning when a period does not reconcile', async () => {
		const html = await render({
			result: {
				reconciled: false,
				rows: [
					{
						code: '1300',
						side: 'both',
						sourceBalance: 112.5,
						shillinqBalance: 100,
						difference: 12.5,
					},
					{
						code: '4550',
						side: 'source-only',
						sourceBalance: 186.2,
						shillinqBalance: 0,
						difference: 186.2,
					},
					{
						code: '8000',
						side: 'both',
						sourceBalance: -100,
						shillinqBalance: -100,
						difference: 0,
					},
				],
				findings: [
					{
						severity: 'warning',
						code: 'changed-at-source',
						message: 'Changed',
					},
				],
			},
		})

		expect(html).toContain('data-testid="as-reconciliation-row-1300"')
		expect(html).toContain('data-testid="as-reconciliation-row-8000"')
		expect(html).toContain('Only in the accounting source')
		expect(html).toMatch(
			/data-type="warning"[^>]*data-testid="as-reconciliation-status"|data-testid="as-reconciliation-status"[^>]*data-type="warning"/,
		)
		expect(html).toContain('2 accounts differ.')
		expect(html).toContain('Findings from the pull')
	})

	it('hides matching rows and says the period reconciles', async () => {
		const html = await render({
			differencesOnly: true,
			result: {
				reconciled: true,
				rows: [
					{
						code: '8000',
						side: 'both',
						sourceBalance: 1,
						shillinqBalance: 1,
						difference: 0,
					},
				],
				findings: [],
			},
		})

		expect(html).not.toContain('as-reconciliation-row-8000')
		expect(html).toContain('This period reconciles: every account matches.')
		expect(html).not.toContain('Findings from the pull')
	})

	it('shows an error', async () => {
		const html = await render({
			error: 'The accounting source could not be read.',
		})

		expect(html).toContain('as-reconciliation-error')
		expect(html).not.toContain('as-reconciliation-compared')
	})
})
