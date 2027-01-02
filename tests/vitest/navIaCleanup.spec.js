/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The manifest side of shillinq-nav-ia-cleanup: the Manual Journals relabel,
 * the removed Projecten duplicate and the single registration of each
 * Purchasing detail route. Reads the bundled manifest and every fragment, the
 * same pages the app merges at boot.
 *
 * @spec openspec/specs/shillinq-nav-ia-cleanup/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandPageTemplates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'

const root = path.resolve(__dirname, '../..')
const base = JSON.parse(fs.readFileSync(path.join(root, 'src/manifest.json'), 'utf8'))
const fragmentDir = path.join(root, 'src/manifest.d')

// Detail pages written as template instances count as pages, as they do at boot.
const pages = [...expandPageTemplates(base, { throwOnError: true }).pages]
for (const file of fs.readdirSync(fragmentDir).filter((f) => f.endsWith('.json'))) {
	const fragment = JSON.parse(fs.readFileSync(path.join(fragmentDir, file), 'utf8'))
	pages.push(...(fragment.pages ?? []))
}

const flattenMenu = (items) => items.flatMap((item) => [item, ...flattenMenu(item.children ?? [])])
const menu = flattenMenu(base.menu)
const pagesWithId = (id) => pages.filter((p) => p.id === id)
const landingCards = pages.find((p) => p.id === 'BookkeepingOverview').config.sections.flatMap((s) => s.cards)

describe('shillinq-nav-ia-cleanup', () => {
	it('labels the JournalEntry entry Manual Journals, beside General Ledger', () => {
		const journals = menu.find((m) => m.id === 'Journals')
		const ledger = menu.find((m) => m.id === 'GeneralLedger')

		expect(journals.label).toBe('Manual Journals')
		expect(pagesWithId('Journals')[0].config.schema).toBe('JournalEntry')
		expect(ledger).toBeDefined()
		expect(pagesWithId('GeneralLedger')[0].config.schema).toBe('GLTransaction')
		expect(journals).not.toBe(ledger)
	})

	it('keeps the Journals id, route and schema, and only the label changed', () => {
		const journals = menu.find((m) => m.id === 'Journals')
		const page = pagesWithId('Journals')

		expect(journals.route).toBe('Journals')
		expect(page).toHaveLength(1)
		expect(page[0].route).toBe('/journals')
		expect(page[0].config.schema).toBe('JournalEntry')
		expect(page[0].title).toBe('Manual Journals')
	})

	/**
	 * @spec openspec/specs/shillinq-nav-ia-cleanup/spec.md#scenario-only-one-project-nav-entry-remains
	 */
	it('has no ProjectenOverzicht page and no menu entry that opens one', () => {
		expect(pagesWithId('ProjectenOverzicht')).toHaveLength(0)
		expect(menu.filter((m) => m.route === 'ProjectenOverzicht' || m.id === 'ProjectenOverzicht')).toHaveLength(0)
		// The Project schema keeps its one home, the Projects page, and the Bookkeeping landing page cards it.
		const projects = pagesWithId('Projects')
		expect(projects).toHaveLength(1)
		const sameSchema = pages.filter((p) => p.type === 'index' && p.config?.schema === projects[0].config.schema)
		expect(sameSchema.map((p) => p.id)).toEqual(['Projects'])
		expect(landingCards.map((c) => c.id)).toContain('Projects')
	})

	/**
	 * @spec openspec/specs/shillinq-nav-ia-cleanup/spec.md#scenario-utilisatie-is-relocated-not-merged
	 */
	it('keeps Utilisatie as its own page and leaves CostProjects retired', () => {
		expect(pagesWithId('Utilisatie')).toHaveLength(1)
		expect(landingCards.map((c) => c.route)).toContain('Utilisatie')
		expect(pagesWithId('CostProjects')).toHaveLength(0)
		expect(menu.filter((m) => m.id === 'CostProjects')).toHaveLength(0)
	})

	it('registers each Purchasing detail route once, under its own index leaf', () => {
		for (const [id, route, schema] of [
			['PurchaseOrderDetail', '/inkoop/purchase-orders/:id', 'PurchaseOrder'],
			['GoodsReceiptDetail', '/inkoop/goods-receipts/:id', 'GoodsReceiptNote'],
		]) {
			const matches = pagesWithId(id)
			expect(matches).toHaveLength(1)
			expect(matches[0].route).toBe(route)
			expect(matches[0].config.schema).toBe(schema)
			expect(pages.filter((p) => p.route === route)).toHaveLength(1)
		}
		expect(pagesWithId('PurchaseOrderDetail')[0].route).not.toBe(pagesWithId('GoodsReceiptDetail')[0].route)
	})
})
