/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * nav-clusters REQ-NAVC-002 and REQ-NAVC-003: a cluster's menu node names a
 * custom landing page, a merged duplicate index page survives as one page with
 * menu presets, and a pair that differs is kept apart. Read from the effective
 * manifest, built the way src/main.js builds it.
 *
 * @spec openspec/specs/nav-clusters/spec.md#scenario-a-clusters-top-level-menu-node-carries-a-route-to-its-landing-page
 * @spec openspec/specs/nav-clusters/spec.md#scenario-a-merge-verdict-duplicate-page-is-gone-and-its-filter-survives-as-a-preset
 * @spec openspec/specs/nav-clusters/spec.md#scenario-a-keep-verdict-pair-is-not-merged
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import manifestShell from '../../src/manifest.d.shell.json'
import bundledManifest from '../../src/manifest.json'
import menuLayout from '../../src/menu-layout.json'

const effective = buildManifest(bundledManifest, manifestShell.fragments, menuLayout)
const pageById = (id) => effective.pages.filter((p) => p.id === id)

/**
 * Every menu node below the top level, flattened.
 *
 * @param {Array<object>} menu The effective menu.
 * @return {Array<object>} The nodes.
 */
function allNodes(menu) {
	return menu.flatMap((n) => [n, ...allNodes(n.children ?? [])])
}

describe('nav-clusters landing routes and merged pages', () => {
	it('gives each cluster node a route to a custom landing page', () => {
		const clusters = [
			'Bookkeeping',
			'Sales',
			'Purchasing',
			'BankingCashflow',
			'Taxes',
		]
		for (const id of clusters) {
			const node = effective.menu.find((n) => n.id === id)
			expect(node, id).toBeTruthy()
			expect(node.route, id).toBeTruthy()
			const pages = pageById(node.route)
			expect(pages, `${id} -> ${node.route}`).toHaveLength(1)
			expect(pages[0].type).toBe('custom')
		}
	})

	it('keeps one index page for KORRegistration and reaches it by presets', () => {
		// The effective manifest carries a slim page projection, so the schema is read from the fragments.
		const dir = path.resolve(__dirname, '../../src/manifest.d')
		const korPages = fs
			.readdirSync(dir)
			.filter((f) => f.endsWith('.json'))
			.flatMap(
				(f) =>
					JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')).pages
					?? [],
			)
			.filter(
				(p) => p.type === 'index' && p.config?.schema === 'KORRegistration',
			)
		expect(korPages.map((p) => p.id)).toEqual(['KorDashboard'])
		expect(pageById('KorAanmelding')).toHaveLength(0)
		expect(pageById('KorOpzegging')).toHaveLength(0)

		const presets = allNodes(effective.menu).filter(
			(n) => n.route === 'KorDashboard' && n.query?.status,
		)
		expect(presets.length).toBeGreaterThanOrEqual(2)
	})

	it('keeps Contracts and RevenueContracts as separate pages with their own titles', () => {
		const contracts = pageById('Contracts')
		const revenue = pageById('RevenueContracts')
		expect(contracts).toHaveLength(1)
		expect(revenue).toHaveLength(1)
		expect(contracts[0].title).not.toBe(revenue[0].title)
	})
})
