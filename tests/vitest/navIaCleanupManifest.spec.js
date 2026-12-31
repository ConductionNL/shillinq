/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The navigation corrections of shillinq-nav-ia-cleanup: the Manual Journals
 * label, the unchanged route and schema, the deep-linkable Projects and
 * Utilisatie pages, and one registration per purchasing detail route.
 *
 * @spec openspec/specs/shillinq-nav-ia-cleanup/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandPageTemplates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const base = readJson('src/manifest.json')
const fragments = fs
	.readdirSync(path.join(ROOT, 'src/manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson(`src/manifest.d/${name}`))
// Detail pages written as template instances count as pages, as they do at boot.
const pages = [...expandPageTemplates(base, { throwOnError: true }).pages, ...fragments.flatMap((f) => f.pages ?? [])]
const page = (id) => pages.filter((p) => p.id === id)

const menuEntries = []
function collect(nodes) {
	for (const node of nodes ?? []) {
		menuEntries.push(node)
		collect(node.children)
	}
}
collect(base.menu)

describe('Manual Journals relabel', () => {
	it('shows the disambiguated label on the entry and the page', () => {
		const entry = menuEntries.find((e) => e.id === 'Journals')
		expect(entry.label).toBe('Manual Journals')
		expect(page('Journals')[0].title).toBe('Manual Journals')
	})

	it('translates the label to Memoriaalboekingen under the English key', () => {
		const nl = readJson('l10n/source/nl.json')
		const entries = nl.translations ?? nl
		expect(entries['Manual Journals']).toBe('Memoriaalboekingen')
	})

	it('keeps the menu id, route and schema, and the ledger stays a separate entry', () => {
		const entry = menuEntries.find((e) => e.id === 'Journals')
		expect(entry.route).toBe('Journals')
		const journals = page('Journals')
		expect(journals).toHaveLength(1)
		expect(journals[0].config.schema).toBe('JournalEntry')
		expect(journals[0].config.detailRoute).toBe('JournalDetail')
		const ledger = page('GeneralLedger')[0]
		expect(ledger.config.schema).toBe('GLTransaction')
	})
})

describe('pages that lost a menu entry stay routable', () => {
	it('keeps Projects as a page that lists its objects', () => {
		const projects = page('Projects')
		expect(projects).toHaveLength(1)
		expect(projects[0].type).toBe('index')
		expect(projects[0].route).toBeTruthy()
		expect(projects[0].config.detailRoute).toBe('ProjectDetail')
	})

	it('keeps Utilisatie as its own dashboard page', () => {
		const utilisatie = page('Utilisatie')
		expect(utilisatie).toHaveLength(1)
		expect(utilisatie[0].type).toBe('dashboard')
	})
})

describe('purchasing detail routes are registered once', () => {
	it.each([
		['PurchaseOrderDetail', '/inkoop/purchase-orders/:id', 'PurchaseOrders'],
		['GoodsReceiptDetail', '/inkoop/goods-receipts/:id', 'GoodsReceipts'],
	])('%s has one id, one path and one owning index leaf', (id, route, index) => {
		expect(page(id)).toHaveLength(1)
		expect(pages.filter((p) => p.route === route)).toHaveLength(1)
		expect(page(id)[0].config.indexRoute).toBe(index)
		expect(page(index)[0].config.detailRoute).toBe(id)
	})
})
