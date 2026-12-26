/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * A data widget's `include` and an index page's `columns` name fields of the
 * page's schema. A name the schema does not have (a field renamed in the
 * register, e.g. alertVooralarm -> alertPreAlert) renders an empty cell, with
 * no error and every other gate green. This test resolves every such name
 * against the register: a schema property (or a dotted path into one), a
 * computed field the schema declares under x-openregister-calculations,
 * lifecycleState on a schema with a lifecycle, or object metadata.
 *
 * pageFieldsPending.json lists the names that did not resolve when this test
 * was written, per page, to be fixed or explained by hand. It is
 * self-retiring: a fixed name must leave the list, and a new unresolved name
 * fails at once.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { bodyWidgets, contentOf } from './helpers/widgetDialect.js'
import PENDING from './pageFieldsPending.json'

const ROOT = path.resolve(__dirname, '../..')

/**
 * Parse one JSON file of the repository.
 *
 * @param {string} file Path relative to the repository root.
 * @return {object} The parsed JSON.
 */
function read(file) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
}

/**
 * The register's schemas, keyed by name: the names a page may show.
 *
 * @return {Map<string, {fields: Set<string>, lifecycle: boolean}>} Schemas.
 */
function loadSchemas() {
	const files = [
		'lib/Settings/shillinq_register.json',
		...fs
			.readdirSync(path.join(ROOT, 'lib/Settings/register.d'))
			.filter((file) => file.endsWith('.json'))
			.map((file) => `lib/Settings/register.d/${file}`),
	]
	const schemas = new Map()
	for (const file of files) {
		const declared = read(file).components?.schemas || {}
		for (const [name, schema] of Object.entries(declared)) {
			const entry = schemas.get(name) || {
				fields: new Set(),
				lifecycle: false,
			}
			Object.keys(schema.properties || {}).forEach((key) =>
				entry.fields.add(key),
			)
			Object.keys(schema['x-openregister-calculations'] || {}).forEach((key) =>
				entry.fields.add(key.split('.')[0]),
			)
			entry.lifecycle =
				entry.lifecycle || Boolean(schema['x-openregister-lifecycle'])
			schemas.set(name, entry)
		}
	}
	return schemas
}

const METADATA = new Set(['id', 'uuid', 'created', 'updated'])

/**
 * Whether a field name resolves on a schema.
 *
 * @param {string} name The field name a page uses.
 * @param {{fields: Set<string>, lifecycle: boolean}} schema The page's schema.
 * @return {boolean} true when the schema has it.
 */
function resolves(name, schema) {
	if (typeof name !== 'string' || name === '') {
		return true
	}
	if (/^[@_]/.test(name) || name.startsWith('self.') || METADATA.has(name)) {
		return true
	}
	if (name === 'lifecycleState' && schema.lifecycle) {
		return true
	}
	return schema.fields.has(name.split('.')[0])
}

/**
 * The page's own field names: its data widgets' includes (a widget that
 * names its own schema is skipped) and its columns.
 *
 * @param {object} page A manifest page.
 * @return {Array<string>} The field names.
 */
function pageFields(page) {
	const included = bodyWidgets(page)
		.filter((widget) => widget.widgetKey === 'data' && !contentOf(widget).schema)
		.flatMap((widget) => contentOf(widget).include || [])
	const columns = (page.config.columns || []).map((column) =>
		typeof column === 'string' ? column : column?.key,
	)
	return [...new Set([...included, ...columns])]
}

const schemas = loadSchemas()
const fragmentPages = fs
	.readdirSync(path.join(ROOT, 'src/manifest.d'))
	.filter((file) => file.endsWith('.json'))
	.flatMap((file) => read(`src/manifest.d/${file}`).pages || [])
const overlaid = new Set(fragmentPages.map((page) => page.id))
const pages = [
	...read('src/manifest.json').pages.filter((page) => !overlaid.has(page.id)),
	...fragmentPages,
].filter((page) => schemas.has(page.config?.schema))

/**
 * Every unresolved field name, as `<pageId>: <field>`.
 *
 * @return {Array<string>} The unresolved names.
 */
function unresolved() {
	return pages.flatMap((page) => {
		const schema = schemas.get(page.config.schema)
		return pageFields(page)
			.filter((name) => !resolves(name, schema))
			.map((name) => `${page.id}: ${name}`)
	})
}

const pending = new Set(
	Object.entries(PENDING.pages).flatMap(([id, names]) =>
		names.map((name) => `${id}: ${name}`),
	),
)

describe('page fields exist on the schema', () => {
	it('reads the register and the pages', () => {
		expect(schemas.size).toBeGreaterThan(100)
		expect(pages.length).toBeGreaterThan(300)
	})

	it('names no field the schema lacks outside the pending list', () => {
		expect(unresolved().filter((entry) => !pending.has(entry))).toEqual([])
	})

	it('keeps no pending entry that resolves now', () => {
		const now = new Set(unresolved())
		expect([...pending].filter((entry) => !now.has(entry))).toEqual([])
	})

	it('resolves a renamed field under its new name only', () => {
		const schema = schemas.get('CashflowBufferPolicy')
		expect(resolves('alertPreAlert', schema)).toBe(true)
		expect(resolves('alertVooralarm', schema)).toBe(false)
	})
})
