/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The spend analysis page joins the navigation as a child of the existing
 * ReportingCompliance group: its fragment adds no top-level menu entry of its
 * own, and the group it extends is already in the base manifest.
 *
 * @spec openspec/specs/spend-analytics/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const base = readJson('src/manifest.json')
const fragment = readJson('src/manifest.d/spend-analytics-ui.json')

describe('spend analysis menu entry', () => {
	it('extends the ReportingCompliance group the base manifest already has', () => {
		const baseIds = base.menu.map((entry) => entry.id)

		expect(fragment.menu.map((entry) => entry.id)).toEqual([
			'ReportingCompliance',
		])
		expect(baseIds).toContain('ReportingCompliance')
	})

	it('adds the page as a child of that group and no other top-level entry', () => {
		const topLevelIds = new Set(base.menu.map((entry) => entry.id))
		const newTopLevel = fragment.menu.filter(
			(entry) => !topLevelIds.has(entry.id),
		)
		const children = fragment.menu[0].children.map((child) => child.route)

		expect(newTopLevel).toHaveLength(0)
		expect(children).toEqual(['SpendAnalytics'])
		expect(fragment.pages.map((p) => p.id)).toContain('SpendAnalytics')
	})
})
