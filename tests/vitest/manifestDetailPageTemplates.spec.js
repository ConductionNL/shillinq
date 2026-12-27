/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The near-identical detail pages of src/manifest.json are template instances.
 * Expanding the manifest with the library's expandPageTemplates must give back,
 * page for page, the hand-written pages the templates replaced (the committed
 * snapshot in tests/fixtures/manifest-detail-templates-expected.json).
 *
 * @spec exclude manifest integrity test, no behaviour change
 */

import { createRequire } from 'module'
import { describe, expect, it } from 'vitest'
import { expandPageTemplates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'

const require = createRequire(import.meta.url)
const manifest = require('../../src/manifest.json')
const expected = require('../fixtures/manifest-detail-templates-expected.json')

/** Sort object keys so the comparison ignores key order. */
function sorted (value) {
	if (Array.isArray(value)) {
		return value.map(sorted)
	}
	if (value !== null && typeof value === 'object') {
		return Object.fromEntries(Object.keys(value).sort().map((key) => [key, sorted(value[key])]))
	}
	return value
}

describe('detail page templates', () => {
	const result = expandPageTemplates(manifest, { throwOnError: true })

	it('expands every instance without an error', () => {
		expect(result.errors).toEqual([])
		expect(result.expandedCount).toBe(expected.length)
		expect(manifest.pageInstances).toHaveLength(expected.length)
	})

	it('gives back every migrated page exactly as it was written by hand', () => {
		const byId = new Map(result.pages.map((page) => [page.id, page]))
		for (const page of expected) {
			expect(sorted(byId.get(page.id)), page.id).toEqual(sorted(page))
		}
	})

	it('keeps the migrated ids out of the stored pages list', () => {
		const stored = new Set(manifest.pages.map((page) => page.id))
		for (const page of expected) {
			expect(stored.has(page.id), page.id).toBe(false)
		}
	})

	it('declares each template once with the structure its instances share', () => {
		const used = new Set(manifest.pageInstances.map((instance) => instance.templateRef))
		expect([...used].sort()).toEqual(manifest.pageTemplates.map((template) => template.id).sort())
		for (const template of manifest.pageTemplates) {
			const instances = manifest.pageInstances.filter((instance) => instance.templateRef === template.id)
			expect(instances.length, template.id).toBeGreaterThanOrEqual(2)
		}
	})
})
