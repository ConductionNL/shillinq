/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * `config.aggregation` / `config.aggregations` on a page is a key no Cn* page
 * component and no renderer reads: it lands in $attrs and draws nothing.
 * OpenRegister materialises a schema's x-openregister-aggregations on every
 * GET, so a computed value shows by listing its field in the page's `data`
 * widget (or a `stat` / `stats-block` widget), never through this key.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const files = [
	'src/manifest.json',
	...fs
		.readdirSync(path.join(ROOT, 'src/manifest.d'))
		.filter((file) => file.endsWith('.json'))
		.map((file) => `src/manifest.d/${file}`),
]
const pages = files.flatMap((file) =>
	(read(file).pages || []).map((page) => ({ file, page })),
)

const DEAD = ['aggregation', 'aggregations']

/**
 * The fields a page's data widgets list.
 *
 * @param {object} page A manifest page.
 * @return {Array<string>} The included field names.
 */
function dataFields(page) {
	return (page.config?.widgets || [])
		.filter((widget) => widget.type === 'data')
		.flatMap((widget) => widget.content?.include || [])
}

describe('page config aggregation keys', () => {
	it('reads the base manifest and every fragment', () => {
		expect(files.length).toBeGreaterThan(1)
		expect(pages.length).toBeGreaterThan(100)
	})

	it('declares no aggregation key on any page config', () => {
		const offenders = pages
			.filter(({ page }) =>
				DEAD.some((key) => Object.hasOwn(page.config || {}, key)),
			)
			.map(({ file, page }) => `${file}#${page.id}`)
		expect(offenders).toEqual([])
	})

	it('shows the values the removed keys pointed at in the data widget', () => {
		const byId = Object.fromEntries(pages.map(({ page }) => [page.id, page]))
		expect(dataFields(byId.DBAIntakeDetail)).toEqual(
			expect.arrayContaining(['totalScore', 'maxScore']),
		)
		expect(dataFields(byId.CashflowBufferPolicyDetail)).toEqual(
			expect.arrayContaining([
				'berekendeBuffer',
				'alertPreAlert',
				'alertLowerLimit',
			]),
		)
		expect(dataFields(byId.BalanceSheetDetail)).toEqual(
			expect.arrayContaining([
				'totalAssets',
				'totalLiabilities',
				'totalEquity',
				'isBalanced',
			]),
		)
	})

	it('lists the buffer policy thresholds under the schema names', () => {
		const index = pages.find(
			({ page }) => page.id === 'CashflowBufferPolicy',
		).page
		const keys = index.config.columns.map((column) => column.key)
		expect(keys).toEqual(
			expect.arrayContaining(['alertPreAlert', 'alertLowerLimit']),
		)
		expect(keys).not.toContain('alertVooralarm')
	})
})
