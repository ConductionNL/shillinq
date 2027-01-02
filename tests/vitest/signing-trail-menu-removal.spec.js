/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shillinq does not own a signing trail (REQ-SIGN-007). The Bookkeeping menu
 * entry is retired through `removals`, while the page itself stays declared in
 * the manifest so a deep link to its route still opens.
 *
 * @spec openspec/specs/shillinq-delegate-signing/spec.md
 */

import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const json = (path) => JSON.parse(readFileSync(resolve(root, path), 'utf8'))

describe('the signing audit trail leaves the Bookkeeping menu (REQ-SIGN-007)', () => {
	it('lists BookkeepingSigningTrail in the menu removals', () => {
		expect(json('src/menu-layout.json').removals).toContain('BookkeepingSigningTrail')
	})

	it('names the Audit Trail as the entry that replaces it (decided 28 Dec 2026)', () => {
		expect(json('src/menu-layout.json').removalsReplacedBy.BookkeepingSigningTrail).toBe('BookkeepingAuditTrail')
	})

	it('links to the page from the header of the Audit Trail page', () => {
		const pages = json('src/manifest.json').pages
		const audit = pages.find((entry) => entry.id === 'BookkeepingAuditTrail')
		expect(audit.actionsComponent).toBe('SigningTrailLink')
		expect(readFileSync(resolve(root, 'src/registry.js'), 'utf8')).toMatch(/SigningTrailLink:\s*\{/)
		expect(readFileSync(resolve(root, 'src/components/bookkeeping/SigningTrailLink.vue'), 'utf8')).toContain("name: 'BookkeepingSigningTrail'")
	})

	it('keeps the page declared, so its route stays reachable by link', () => {
		const pages = json('src/manifest.json').pages
		const page = pages.find((entry) => entry.id === 'BookkeepingSigningTrail')
		expect(page, 'the page definition').toBeDefined()
		expect(page.route).toBeTruthy()
	})

	it('records why the page has no menu path, in the reachability baseline', () => {
		const reason = json('tests/nav-reachability-baseline.json').exceptions.BookkeepingSigningTrail
		expect(reason).toMatch(/REQ-SIGN-007/)
	})
})
