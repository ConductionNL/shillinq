/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * `config.aggregation` / `config.aggregations` on a page is a key no Cn* page
 * component and no renderer reads: it lands in $attrs and draws nothing.
 * OpenRegister materialises a schema's x-openregister-aggregations on the
 * record, so a computed value shows by listing its field in a `data` or
 * `stat` widget. validate-manifest's DEAD_CONFIG_KEYS gate scans
 * src/manifest.d only; this covers the base manifest.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { bodyWidgets, contentOf } from './helpers/widgetDialect.js'

const ROOT = path.resolve(__dirname, '../..')
const pages = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).pages

const DEAD = ['aggregation', 'aggregations']

/**
 * The fields a page's data widgets list.
 *
 * @param {object} page A manifest page.
 * @return {Array<string>} The included field names.
 */
function dataFields(page) {
	return bodyWidgets(page)
		.filter((widget) => widget.widgetKey === 'data')
		.flatMap((widget) => contentOf(widget).include || [])
}

describe('base manifest aggregation keys', () => {
	it('reads the base manifest', () => {
		expect(pages.length).toBeGreaterThan(100)
	})

	it('declares no aggregation key on any page config', () => {
		const offenders = pages
			.filter((page) =>
				DEAD.some((key) => Object.hasOwn(page.config || {}, key)),
			)
			.map((page) => page.id)
		expect(offenders).toEqual([])
	})

	it('shows the balance sheet totals the aggregation materialises', () => {
		const page = pages.find((p) => p.id === 'BalanceSheetDetail')
		expect(dataFields(page)).toEqual(
			expect.arrayContaining([
				'totalAssets',
				'totalLiabilities',
				'totalEquity',
				'isBalanced',
			]),
		)
	})

	it('lists the buffer policy thresholds under the schema names', () => {
		const page = pages.find((p) => p.id === 'CashflowBufferPolicy')
		const keys = page.config.columns.map((column) => column.key)
		expect(keys).toEqual(
			expect.arrayContaining(['alertPreAlert', 'alertLowerLimit']),
		)
		expect(keys).not.toContain('alertVooralarm')
		expect(keys).not.toContain('alertOndergrens')
	})
})
