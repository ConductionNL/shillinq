/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Golden record of the card sections each cluster landing page hands to
 * ClusterOverview. Translation is replaced by a marker, so the record pins
 * every section and card id, route, query and the source string each label
 * is translated from, compared with
 * tests/vitest/fixtures/clusterOverviewSections.golden.json.
 *
 * SHILLINQ_GOLDEN_RECORD=1 rewrites the record.
 *
 * @spec openspec/specs/nav-clusters/spec.md#req-navc-002
 */

import fs from 'fs'
import path from 'path'
import { afterAll, describe, expect, it, vi } from 'vitest'
import BankingCashflowOverview from '../../src/components/banking-cashflow/BankingCashflowOverview.vue'
import TaxesOverview from '../../src/components/taxes/TaxesOverview.vue'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => `${app}:${text}`,
}))

const GOLDEN = path.resolve(
	__dirname,
	'fixtures/clusterOverviewSections.golden.json',
)
const RECORD = process.env.SHILLINQ_GOLDEN_RECORD === '1'
const golden = RECORD ? {} : JSON.parse(fs.readFileSync(GOLDEN, 'utf8'))
const recorded = {}

const PAGES = {
	BankingCashflowOverview,
	TaxesOverview,
}

describe('cluster overview sections', () => {
	it.each(Object.keys(PAGES))('%s', (name) => {
		const page = PAGES[name]
		const instance = { t: page.methods.t }
		const sections = page.computed.sections.call(instance)
		recorded[name] = sections
		if (!RECORD) {
			expect(sections).toStrictEqual(golden[name])
		}
	})
})

describe('the Sales links page', () => {
	it.skipIf(RECORD)('declares the sections the hand-written landing page drew', () => {
		const fragment = JSON.parse(
			fs.readFileSync(path.resolve(__dirname, '../../src/manifest.d/nav-six-clusters-landing-pages.json'), 'utf8'),
		)
		const page = fragment.pages.find((p) => p.id === 'SalesOverview')
		expect(page.type).toBe('links')
		const strip = (text) => text.replace('shillinq:', '')
		const expected = golden.SalesOverview.map((section) => ({
			id: section.id,
			title: strip(section.label),
			cards: section.cards.map((card) => ({ ...card, label: strip(card.label) })),
		}))
		expect(page.config.sections).toStrictEqual(expected)
	})
})

describe('the Purchasing links page', () => {
	it.skipIf(RECORD)('declares the sections the hand-written landing page drew', () => {
		const fragment = JSON.parse(
			fs.readFileSync(path.resolve(__dirname, '../../src/manifest.d/nav-six-clusters-landing-pages.json'), 'utf8'),
		)
		const page = fragment.pages.find((p) => p.id === 'PurchasingOverview')
		expect(page.type).toBe('links')
		const strip = (text) => text.replace('shillinq:', '')
		const expected = golden.PurchasingOverview.map((section) => ({
			id: section.id,
			title: strip(section.label),
			cards: section.cards.map((card) => ({ ...card, label: strip(card.label) })),
		}))
		expect(page.config.sections).toStrictEqual(expected)
	})
})

describe('the Bookkeeping links page', () => {
	it.skipIf(RECORD)('declares the sections the hand-written landing page drew', () => {
		const fragment = JSON.parse(
			fs.readFileSync(path.resolve(__dirname, '../../src/manifest.d/nav-six-clusters-landing-pages.json'), 'utf8'),
		)
		const page = fragment.pages.find((p) => p.id === 'BookkeepingOverview')
		expect(page.type).toBe('links')
		const strip = (text) => text.replace('shillinq:', '')
		const expected = golden.BookkeepingOverview.map((section) => ({
			id: section.id,
			title: strip(section.label),
			cards: section.cards.map((card) => ({ ...card, label: strip(card.label) })),
		}))
		expect(page.config.sections).toStrictEqual(expected)
	})
})

afterAll(() => {
	if (RECORD) {
		fs.writeFileSync(GOLDEN, JSON.stringify(recorded, null, '\t') + '\n')
	}
})
