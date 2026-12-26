/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The integration leaves on shillinq's detail pages (integration-leaves-consume):
 * the files widget on the pages whose records hold a document, the talk tab on
 * the curated dossier pages, and the pages this change must leave alone.
 *
 * @spec openspec/changes/archive/2026-11-25-integration-leaves-consume/specs/consume-platform-abstractions/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { bodyWidgets, contentOf, sidebarWidgets } from './helpers/widgetDialect.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const contracts = read('src/manifest.d/contract-lifecycle-management.json')
const page = (source, id) => source.pages.find((p) => p.id === id)

describe('files widget on pages whose records hold a document (REQ-CPA-005)', () => {
	const cases = [
		['BankConnectionDetail', 'BankConnection', 'Imported statements'],
		['ExpenseClaimDetail', 'ExpenseClaimEntry', 'Receipt evidence'],
		['BtwAangifteDetail', 'VatReturn', 'Filed return attachment'],
	]

	it.each(cases)(
		'%s keeps its data and related body and adds the files leaf below it',
		(id, schema, title) => {
			const widgets = bodyWidgets(page(manifest, id))
			// The body is data, related and the files leaf, in that order; a page may
			// place more below them (ExpenseClaimDetail: the accounts per receipt).
			expect(widgets.slice(0, 3).map((w) => w.widgetKey)).toEqual([
				'data',
				'related',
				'integration',
			])
			expect(contentOf(widgets[0])).toEqual({
				register: 'shillinq',
				schema,
				columns: 3,
			})
			const filesCell = widgets[2]
			expect(filesCell.props).toMatchObject({ only: 'files', title })
			expect(filesCell.gridY).toBeGreaterThanOrEqual(
				widgets[1].gridY + widgets[1].gridHeight,
			)
			expect(filesCell.gridWidth).toBe(12)
		},
	)

	it('ReceiptDetail is overlaid by the ReceiptCapture component, so a manifest widget would not render there', () => {
		const overlay = read(
			'src/manifest.d/receipt-extraction-consume.json',
		).pages.find((p) => p.id === 'ReceiptDetail')
		expect(overlay.type).toBe('custom')
		expect(bodyWidgets(page(manifest, 'ReceiptDetail'))).toEqual([])
	})
})

describe('talk tab on curated dossier pages (REQ-CPA-008)', () => {
	it.each([
		['ExpenseClaimDetail', manifest],
		['ContractDetail', contracts],
	])('%s lists talk in its curated tabs, before the audit trail', (id, source) => {
		const widgets = sidebarWidgets(page(source, id))
		const ids = [...new Set(widgets.map((w) => w.tabGroup))]
		expect(ids).toContain('talk')
		expect(ids.indexOf('talk')).toBe(ids.indexOf('audit') - 1)
		const talk = sidebarWidgets(page(source, id), 'talk')
		expect(talk.map((w) => [w.widgetKey, w.props.integrationId])).toEqual([
			['integration', 'talk'],
		])
	})

	it('ARInvoiceDetail curates no tabs, so it gets talk from the registry and is not given a list', () => {
		expect(
			page(manifest, 'ARInvoiceDetail').config.sidebarProps?.tabs,
		).toBeUndefined()
	})
})

/**
 * Every integration leaf a config names, wherever in the config it sits.
 *
 * @param {unknown} node A config node.
 * @param {string[]} found The leaf ids so far.
 * @return {string[]} The leaf ids.
 */
function leaves(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => leaves(child, found))
	} else if (node && typeof node === 'object') {
		const integrationId = node.integrationId ?? node.props?.integrationId
		if (
			(node.type === 'integration' || node.widgetKey === 'integration')
			&& typeof integrationId === 'string'
		) {
			found.push(integrationId)
		}
		Object.values(node).forEach((child) => leaves(child, found))
	}
	return found
}

// @spec openspec/changes/archive/2026-11-25-integration-leaves-consume/tasks.md
describe('a detail page without curated tabs is left as it was (diff-check)', () => {
	it('gives ARInvoiceDetail, which curates no tabs, no talk tab and no tab list of its own', () => {
		const detail = page(manifest, 'ARInvoiceDetail')
		expect(detail.config.sidebarProps?.tabs).toBeUndefined()
		expect(sidebarWidgets(detail).map((w) => w.tabGroup)).not.toContain('talk')
		expect(leaves(detail)).not.toContain('talk')
	})

	it('adds talk only to the two curated pages, nowhere else in the manifests', () => {
		const sources = [
			manifest,
			...fs
				.readdirSync(path.join(ROOT, 'src/manifest.d'))
				.filter((file) => file.endsWith('.json'))
				.map((file) => read(path.join('src/manifest.d', file))),
		]
		const withTalk = sources
			.flatMap((source) =>
				(source.pages || []).filter((candidate) =>
					sidebarWidgets(candidate, 'talk').length > 0,
				),
			)
			.map((candidate) => candidate.id)
		expect(withTalk.sort()).toEqual(['ContractDetail', 'ExpenseClaimDetail'])
	})
})
