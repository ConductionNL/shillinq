/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Runs the nav-reachability script itself: it resolves the library's
 * buildManifest and passes on this repository, and it fails closed, naming
 * the missing dependency, when the library cannot be found.
 *
 * @spec openspec/specs/nav-reachability/spec.md
 */

import { spawnSync } from 'node:child_process'
import { copyFileSync, mkdirSync, mkdtempSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const script = join(root, 'tests', 'validate-nav-reachability.js')

describe('nav-reachability — the script run', () => {
	it('resolves the library buildManifest and passes on this repository', () => {
		const run = spawnSync(process.execPath, [script], { cwd: root, encoding: 'utf8' })

		expect(run.stdout).toContain('buildManifest pipeline:')
		expect(run.stdout).toContain('PASS: 0 new orphans')
		expect(run.status).toBe(0)
	}, 60000)

	it('fails closed and names the missing dependency when the library is absent', () => {
		const fake = mkdtempSync(join(tmpdir(), 'navr-'))
		try {
			mkdirSync(join(fake, 'repo', 'tests'), { recursive: true })
			copyFileSync(script, join(fake, 'repo', 'tests', 'validate-nav-reachability.js'))
			const run = spawnSync(process.execPath, [join(fake, 'repo', 'tests', 'validate-nav-reachability.js')], {
				cwd: join(fake, 'repo'),
				encoding: 'utf8',
			})

			expect(run.status).toBe(1)
			expect(run.stderr).toContain('could not resolve the real @conduction/nextcloud-vue')
			expect(run.stderr).toContain('refuses to fall back')
		} finally {
			rmSync(fake, { recursive: true, force: true })
		}
	})
})
