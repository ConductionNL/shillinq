/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Every page a manifest entry points at by id exists: a detail page's
 * indexRoute (its way back), an index page's detailRoute, a related
 * collection's rowRoute and a navigate handler's route. Four detail pages
 * named an index that was never declared (30 Nov 2026).
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandedBaseManifest } from './helpers/expandedManifest.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const files = ['src/manifest.json', ...fs.readdirSync(path.join(ROOT, 'src/manifest.d')).filter((file) => file.endsWith('.json')).map((file) => `src/manifest.d/${file}`)]
const pages = files.flatMap((file) => (file === 'src/manifest.json' ? expandedBaseManifest.pages : (read(file).pages || [])).map((page) => ({ file, page })))
const pageIds = new Set(pages.map(({ page }) => page.id))
const ROUTE_KEYS = ['indexRoute', 'detailRoute', 'rowRoute']

function references(value, found = []) {
	if (Array.isArray(value)) {
		value.forEach((item) => references(item, found))
	} else if (value && typeof value === 'object') {
		for (const key of ROUTE_KEYS) {
			if (typeof value[key] === 'string' && value[key] !== '') {
				found.push(`${key} ${value[key]}`)
			}
		}
		if (value.handler === 'navigate' && typeof value.route === 'string') {
			found.push(`navigate ${value.route}`)
		}
		Object.values(value).forEach((item) => references(item, found))
	}
	return found
}

describe('page references', () => {
	it('point at pages that exist', () => {
		const broken = pages.flatMap(({ file, page }) => references(page.config)
			.filter((reference) => !pageIds.has(reference.split(' ')[1]))
			.map((reference) => `${file}: ${page.id} ${reference}`))
		expect(broken).toEqual([])
	})
})
