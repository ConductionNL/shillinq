/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The governance and audit leaves live in the Settings foldout, not in the
 * transactional navigation (governance-compliance-settings).
 *
 * `settingsSection` lists MENU ids, and an id that matches no menu entry lifts
 * nothing and says nothing, so the guard is here and not in a reviewer's eye.
 * BookkeepingDestructionReport is the seventh leaf: it left the menu for a card
 * on the Reporting & Compliance page (ADR-112, one place, never both), so it is
 * in `removals` and must stay routable, not be listed in the foldout.
 *
 * @spec openspec/specs/governance-compliance-settings/spec.md#requirement-req-govset-001
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '..', '..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const manifest = readJson('src', 'manifest.json')
const layout = readJson('src', 'menu-layout.json')

const RELOCATED = [
	'AllocationRules',
	'BookkeepingAuditTrail',
	'BookkeepingChangeHistory',
	'BookkeepingActivityFeed',
	'BookkeepingComplianceExport',
	'Bewaartermijnen',
]

const menuIds = new Set()
function walk(items) {
	for (const item of items) {
		menuIds.add(item.id)
		walk(item.children ?? [])
	}
}
walk(manifest.menu)

describe('governance leaves leave the transactional navigation', () => {
	it.each(RELOCATED)(
		'%s is a menu entry that the Settings foldout lifts out',
		(id) => {
			expect(menuIds.has(id)).toBe(true)
			expect(layout.settingsSection).toContain(id)
		},
	)

	it('lists each relocated id once, and never as a relocation or a removal', () => {
		for (const id of RELOCATED) {
			expect(
				layout.settingsSection.filter((entry) => entry === id),
			).toHaveLength(1)
			expect(layout.removals).not.toContain(id)
			expect(layout.relocations[id]).toBeUndefined()
		}
	})

	it('keeps the destruction report a Reporting & Compliance card, not a foldout entry', () => {
		expect(layout.removals).toContain('BookkeepingDestructionReport')
		expect(layout.settingsSection).not.toContain('BookkeepingDestructionReport')
	})
})

describe('relocated pages stay routable', () => {
	const pages = new Map(manifest.pages.map((page) => [page.id, page]))

	it.each([...RELOCATED, 'BookkeepingDestructionReport'])(
		'%s keeps its page and route',
		(id) => {
			const page = pages.get(id)
			expect(page).toBeDefined()
			expect(page.route).toMatch(/^\//)
		},
	)

	it('keeps the audit leaves read-only log pages', () => {
		for (const id of [
			'BookkeepingAuditTrail',
			'BookkeepingChangeHistory',
			'BookkeepingActivityFeed',
		]) {
			expect(pages.get(id).type).toBe('logs')
		}
	})
})
