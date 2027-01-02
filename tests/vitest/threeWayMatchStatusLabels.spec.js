/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The three-way match list and detail page name every match status,
 * including a delivery outside the date tolerance.
 *
 * @spec openspec/specs/bookkeeping-three-way-matching-engine/spec.md
 */

import { describe, expect, it } from 'vitest'
import ThreeWayMatchIndex from '../../src/components/three-way-match/ThreeWayMatchIndex.vue'
import fragment from '../../src/manifest.d/bookkeeping-purchase-order-3way-08-exception-workflow.json'

const vm = { t: (app, text) => text }

describe('three-way match status labels', () => {
	it('offers the delivery date exception as a list filter', () => {
		const options = ThreeWayMatchIndex.computed.statusOptions.call(vm)
		expect(options.find((option) => option.value === 'exception_date')).toEqual({
			value: 'exception_date',
			label: 'Delivery date exception',
		})
	})

	it('names the delivery date exception in the list', () => {
		expect(
			ThreeWayMatchIndex.methods.statusLabel.call(vm, 'exception_date'),
		).toBe('Delivery date exception')
	})

	it('names the delivery date exception in the detail page status pill', () => {
		const pill = fragment.pages[0].config.statusPill
		expect(pill.field).toBe('matchStatus')
		expect(pill.labels.exception_date).toBe('Delivery date exception')
		expect(pill.colorMap.exception_date).toBe('warning')
	})
})
