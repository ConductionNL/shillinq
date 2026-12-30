/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The English and Dutch source catalogues stay in step (setup-wizard-english).
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (locale) => JSON.parse(fs.readFileSync(path.join(ROOT, `l10n/source/${locale}.json`), 'utf8'))

describe('the source catalogues', () => {
	/**
	 * @spec openspec/specs/setup-wizard-english/spec.md#scenario-every-english-key-has-a-dutch-value
	 */
	it('give every English key a non-empty Dutch value', () => {
		const english = read('en').translations
		const dutch = read('nl').translations

		const missing = Object.keys(english).filter((key) => {
			const value = dutch[key]
			return value === undefined || value === null || value === '' || (Array.isArray(value) && value.length === 0)
		})

		expect(Object.keys(english).length).toBeGreaterThan(0)
		expect(missing).toEqual([])
	})
})
