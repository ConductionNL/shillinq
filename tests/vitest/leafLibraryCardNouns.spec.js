// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { describe, expect, it, vi } from 'vitest'
import ShillinqContractPanel from '../../src/integrations/ShillinqContractPanel.vue'
import ShillinqPaymentRequestsPanel from '../../src/integrations/ShillinqPaymentRequestsPanel.vue'
import { leafSummary } from '../../src/integrations/leafReport.js'
import { contractsPanelDescriptor } from '../../src/integrations/registerContractLeaf.js'
import { paymentRequestsPanelDescriptor } from '../../src/integrations/registerPaymentRequestsLeaf.js'

const dutch = vi.hoisted(() => {
	const fs = require('fs')
	const path = require('path')
	const nl = JSON.parse(
		fs.readFileSync(
			path.resolve(__dirname, '../../l10n/source/nl.json'),
			'utf8',
		),
	)
	return nl.translations ?? nl
})

// The Dutch catalogue answers, so the nouns the leaves report are the ones the user reads.
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => dutch[text] ?? text,
}))

/**
 * Evaluate a panel's computed properties against a plain state.
 *
 * @param {object} component The SFC.
 * @param {object} state The data the computeds read.
 * @return {object} The state with every computed applied.
 */
function evaluate(component, state) {
	const vm = { ...state }
	const layers = [...(component.mixins || []), component]
	for (const layer of layers) {
		for (const [name, fn] of Object.entries(layer.computed || {})) {
			Object.defineProperty(vm, name, {
				get: () => fn.call(vm),
				configurable: true,
			})
		}
	}
	return vm
}

/**
 * @spec openspec/specs/leaves-library-card/spec.md#requirement-the-finance-leaves-report-to-the-library-card-and-the-linked-card
 * @spec openspec/specs/leaves-library-card/spec.md#scenario-a-case-without-fees-or-a-contract-in-the-gekoppeld-card
 */
describe('a case without fees or a contract in the Gekoppeld card', () => {
	it.each([
		[
			'payment requests',
			ShillinqPaymentRequestsPanel,
			{ requests: [] },
			'leges en betalingen',
		],
		['contract', ShillinqContractPanel, { contracts: [] }, 'contract'],
	])(
		'the %s leaf reports count 0 with its Dutch noun',
		(name, component, items, noun) => {
			const vm = evaluate(component, { loading: false, error: '', ...items })

			const summary = leafSummary({
				loading: false,
				error: '',
				count: vm.leafReport.count,
				noun: vm.leafReport.noun,
				rows: vm.leafReport.rows,
			})

			expect(summary).toEqual({ count: 0, noun, rows: [], actions: [] })
		},
	)

	it('declares chrome card on both leaves, so the host draws the library card', () => {
		expect(paymentRequestsPanelDescriptor.chrome).toBe('card')
		expect(contractsPanelDescriptor.chrome).toBe('card')
	})
})
