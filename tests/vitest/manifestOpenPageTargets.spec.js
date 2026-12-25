/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * An `open-page` action names the page it opens in `target`; nextcloud-vue's
 * action dispatcher reads only that key, so an action that names its page in
 * `route` renders a button that does nothing. Every open-page action, in
 * manifest.json and every fragment, must name an existing page in `target`.
 *
 * @spec exclude manifest integrity test, not tied to one requirement
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const FRAGMENTS = path.join(ROOT, 'src/manifest.d')

const sources = [
	[
		'src/manifest.json',
		JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8')),
	],
	...fs
		.readdirSync(FRAGMENTS)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => [
			`src/manifest.d/${name}`,
			JSON.parse(fs.readFileSync(path.join(FRAGMENTS, name), 'utf8')),
		]),
]

const pageIds = new Set(
	sources.flatMap(([, manifest]) =>
		(manifest.pages ?? []).map((page) => page?.id),
	),
)

/**
 * Collects every object whose type is `open-page`, with the file it sits in.
 *
 * @param {*} node Manifest node to walk.
 * @param {string} file File the node comes from.
 * @param {Array} found Accumulator.
 * @return {Array} The accumulator.
 */
function collectOpenPageActions(node, file, found) {
	if (Array.isArray(node)) {
		node.forEach((child) => collectOpenPageActions(child, file, found))
	} else if (node !== null && typeof node === 'object') {
		if (node.type === 'open-page') {
			found.push([file, node])
		}
		Object.values(node).forEach((child) =>
			collectOpenPageActions(child, file, found),
		)
	}
	return found
}

const actions = sources.flatMap(([file, manifest]) =>
	collectOpenPageActions(manifest, file, []),
)

describe('open-page actions', () => {
	it('name their page in target, never in route alone', () => {
		const wrong = actions
			.filter(([, action]) => typeof action.target !== 'string')
			.map(
				([file, action]) =>
					`${file}: ${action.id ?? action.label} has no target`,
			)

		expect(actions.length).toBeGreaterThan(0)
		expect(wrong).toEqual([])
	})

	it('open a page the manifest declares', () => {
		const missing = actions
			.filter(
				([, action]) =>
					typeof action.target === 'string' && !pageIds.has(action.target),
			)
			.map(
				([file, action]) =>
					`${file}: ${action.id ?? action.label} opens unknown page ${action.target}`,
			)

		expect(missing).toEqual([])
	})
})
