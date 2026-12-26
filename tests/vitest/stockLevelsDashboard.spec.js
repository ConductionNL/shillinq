/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * StockLevelsDashboard placed a `table` with a custom `aggregation` key no
 * renderer reads and a tile with no source, so it drew "No items" and an
 * empty count. The low-stock chart now counts open ReorderProposals per
 * location (the daily reorder pass's low-stock alert) and the tile counts
 * draft purchase orders awaiting approval.
 *
 * @spec openspec/specs/inventory-reorder-automation/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { bodyWidgets, contentOf } from './helpers/widgetDialect.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const widgets = bodyWidgets(
	manifest.pages.find((page) => page.id === 'StockLevelsDashboard'),
)
const widget = (id) => widgets.find((candidate) => candidate.id === id)

describe('StockLevelsDashboard', () => {
	it('counts open reorder proposals per location', () => {
		const chart = widget('low-stock-by-location')
		expect(chart.widgetKey).toBe('chart')
		expect(contentOf(chart).dataSource).toMatchObject({
			schema: 'ReorderProposal',
			filter: { statusCode: 'open' },
			aggregate: { groupBy: 'locationCode', metric: 'count' },
		})
	})

	it('counts draft purchase orders awaiting approval', () => {
		const tile = widget('auto-po-pending')
		expect(tile.widgetKey).toBe('stat')
		expect(contentOf(tile).source).toMatchObject({
			schema: 'PurchaseOrder',
			metric: 'count',
			filter: { statusCode: 'draft' },
		})
	})

	it('places both widgets', () => {
		expect(widgets.map((item) => item.id).sort()).toEqual([
			'auto-po-pending',
			'low-stock-by-location',
		])
	})
})
