/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The object sidebar is loaded the first time a detail page opens it, not
 * with the app's first bundle: App.vue registers it as an async component
 * over the library's own sidebar module (the one CnAppRoot also loads on
 * demand), and does not import it from the library index.
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

const SidebarStub = vi.hoisted(() => ({ name: 'CnObjectSidebarStub' }))

vi.mock('../../src/store/store.js', () => ({
	initializeStores: vi.fn(async () => {}),
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnAppRoot: { name: 'CnAppRoot' } }))
vi.mock(
	'@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js',
	() => ({ default: SidebarStub }),
)

const { default: App } = await import('../../src/App.vue')

describe('App object sidebar', () => {
	it('is an async component that loads the library sidebar module', async () => {
		const sidebar = App.components.CnObjectSidebar
		expect(typeof sidebar.__asyncLoader).toBe('function')
		await expect(sidebar.__asyncLoader()).resolves.toBe(SidebarStub)
	})

	it('is not imported from the library index', () => {
		const source = readFileSync(join(__dirname, '../../src/App.vue'), 'utf8')
		const indexImport = source.match(
			/import\s*\{([^}]*)\}\s*from '@conduction\/nextcloud-vue'/,
		)
		expect(indexImport).not.toBeNull()
		expect(indexImport[1]).not.toMatch(/CnObjectSidebar/)
	})
})
