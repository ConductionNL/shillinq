/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The navigation scenarios of the reporting-report-library spec, read from the
 * real manifest files: the Reporting & Compliance entry opens the overview, each
 * report card names a page that exists, and "View generated reports" names the
 * generated-reports page. The link markup is read from the component source.
 */

import { readdirSync, readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const SRC = join(dirname(fileURLToPath(import.meta.url)), '../../src')

/**
 * Parse a JSON file under src/.
 *
 * @param {string} path The path relative to src/.
 * @return {object} The parsed document.
 */
function readJson(path) {
	return JSON.parse(readFileSync(join(SRC, path), 'utf8'))
}

/**
 * The base manifest merged with every fragment's pages.
 *
 * @return {{base: object, pages: Map<string, object>, fragments: object[]}} The merge.
 */
function effective() {
	const base = readJson('manifest.json')
	const fragments = readdirSync(join(SRC, 'manifest.d'))
		.filter((name) => name.endsWith('.json'))
		.map((name) => readJson(`manifest.d/${name}`))
	const pages = new Map()
	for (const doc of [base, ...fragments]) {
		for (const page of doc.pages ?? []) {
			pages.set(page.id, page)
		}
	}
	return { base, pages, fragments }
}

describe('Reporting & Compliance overview navigation', () => {
	it('opens the overview from the cluster entry', () => {
		const { base, pages, fragments } = effective()
		const cluster = base.menu.find((item) => item.id === 'ReportingCompliance')
		expect(cluster.label).toBe('Reporting & Compliance')

		const routed = fragments
			.flatMap((fragment) => fragment.menu ?? [])
			.find((item) => item.id === 'ReportingCompliance' && item.route)
		expect(routed.route).toBe('ReportingComplianceOverview')
		const overview = pages.get(routed.route)
		expect(overview).toMatchObject({
			route: '/reporting-compliance',
			type: 'links',
		})
		expect(overview.component).toBeUndefined()
	})

	it('has every report card name a page that exists', () => {
		const { pages } = effective()
		const cards = pages.get('ReportingComplianceOverview').config.cards
		const missing = cards
			.map((card) => card.route)
			.filter((name) => !pages.has(name))
		expect(cards.length).toBeGreaterThan(0)
		expect(missing).toEqual([])
	})

	it('links "View generated reports" to the generated-reports page', () => {
		const { pages } = effective()
		const overview = pages.get('ReportingComplianceOverview')
		expect(overview.config.cards).toContainEqual(
			expect.objectContaining({
				label: 'View generated reports',
				route: 'GeneratedReportsIndex',
			}),
		)
		expect(pages.get('GeneratedReportsIndex')).toMatchObject({
			route: '/reporting-compliance/generated',
			component: 'GeneratedReportsIndex',
		})
	})

	it('opens every catalogue report in the Generate dialog of the generated-reports page', () => {
		const { pages } = effective()
		const generate = pages
			.get('ReportingComplianceOverview')
			.config.cards.filter((card) => card.query?.generate)
		expect(generate.length).toBeGreaterThan(0)
		for (const card of generate) {
			expect(card.route).toBe('GeneratedReportsIndex')
		}
	})
})
