/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The nav-reachability check is wired the way the spec says: an npm script
 * that runs the check, and a leg of the frontend checks in CI, so a PR that
 * orphans a page fails.
 *
 * @spec openspec/specs/nav-reachability/spec.md#requirement-req-navr-006
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')

describe('nav-reachability — wiring (REQ-NAVR-006)', () => {
	it('npm run check:nav-reachability runs the validator script', () => {
		const pkg = JSON.parse(readFileSync(resolve(root, 'package.json'), 'utf8'))

		expect(pkg.scripts['check:nav-reachability']).toBe(
			'node tests/validate-nav-reachability.js',
		)
	})

	it('CI runs it as one of the frontend checks, beside the manifest checks', () => {
		const workflow = readFileSync(resolve(root, '.github/workflows/ci.yml'), 'utf8')
		const line = workflow.split('\n').find((l) => l.includes('frontend-checks:'))
		const legs = JSON.parse(line.slice(line.indexOf('[')).trim().replace(/'$/, ''))

		expect(legs).toContain('check:nav-reachability')
		expect(legs).toContain('check:manifest')
	})
})
