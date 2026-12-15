// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// @spec PERF-HANDOFF.md (shillinq: the server catalogue holds only what PHP translates)
//
// l10n/<lang>.json is what Nextcloud's PHP side decodes whole; it is generated
// from l10n/source/<lang>.json and holds only the keys the server tree can
// translate, without the entries equal to their key.

import fs from 'fs'
import os from 'os'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const {
	jsonFilesAt,
	scan,
	schemaTitleLiterals,
	siteProblems,
} = require('../../scripts/backend-l10n-keys.js')
const { backendEntries, isIdentity } = require('../../scripts/build-l10n-js.js')

function read(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
		.translations
}

describe('the server catalogue', () => {
	it('keeps a backend key with a translation and drops the rest', () => {
		const source = {
			Cases: 'Zaken',
			Save: 'Opslaan',
			Same: 'Same',
			'_a x_::_a xs_': ['a x', 'a xs'],
		}
		expect(
			backendEntries(source, new Set(['Cases', 'Same', '_a x_::_a xs_'])),
		).toEqual({ Cases: 'Zaken' })
	})

	it('treats a plural whose forms are its own key as untranslated', () => {
		expect(isIdentity('_%n case_::_%n cases_', ['%n case', '%n cases'])).toBe(
			true,
		)
		expect(isIdentity('_%n case_::_%n cases_', ['%n zaak', '%n zaken'])).toBe(
			false,
		)
		expect(isIdentity('Case', 'Case')).toBe(true)
		expect(isIdentity('Case', 'Zaak')).toBe(false)
	})

	it('carries every backend key that has a Dutch value, as the source has it', () => {
		const source = read('l10n', 'source', 'nl.json')
		const server = read('l10n', 'nl.json')
		const keys = scan(ROOT).keys
		const translated = keys.filter(
			(key) => key in source && !isIdentity(key, source[key]),
		)
		expect(translated.length).toBeGreaterThan(300)
		for (const key of translated) {
			expect(server[key]).toEqual(source[key])
		}
		expect(Object.keys(server).length).toBe(translated.length)
	})

	it('leaves a frontend-only string to the browser catalogue', () => {
		const keys = new Set(scan(ROOT).keys)
		const source = read('l10n', 'source', 'nl.json')
		const frontendOnly = Object.keys(source).find(
			(key) => !keys.has(key) && source[key] !== key,
		)
		expect(frontendOnly).toBeDefined()
		expect(read('l10n', 'nl.json')[frontendOnly]).toBeUndefined()
		expect(fs.readFileSync(path.join(ROOT, 'l10n', 'nl.js'), 'utf8')).toContain(
			JSON.stringify(frontendOnly),
		)
	})

	it('is a fraction of the source for English', () => {
		const size = (...parts) => fs.statSync(path.join(ROOT, ...parts)).size
		expect(size('l10n', 'en.json')).toBeLessThan(
			size('l10n', 'source', 'en.json') / 100,
		)
	})
})

describe('JSON a declared site reads', () => {
	const scratch = () => {
		const root = fs.mkdtempSync(path.join(os.tmpdir(), 'shq-l10n-'))
		fs.mkdirSync(path.join(root, 'register.d'))
		fs.writeFileSync(
			path.join(root, 'base.json'),
			JSON.stringify({
				components: {
					schemas: {
						supplierInvoice: {
							slug: 'supplier-invoice',
							title: 'Supplier invoice',
							description: 'Not a title',
							properties: {
								costCenter: {
									title: 'Cost Center',
									description: 'Nor this',
								},
								memo: {},
							},
						},
					},
				},
			}),
		)
		fs.writeFileSync(
			path.join(root, 'register.d', 'a.json'),
			JSON.stringify({
				components: {
					schemas: {
						supplierInvoice: {
							properties: { project: { title: 'Project' } },
						},
					},
				},
			}),
		)
		return root
	}

	it('schemaTitles reads schema and property names, slugs and titles, and nothing else', () => {
		const root = scratch()
		const files = [
			...jsonFilesAt(root, 'base.json'),
			...jsonFilesAt(root, 'register.d'),
		]
		expect(files).toEqual(['base.json', path.join('register.d', 'a.json')])
		expect([...schemaTitleLiterals(root, files)].sort()).toEqual([
			'Cost Center',
			'Project',
			'Supplier invoice',
			'costCenter',
			'memo',
			'project',
			'supplier-invoice',
			'supplierInvoice',
		])
	})

	it('refuses a site naming a JSON file or folder that is not there', () => {
		const root = scratch()
		const found = [{ site: 'x.php::f::$a', line: 1 }]
		expect(
			siteProblems(
				found,
				{ 'x.php::f::$a': { source: 'tree', schemaTitles: ['register.d'] } },
				root,
			),
		).toEqual([])
		expect(
			siteProblems(
				found,
				{ 'x.php::f::$a': { source: 'tree', json: ['gone.json'] } },
				root,
			),
		).toEqual([
			'site names a json file or folder that does not exist: x.php::f::$a',
		])
	})

	it("keeps the titles an administration's field requirement shows on the server", () => {
		const keys = new Set(scan(ROOT).keys)
		const source = read('l10n', 'source', 'en.json')
		const titles = [
			...schemaTitleLiterals(ROOT, [
				...jsonFilesAt(ROOT, 'lib/Settings/shillinq_register.json'),
				...jsonFilesAt(ROOT, 'lib/Settings/register.d'),
			]),
		].filter((title) => title in source)
		expect(titles.length).toBeGreaterThan(100)
		expect(titles.filter((title) => !keys.has(title))).toEqual([])
	})
})
