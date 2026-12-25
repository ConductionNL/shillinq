/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The Cashflow Forecast and Group Liquidity dashboards drew a list-block
 * (a type no registered widget renders) and stats tiles with a hard-coded
 * count of 0. Each tile now aggregates its schema and each list is an
 * object-table, so the pages show the forecast, the KPIs and the FX positions.
 *
 * @spec openspec/specs/bookkeeping-treasury-ihb/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const fragment = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.d/30-treasury-ihb.json'), 'utf8'),
)
const pageOf = (id) => fragment.pages.find((candidate) => candidate.id === id)

describe.each(['CashflowForecast', 'GroupLiquidityDashboard'])('%s', (id) => {
	const config = pageOf(id).config

	it('draws no list-block and no tile with a fixed count', () => {
		for (const widget of config.widgets) {
			expect(widget.type, widget.id).not.toBe('list-block')
			expect(widget.props?.count, widget.id).toBeUndefined()
		}
	})

	it('places every widget, and every tile reads its value from a source', () => {
		const placed = new Set(config.layout.map((item) => item.widgetId))
		for (const widget of config.widgets) {
			expect(placed.has(widget.id), widget.id).toBe(true)
			if (widget.type === 'stat') {
				expect(
					Boolean(widget.content.source || widget.content.endpointSource),
					widget.id,
				).toBe(true)
			}
		}
	})
})

describe('CashflowForecast', () => {
	it('sums week 13 closing cash per scenario', () => {
		const widgets = pageOf('CashflowForecast').config.widgets
		for (const [widgetId, scenario] of [
			['forecast-base', 'base'],
			['forecast-downside', 'downside'],
			['forecast-stress', 'stress'],
		]) {
			const source = widgets.find((widget) => widget.id === widgetId).content
				.source
			expect(source).toMatchObject({
				schema: 'CashForecast',
				metric: 'sum',
				field: 'closingCash',
				filter: { scenario, forecastWeek: 13 },
			})
		}
	})

	it('counts the base weeks more than EUR 50K below the prior forecast', () => {
		const source = pageOf('CashflowForecast').config.widgets.find(
			(widget) => widget.id === 'forecast-alerts',
		).content.source
		expect(source).toMatchObject({
			metric: 'count',
			filter: { scenario: 'base', varianceVsPriorForecast: { lt: -50000 } },
		})
	})
})
