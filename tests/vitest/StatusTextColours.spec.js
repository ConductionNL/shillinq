/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Text in a status colour uses the status's text variable.
 *
 * Nextcloud's `--color-error`, `--color-warning` and `--color-success` are
 * background colours; as a text colour they fail WCAG AA contrast on the light
 * theme. Text uses `--color-error-text`, `--color-warning-text` and
 * `--color-success-text` instead.
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = join(__dirname, '..', '..')
const SRC = join(ROOT, 'src')

/** A `color:` declaration (not background-color or border-color) in a status background colour. */
const BACKGROUND_AS_TEXT = /(^|[^-\w])color:\s*var\(--color-(error|warning|success)\s*[,)]/

/**
 * Every style-bearing file under a directory.
 *
 * @param {string} dir The directory.
 * @return {string[]} The paths of its .vue, .css and .scss files.
 */
function styleFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return styleFiles(path)
		}
		return /\.(vue|css|scss)$/.test(name) ? [path] : []
	})
}

/**
 * The places in a text where a status background colour is used as a text colour.
 *
 * @param {string} text The file's text.
 * @param {string} name The name to report the places under.
 * @return {string[]} One `name:line` per place.
 */
function offences(text, name) {
	return text.split('\n').flatMap((line, index) => (BACKGROUND_AS_TEXT.test(line) ? [`${name}:${index + 1}`] : []))
}

describe('status text colours', () => {
	it('finds a status background colour used as text, and leaves the text variables and other properties alone', () => {
		const sample = [
			'.a { color: var(--color-error); }',
			'.b { color: var(--color-warning, #c93); }',
			'.c { color: var(--color-error-text); }',
			'.d { background-color: var(--color-error); }',
			'.e { border-color: var(--color-success); }',
			'.f { color: var(--color-success-text, #2d7d46); }',
		].join('\n')

		expect(offences(sample, 'sample')).toEqual(['sample:1', 'sample:2'])
	})

	it('uses only the text variables for text in a status colour, in every style under src/', () => {
		const found = styleFiles(SRC).flatMap((path) => offences(readFileSync(path, 'utf8'), relative(ROOT, path)))

		expect(found).toEqual([])
	})
})
