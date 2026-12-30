/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The renamed cost item and cost object pages keep their old Dutch paths.
 *
 * @spec openspec/specs/nav-reachability/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import {
	LEGACY_PATH_REDIRECTS,
	legacyRedirectRoutes,
} from '../../src/utils/legacyRoutes.js'

const manifest = JSON.parse(
	readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'),
)

// A page is either a literal entry or a template call that carries its id and route in params.
const pagesById = new Map(
	[...manifest.pages, ...manifest.pageInstances].map((page) => {
		const source = page.params ?? page
		return [source.id, { id: source.id, route: source.route }]
	}),
)

function routerWithRenamedPages() {
	const pages = LEGACY_PATH_REDIRECTS.map(({ name }) => pagesById.get(name))
	const routes = pages.map((page) => ({
		name: page.id,
		path: page.route,
		component: { render: () => null },
	}))
	return createRouter({
		history: createMemoryHistory(),
		routes: [...routes, ...legacyRedirectRoutes()],
	})
}

describe('legacy page paths', () => {
	it('names a page that exists for every old path', () => {
		for (const { name } of LEGACY_PATH_REDIRECTS) {
			expect(pagesById.has(name)).toBe(true)
		}
	})

	it('sends the old cost item path to the renamed page with both parameters', async () => {
		const router = routerWithRenamedPages()

		await router.push('/bookkeeping/r-d-subsidies/s1/kostenposten/k9?tab=files')

		expect(router.currentRoute.value.name).toBe('CostItemDetail')
		expect(router.currentRoute.value.params).toEqual({
			subsidieId: 's1',
			id: 'k9',
		})
		expect(router.currentRoute.value.query).toEqual({ tab: 'files' })
		expect(router.currentRoute.value.path).toBe(
			'/bookkeeping/r-d-subsidies/s1/cost-items/k9',
		)
	})

	it('sends the old cost object path to the renamed page', async () => {
		const router = routerWithRenamedPages()

		await router.push('/bookkeeping/dimensions/kostendragers/d4')

		expect(router.currentRoute.value.name).toBe('CostObjectDetail')
		expect(router.currentRoute.value.path).toBe(
			'/bookkeeping/dimensions/cost-objects/d4',
		)
	})
})
