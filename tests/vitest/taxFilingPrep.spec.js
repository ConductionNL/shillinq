/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Tax Filing Prep: the page keeps its id and route, now as a dashboard with the
 * three KPI cards of the scenario "Tax filing dashboard displays estimated
 * liability" above the table of tax summaries.
 *
 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'TaxFilingPrep')
const widgets = Object.fromEntries(page.config.widgets.map((w) => [w.id, w]))

describe('Tax Filing Prep', () => {
	it('keeps its id and route, now as a dashboard', () => {
		expect(page.route).toBe('/tax-filing-prep')
		expect(page.type).toBe('dashboard')
		expect(manifest.menu.flatMap((m) => [m, ...(m.children ?? [])]).some((m) => m.route === 'TaxFilingPrep')).toBe(true)
	})

	it('shows three KPI cards above the table', () => {
		expect(page.config.kpiRow).toEqual([
			'estimated-liability',
			'filing-deadline',
			'summaries-ready',
		])
		for (const id of page.config.kpiRow) {
			expect(widgets[id].type).toBe('stat')
		}
		expect(page.config.widgets.at(-1).type).toBe('object-table')
	})

	it('sums the estimated income tax of the current estimate', () => {
		expect(widgets['estimated-liability'].content.source).toEqual({
			register: 'shillinq',
			schema: 'TaxEstimate',
			metric: 'sum',
			field: 'estimatedIncomeTax',
			filter: { status: 'current' },
		})
		expect(widgets['estimated-liability'].content.format).toMatchObject({
			style: 'currency',
			currency: 'EUR',
		})
	})

	it('counts down to the filing deadline of the newest active configuration', () => {
		const deadline = widgets['filing-deadline'].content
		expect(deadline.display).toBe('countdown')
		expect(deadline.endpointSource.url).toBe(
			'/apps/openregister/api/objects/shillinq/TaxRegimeConfiguration',
		)
		expect(deadline.endpointSource.params).toMatchObject({ status: 'active', _limit: 1 })
		expect(deadline.valueField).toBe('results.0.filingDeadline')
		expect(deadline.countdown.dangerAt).toBeLessThan(deadline.countdown.warnAt)
	})

	it('counts the finalized summaries', () => {
		expect(widgets['summaries-ready'].content.source).toEqual({
			register: 'shillinq',
			schema: 'TaxSummaryReport',
			metric: 'count',
			filter: { status: 'finalized' },
		})
	})

	it('lists the summaries with the amounts the scenario names', () => {
		const table = widgets['tax-summaries'].content
		expect(table.source.schema).toBe('TaxSummaryReport')
		expect(table.columns.map((c) => c.key)).toEqual(
			expect.arrayContaining(['taxCategory', 'grossAmount', 'deductionsAmount', 'netAmount']),
		)
	})
})
