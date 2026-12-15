/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Every icon a manifest or register file names is registered in src/icons.js.
 *
 * CnAppNav, CnIcon and the index/detail page headers resolve an `icon` by its
 * PascalCase name through the registry `registerIcons()` fills from
 * src/icons.js (ADR-077 rule 3, ADR-062 rule 8). A name that is not registered
 * renders no icon in the navigation, or the default dashboard glyph in a
 * widget, without any error. So the guard sits here: every `*icon*` value that
 * names a vue-material-design-icons component must be both imported and
 * exported by the registry.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const root = path.resolve(__dirname, '..', '..')
const mdiDir = path.join(root, 'node_modules', 'vue-material-design-icons')

/**
 * List the JSON files under a directory, recursively.
 *
 * @param {string} dir absolute directory
 * @return {string[]} absolute file paths
 */
function jsonFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return jsonFiles(full)
		}
		return entry.name.endsWith('.json') ? [full] : []
	})
}

const iconsSource = fs.readFileSync(path.join(root, 'src', 'icons.js'), 'utf8')
const imported = new Set(
	[
		...iconsSource.matchAll(
			/^import (\w+) from 'vue-material-design-icons\/(\w+)\.vue'$/gm,
		),
	]
		.filter((m) => m[1] === m[2])
		.map((m) => m[1]),
)
const exported = new Set(
	[...iconsSource.split('export default {')[1].matchAll(/^\t(\w+),$/gm)].map(
		(m) => m[1],
	),
)
const mdiNames = new Set(
	fs
		.readdirSync(mdiDir)
		.filter((f) => f.endsWith('.vue'))
		.map((f) => f.slice(0, -4)),
)

const used = new Map()
for (const file of [
	...jsonFiles(path.join(root, 'src')),
	...jsonFiles(path.join(root, 'lib', 'Settings')),
]) {
	const text = fs.readFileSync(file, 'utf8')
	for (const m of text.matchAll(
		/"[A-Za-z]*[Ii]con[A-Za-z]*"\s*:\s*"([A-Z][A-Za-z0-9]+)"/g,
	)) {
		if (mdiNames.has(m[1]) && !used.has(m[1])) {
			used.set(m[1], path.relative(root, file))
		}
	}
}

describe('icon registry', () => {
	it('finds the icons the manifests name', () => {
		expect(used.size).toBeGreaterThan(100)
		expect(used.has('Receipt')).toBe(true)
	})

	it('imports and exports every icon a manifest or register file names', () => {
		const missing = [...used.entries()]
			.filter(([name]) => !imported.has(name) || !exported.has(name))
			.map(([name, file]) => `${name} (${file})`)
		expect(missing).toEqual([])
	})

	it('exports exactly what it imports', () => {
		expect([...exported].filter((n) => !imported.has(n))).toEqual([])
		expect([...imported].filter((n) => !exported.has(n))).toEqual([])
	})
})
