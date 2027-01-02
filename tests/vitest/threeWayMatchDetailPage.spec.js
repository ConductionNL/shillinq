/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The 3-way match detail page is a declared detail page (shillinq#5021):
 * every function the old exception panel offered is reachable from the
 * manifest, with the same endpoints and the same required reason.
 *
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-005
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/bookkeeping-purchase-order-3way-08-exception-workflow.json'

const ROOT = path.resolve(__dirname, '../..')
const registry = fs.readFileSync(path.join(ROOT, 'src/registry.js'), 'utf8')

const page = fragment.pages.find((entry) => entry.id === 'ThreeWayMatchDetail')
const config = page.config
const action = (id) => config.headerActions.find((entry) => entry.id === id)
const widget = (id) => config.widgets.find((entry) => entry.id === id)

describe('3-way match detail page', () => {
	it('is a detail page on the ThreeWayMatch schema, not a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.route).toBe('/inkoop/3way-matches/:id')
		expect(page.component).toBeUndefined()
		expect(config.register).toBe('shillinq')
		expect(config.schema).toBe('ThreeWayMatch')
		expect(registry).not.toContain('ThreeWayMatchExceptionPanel')
		expect(fs.existsSync(path.join(ROOT, 'src/components/three-way-match/ThreeWayMatchExceptionPanel.vue'))).toBe(false)
	})

	it.each([
		['accept-exception', 'accept', 'resolutionNotes'],
		['dispute-exception', 'dispute', 'disputeReason'],
		['reject-exception', 'reject', 'rejectionReason'],
	])('offers %s as a header action that posts the match with a required reason', (id, verb, field) => {
		const entry = action(id)
		expect(entry.type).toBe('api-call')
		expect(entry.method).toBe('POST')
		expect(entry).not.toHaveProperty('ribbon')
		expect(entry.confirm).toBe(true)
		expect(entry.url).toBe(`/apps/shillinq/api/three-way-match/exceptions/${verb}`)
		expect(entry.payload).toEqual({
			matchId: '@objectId',
			administrationId: '@object.administrationId',
		})
		expect(entry.reason).toMatchObject({ required: true, field })
	})

	it('shows the dispositions only while the match is unresolved', () => {
		for (const entry of config.headerActions) {
			expect(entry.visibleWhen).toEqual({
				all: [
					{ field: 'resolvedAt', op: 'empty' },
					{ field: 'resolutionAction', op: 'empty' },
				],
			})
		}
	})

	it('compares the invoice with its purchase order and its goods receipt', () => {
		const po = widget('invoice-vs-po')
		expect(po.type).toBe('compare')
		expect(po.content.left).toEqual({ register: 'shillinq', schema: 'SupplierInvoice', id: '@object.invoiceId' })
		expect(po.content.right).toEqual({ register: 'shillinq', schema: 'PurchaseOrder', id: '@object.matchedPoIds' })
		expect(po.content.fields.map((field) => field.key)).toEqual(
			expect.arrayContaining(['totalInclVat', 'totalVat']),
		)
		const grn = widget('invoice-vs-grn')
		expect(grn.type).toBe('compare')
		expect(grn.content.right).toEqual({ register: 'shillinq', schema: 'GoodsReceiptNote', id: '@object.matchedGrnIds' })
	})

	it('keeps the divergence and the resolution in the match data', () => {
		const include = widget('match-data').content.include
		for (const key of ['matchStatus', 'divergenceDetails', 'resolutionAction', 'resolvedBy', 'resolvedAt', 'resolutionNotes']) {
			expect(include).toContain(key)
		}
	})

	it('places every widget in the layout', () => {
		const placed = config.layout.map((entry) => entry.widgetId)
		expect(placed.sort()).toEqual(config.widgets.map((entry) => entry.id).sort())
	})
})
