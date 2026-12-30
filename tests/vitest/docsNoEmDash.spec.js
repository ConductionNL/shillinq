/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Every markdown page under docs/ is free of the em-dash character, the same
 * search the docs spec scenario names, so a page that brings one back fails
 * here instead of in review.
 *
 * @spec openspec/specs/docs/spec.md#scenario-em-dash-search-returns-zero-hits
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const DOCS = resolve(__dirname, '../../docs')
const EM_DASH = String.fromCharCode(0x2014)

/**
 * The markdown files under a directory, skipping node_modules.
 *
 * @param {string} dir The directory to walk.
 * @return {string[]} The markdown file paths.
 */
function markdownFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		if (name === 'node_modules') {
			return []
		}
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return markdownFiles(path)
		}
		return path.endsWith('.md') ? [path] : []
	})
}

describe('docs prose', () => {
	it('contains no em-dash in any markdown page', () => {
		const offenders = markdownFiles(DOCS).flatMap((file) =>
			readFileSync(file, 'utf8')
				.split('\n')
				.flatMap((line, index) =>
					line.includes(EM_DASH) ? [`${file}:${index + 1}`] : [],
				),
		)

		expect(offenders).toEqual([])
	})

	it('finds the markdown pages it checks', () => {
		expect(markdownFiles(DOCS).length).toBeGreaterThan(50)
	})
})
