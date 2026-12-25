/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Unit tests for tests/check-manifest-budget.js: the budget counts the
 * manifest JSON src/main.js bundles into `main` (manifest.json plus the slim
 * shell), never the lazy manifest.d/ fragments. Whether the repository fits
 * the budget is the CLI check's job (npm run check:manifest-budget), not a
 * unit test's.
 *
 * @spec openspec/specs/manifest-boot-performance/spec.md#req-mbp-001
 */

import fs from 'fs'
import os from 'os'
import path from 'path'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
const { generateShellDocument } = require('../../scripts/generate-manifest-shell.js')
const { measureBootPayload } = require('../check-manifest-budget.js')

let tmp

/**
 * Write one fragment whose page carries a large config, the part that
 * stays in the fragment's lazy chunk.
 *
 * @param {string} name Fragment file name.
 * @param {number} configBytes Size of the config padding.
 * @return {void}
 */
function writeFragment(name, configBytes) {
	const fragment = {
		pages: [
			{
				id: name,
				route: '/' + name,
				type: 'index',
				title: name,
				config: { note: 'x'.repeat(configBytes) },
			},
		],
	}
	fs.writeFileSync(
		path.join(tmp, 'manifest.d', name + '.json'),
		JSON.stringify(fragment),
	)
}

beforeEach(() => {
	tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'manifest-budget-'))
	fs.mkdirSync(path.join(tmp, 'manifest.d'))
	fs.writeFileSync(path.join(tmp, 'manifest.json'), JSON.stringify({ pages: [] }))
})

afterEach(() => {
	fs.rmSync(tmp, { recursive: true, force: true })
})

describe('measureBootPayload', () => {
	it('counts manifest.json plus the shell exactly as the generator writes it', () => {
		writeFragment('alpha', 10)
		const measured = measureBootPayload(
			path.join(tmp, 'manifest.json'),
			path.join(tmp, 'manifest.d'),
		)
		const shell =
			JSON.stringify(
				generateShellDocument(path.join(tmp, 'manifest.d')),
				null,
				'\t',
			) + '\n'

		expect(measured.manifestBytes).toBe(
			fs.statSync(path.join(tmp, 'manifest.json')).size,
		)
		expect(measured.shellBytes).toBe(Buffer.byteLength(shell, 'utf8'))
		expect(measured.total).toBe(measured.manifestBytes + measured.shellBytes)
	})

	it('does not grow when only a fragment config (a lazy chunk) grows', () => {
		writeFragment('alpha', 10)
		const before = measureBootPayload(
			path.join(tmp, 'manifest.json'),
			path.join(tmp, 'manifest.d'),
		)
		writeFragment('alpha', 50000)
		const after = measureBootPayload(
			path.join(tmp, 'manifest.json'),
			path.join(tmp, 'manifest.d'),
		)

		expect(after.total).toBe(before.total)
	})

	it('grows when a fragment adds a page, which the shell carries into main', () => {
		writeFragment('alpha', 10)
		const before = measureBootPayload(
			path.join(tmp, 'manifest.json'),
			path.join(tmp, 'manifest.d'),
		)
		writeFragment('beta', 10)
		const after = measureBootPayload(
			path.join(tmp, 'manifest.json'),
			path.join(tmp, 'manifest.d'),
		)

		expect(after.shellBytes).toBeGreaterThan(before.shellBytes)
	})

	it('throws when manifest.json is missing, so the CLI fails closed', () => {
		expect(() =>
			measureBootPayload(
				path.join(tmp, 'absent.json'),
				path.join(tmp, 'manifest.d'),
			),
		).toThrow()
	})
})
