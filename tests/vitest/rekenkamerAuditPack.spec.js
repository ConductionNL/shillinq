/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * bookkeeping-rekenkamer-audit-pack REQ-REK-005: Bookkeeping > Audit pack is
 * shown only while the gov-rekenkamer feature is on, and its period page
 * reads the two audit endpoints that appinfo/routes.php serves.
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => fs.readFileSync(path.join(ROOT, file), 'utf8')
const manifest = JSON.parse(read('src/manifest.json'))
const fragment = JSON.parse(
	read('src/manifest.d/bookkeeping-rekenkamer-audit-pack.json'),
)
const shell = JSON.parse(read('src/manifest.d.shell.json'))
const routes = read('appinfo/routes.php')

const entry = fragment.menu
	.flatMap((item) => item.children ?? [item])
	.find((item) => item.id === 'AuditPack')
const page = (id) => fragment.pages.find((p) => p.id === id)

describe('rekenkamer audit pack', () => {
	it('declares the gov-rekenkamer feature off by default', () => {
		const feature = manifest.features.find((f) => f.key === 'gov-rekenkamer')
		expect(feature.default).toBe(false)
	})

	it('shows the menu entry under Bookkeeping only while the feature is on', () => {
		expect(fragment.menu[0].id).toBe('Bookkeeping')
		expect(entry.visibleIf).toEqual({ feature: 'gov-rekenkamer' })
		expect(entry.route).toBe('AuditPack')
	})

	it('opens a period from the index on the audit pack page', () => {
		expect(page('AuditPack').config.schema).toBe('FiscalPeriod')
		expect(page('AuditPack').config.rowRoute).toBe('AuditPackPeriod')
		expect(page('AuditPackPeriod').config.indexRoute).toBe('AuditPack')
	})

	it('reads only endpoints the app serves, for the period on screen', () => {
		const urls = page('AuditPackPeriod').config.widgets.map(
			(w) => w.content.endpointSource.url,
		)
		expect(urls.length).toBeGreaterThan(0)
		for (const url of urls) {
			const route = url.replace('/apps/shillinq', '').split('?')[0]
			expect(routes).toContain(`'url' => '${route}', 'verb' => 'GET'`)
			const query = new URLSearchParams(url.split('?')[1])
			expect(query.get('administrationId')).toBe('@object.administrationId')
			expect(query.get('periodId')).toBe('@object.periodId')
		}
	})

	it('draws the same sample every time the page opens', () => {
		const seeds = page('AuditPackPeriod')
			.config.widgets.map(
				(w) =>
					new URLSearchParams(w.content.endpointSource.url.split('?')[1]),
			)
			.filter((q) => q.has('seed'))
			.map((q) => `${q.get('seed')}/${q.get('sampleSize')}`)
		expect(seeds.length).toBeGreaterThan(0)
		expect(new Set(seeds)).toEqual(new Set(['@objectId/25']))
	})

	it('reaches the generated shell', () => {
		expect(JSON.stringify(shell)).toContain('AuditPackPeriod')
	})
})
