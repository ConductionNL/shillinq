// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
//
// The two Contract pages carry materially different column sets, so the
// restructured manifest keeps both and gives them titles that differ.
//
// @spec openspec/specs/nav-clusters/spec.md#scenario-a-keep-verdict-pair-is-not-merged

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

/**
 * Every page of the base manifest and of its fragments.
 *
 * @return {Array<object>} The pages.
 */
function allPages() {
	const manifests = [JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'))]
	const dir = path.join(ROOT, 'src/manifest.d')
	for (const name of fs.readdirSync(dir).filter((file) => file.endsWith('.json')).sort()) {
		manifests.push(JSON.parse(fs.readFileSync(path.join(dir, name), 'utf8')))
	}

	return manifests.flatMap((manifest) => manifest.pages || [])
}

describe('a KEEP-verdict pair is not merged', () => {
	const pages = allPages()
	const contracts = pages.find((page) => page.id === 'Contracts')
	const revenue = pages.find((page) => page.id === 'RevenueContracts')

	it('keeps Contracts and RevenueContracts as separate registered pages', () => {
		expect(contracts).toBeDefined()
		expect(revenue).toBeDefined()
		expect(contracts.route).not.toBe(revenue.route)
	})

	it('gives RevenueContracts a title that does not collide with Contracts', () => {
		expect(contracts.title).not.toBe(revenue.title)
		const titles = pages.map((page) => page.title)
		expect(titles.filter((title) => title === revenue.title)).toHaveLength(1)
	})
})
