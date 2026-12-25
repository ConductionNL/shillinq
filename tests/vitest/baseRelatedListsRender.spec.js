/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * `relatedLists` is a key no Cn* page component reads (validate-manifest's
 * DEAD_CONFIG_KEYS), so its child tables never render; the gate there scans
 * src/manifest.d only. This covers the base manifest: a page a fragment does
 * not overlay uses `relatedCollections`.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const overlaid = new Set(
	fs
		.readdirSync(path.join(ROOT, 'src/manifest.d'))
		.filter((file) => file.endsWith('.json'))
		.flatMap((file) =>
			(read(`src/manifest.d/${file}`).pages || []).map((page) => page.id),
		),
)
const pages = read('src/manifest.json').pages.filter(
	(page) => !overlaid.has(page.id),
)

// Self-retiring: an entry that no longer declares relatedLists fails the test.
const PENDING = {
	TrialBalanceDetail:
		'TrialBalanceLine holds no link to its TrialBalance (only administrationId and periodId; the balance has fiscalYearId)',
}

describe('base manifest related lists', () => {
	it('declares no relatedLists outside the pending pages', () => {
		const offenders = pages
			.filter((page) => page.config?.relatedLists && !PENDING[page.id])
			.map((page) => page.id)
		expect(offenders).toEqual([])
	})

	it('keeps no stale pending entry', () => {
		const stale = Object.keys(PENDING).filter(
			(id) =>
				!pages.some((page) => page.id === id && page.config?.relatedLists),
		)
		expect(stale).toEqual([])
	})

	it('filters PurchaseOrderDetail lines on the order and opens a line', () => {
		const po = pages.find((page) => page.id === 'PurchaseOrderDetail')
		expect(po.config.relatedCollections[0]).toMatchObject({
			register: 'shillinq',
			schema: 'PurchaseOrderLine',
			filter: { poId: '@objectId' },
		})
	})
})
