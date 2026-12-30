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
import { reportViews } from '../../src/components/reporting/reportViews.js'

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
		expect(pages.get(routed.route)).toMatchObject({
			route: '/reporting-compliance',
			component: 'ReportingComplianceOverview',
		})
	})

	it('has every report card name a page that exists', () => {
		const { pages } = effective()
		const missing = reportViews
			.map((view) => view.route || view.id)
			.filter((name) => !pages.has(name))
		expect(reportViews.length).toBeGreaterThan(0)
		expect(missing).toEqual([])
	})

	it('links "View generated reports" to the generated-reports page', () => {
		const { pages } = effective()
		const source = readFileSync(
			join(SRC, 'components/reporting/ReportingComplianceOverview.vue'),
			'utf8',
		)
		expect(source).toMatch(
			/data-testid="reporting-overview-generated-link"\s+:to="\{ name: 'GeneratedReportsIndex' \}">\s*\{\{ t\('shillinq', 'View generated reports'\) \}\}/,
		)
		expect(pages.get('GeneratedReportsIndex')).toMatchObject({
			route: '/reporting-compliance/generated',
			component: 'GeneratedReportsIndex',
		})
	})
})
