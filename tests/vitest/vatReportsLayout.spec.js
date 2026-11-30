/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * tax-vat-position-and-suppletie REQ-VPS-001: the BTW report draws the
 * position tile and the per-box table. A dashboard draws only the widgets its
 * layout places; VATReports had widgets and no layout, so the page showed
 * "No widgets configured" (e2e tax-vat-position-and-suppletie, 30 Nov 2026).
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const fragment = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.d/bookkeeping-vat-btw-filing.json'), 'utf8'),
)
const page = fragment.pages.find((candidate) => candidate.id === 'VATReports')

describe('VATReports layout', () => {
	it('places the position tile and the per-box table', () => {
		const placed = (page.config.layout ?? []).map((item) => item.widgetId)
		expect(placed).toEqual(['position-payable', 'position-boxes'])
	})

	it('places only widgets the page declares', () => {
		const declared = new Set(page.config.widgets.map((widget) => widget.id))
		for (const item of page.config.layout) {
			expect(declared.has(item.widgetId), item.widgetId).toBe(true)
		}
	})
})
