/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2027 Conduction B.V.
 *
 * Supplier facts from Dossiq (shillinq#5526): the facts of Dossiq's supplier
 * fragments are declared on Shillinq's schemas, merged into the one
 * SupplierQualification per supplier, and the qualification lifecycle the
 * purchase-order guard reads is left as procurement-governance declares it.
 *
 * @spec openspec/changes/contract-management-from-dossiq/supplier-facts-mapping.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const FRAGMENT_DIR = path.join(ROOT, 'lib/Settings/register.d')

/**
 * Every register file in merge order, parsed: the main register, then the fragments by name.
 *
 * @return {Array<{file: string, doc: object}>} The parsed files.
 */
function registerFiles() {
	const files = [path.join(ROOT, 'lib/Settings/shillinq_register.json')]
	for (const name of fs.readdirSync(FRAGMENT_DIR).sort()) {
		if (name.endsWith('.json')) files.push(path.join(FRAGMENT_DIR, name))
	}
	return files.map((file) => ({ file, doc: JSON.parse(fs.readFileSync(file, 'utf8')) }))
}

/**
 * The definitions of one schema across every register file.
 *
 * @param {string} slug The schema key.
 * @return {Array<{file: string, def: object}>} The definitions, in merge order.
 */
function definitionsOf(slug) {
	return registerFiles()
		.map(({ file, doc }) => ({ file, def: doc.components?.schemas?.[slug] }))
		.filter(({ def }) => def !== undefined)
}

/**
 * The property names a schema ends up with once every file is merged.
 *
 * @param {string} slug The schema key.
 * @return {Set<string>} The property names.
 */
function mergedProperties(slug) {
	return new Set(definitionsOf(slug).flatMap(({ def }) => Object.keys(def.properties ?? {})))
}

describe('supplier facts from Dossiq', () => {
	it('puts the contract term on Contract', () => {
		const props = mergedProperties('Contract')
		expect(props.has('termMonths')).toBe(true)
		expect(props.has('termReason')).toBe(true)
		expect(props.has('status')).toBe(true)
	})

	it('merges the questionnaire answers and the standing into the one SupplierQualification', () => {
		const props = mergedProperties('SupplierQualification')
		for (const name of ['questionnaire', 'responses', 'summary', 'validUntil', 'qualificationLevel']) {
			expect(props.has(name), name).toBe(true)
		}
		// No second supplier record beside it.
		expect(definitionsOf('Supplier')).toEqual([])
		expect(definitionsOf('ProcurementSupplierQualification')).toEqual([])
	})

	it('leaves the qualification lifecycle and its required fields as procurement-governance declares them', () => {
		const full = definitionsOf('SupplierQualification').filter(({ def }) => def.type !== undefined || def.required !== undefined)
		expect(full.map(({ file }) => path.basename(file))).toEqual(['procurement-governance.json'])
		const { def } = full[0]
		expect(def.required).toEqual(['supplierId', 'supplierName', 'statusCode', 'administrationId'])
		expect(def['x-openregister-lifecycle'].field).toBe('statusCode')
		const added = definitionsOf('SupplierQualification').find(({ file }) => file.endsWith('supplier-facts-from-dossiq.json')).def
		expect(Object.keys(added).sort()).toEqual(['properties', 'x-openregister-calculations'])
		expect(added.properties.statusCode).toBeUndefined()
	})

	it('derives the qualification standing from validUntil instead of storing it', () => {
		const added = definitionsOf('SupplierQualification').find(({ file }) => file.endsWith('supplier-facts-from-dossiq.json')).def
		const standing = added['x-openregister-calculations'].qualificationStanding
		expect(standing.dependsOn).toEqual(['validUntil'])
		const literals = JSON.stringify(standing.expression).match(/"lit":"[a-z]+"/g)
		expect(literals).toEqual(['"lit":"expired"', '"lit":"expiring"', '"lit":"valid"'])
		expect(added.properties.qualificationStanding).toBeUndefined()
	})

	it('declares SupplierDelivery and QualificationQuestionnaire with an audit trail, in the register', () => {
		const declared = JSON.parse(fs.readFileSync(path.join(FRAGMENT_DIR, '000-register-declaration.json'), 'utf8'))
			.components.registers.shillinq.schemas
		for (const slug of ['SupplierDelivery', 'QualificationQuestionnaire']) {
			const defs = definitionsOf(slug)
			expect(defs).toHaveLength(1)
			expect(defs[0].def['x-openregister-audit-trail'].enabled).toBe(true)
			expect(declared).toContain(slug)
		}
		const delivery = definitionsOf('SupplierDelivery')[0].def
		expect(delivery.required).toEqual(['supplierId', 'reference', 'dueAt'])
		expect(delivery.properties.contract.$ref).toBe('Contract')
		expect(definitionsOf('SupplierQualification').find(({ file }) => file.endsWith('supplier-facts-from-dossiq.json')).def.properties.questionnaire.$ref)
			.toBe('QualificationQuestionnaire')
	})

	it('gives every added property an English title and a description', () => {
		const fragment = JSON.parse(fs.readFileSync(path.join(FRAGMENT_DIR, 'supplier-facts-from-dossiq.json'), 'utf8'))
		for (const [slug, def] of Object.entries(fragment.components.schemas)) {
			for (const [name, prop] of Object.entries(def.properties)) {
				expect(prop.title, `${slug}.${name}`).toBeTruthy()
				expect(prop.description, `${slug}.${name}`).toBeTruthy()
			}
		}
	})
})
