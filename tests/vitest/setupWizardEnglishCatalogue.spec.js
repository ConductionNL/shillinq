/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The catalogue side of setup-wizard-english: every wizard step's source text
 * is English, the Dutch reader still gets its Dutch value from the nl source
 * catalogue, and the English catalogue never rewrites a source string.
 *
 * @spec openspec/specs/setup-wizard-english/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const root = path.resolve(__dirname, '../..')
const readJson = (file) => JSON.parse(fs.readFileSync(path.join(root, file), 'utf8'))

const steps = readJson('src/manifest.json').setup.steps
const nl = readJson('l10n/source/nl.json').translations
const en = readJson('l10n/source/en.json').translations

// Legal-entity names and acronyms stay as the jurisdiction spells them.
const KEPT_AS_WRITTEN = new Set(['ZZP', 'MKB', 'VZW', 'Eenmanszaak', 'GmbH', 'Verein', 'Einzelunternehmen', 'BV', 'BBV'])

const sourceTexts = []
for (const step of steps) {
	sourceTexts.push(step.title, step.body)
	for (const option of step.options ?? []) {
		sourceTexts.push(option.label)
	}
	for (const options of Object.values(step.optionsByParent ?? {})) {
		for (const option of options) {
			sourceTexts.push(option.label)
		}
	}
}
const texts = [...new Set(sourceTexts.filter((text) => typeof text === 'string' && text !== ''))]

describe('setup-wizard-english catalogue', () => {
	it('keeps the Dutch reader on a Dutch value for every wizard text', () => {
		expect(texts.length).toBeGreaterThan(20)
		const missing = texts.filter((text) => typeof nl[text] !== 'string' || nl[text] === '')
		expect(missing).toEqual([])

		const untranslated = texts.filter((text) => nl[text] === text && !KEPT_AS_WRITTEN.has(text))
		expect(untranslated).toEqual([])
	})

	it('maps no wizard text to a different English value', () => {
		const rewritten = texts.filter((text) => text in en && en[text] !== text)
		expect(rewritten).toEqual([])
	})

	it('leaves the two source catalogues without an English key missing from nl', () => {
		const onlyEnglish = Object.keys(en).filter((key) => !(key in nl))
		expect(onlyEnglish).toEqual([])
	})
})
