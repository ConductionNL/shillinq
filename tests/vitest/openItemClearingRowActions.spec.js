/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * ledger-open-item-clearing: Clear on a suggested pair and Undo clearing on a
 * group act on the row the object-table widget hands them (the row itself, as
 * CnWidgetObjectTable.runAction appends it), and still on an index scope that
 * carries the row as `item`.
 *
 * @spec openspec/changes/archive/2026-11-24-ledger-open-item-clearing/specs/bookkeeping-general-ledger/spec.md
 */

import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		'/index.php' + url.replace(/\{(\w+)\}/g, (_, key) => params[key]),
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const axiosMock = { post: vi.fn() }
vi.mock('@nextcloud/axios', () => ({ default: axiosMock }))

const ROOT = path.resolve(__dirname, '../..')
const fragment = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'src/manifest.d/ledger-open-item-clearing.json'),
		'utf8',
	),
)

/**
 * Every object-table widget in the fragment, by id.
 *
 * @param {object} node A manifest node.
 * @param {object} found The widgets found so far.
 * @return {object} The widgets by id.
 */
function tables(node, found = {}) {
	if (Array.isArray(node)) {
		node.forEach((child) => tables(child, found))
	} else if (node && typeof node === 'object') {
		if (node.type === 'object-table' && node.id) {
			found[node.id] = node
		}
		Object.values(node).forEach((child) => tables(child, found))
	}
	return found
}

const { actionRow, clearOpenItemSuggestion, undoOpenItemClearing } =
	await import('../../src/utils/openItemClearingActions.js')

describe('open item row actions', () => {
	beforeEach(() => {
		axiosMock.post.mockReset()
		axiosMock.post.mockResolvedValue({ data: {} })
	})

	it('names the handlers on object-table widgets, which pass the row itself', () => {
		const widgets = tables(fragment)
		expect(widgets['open-items-suggestions'].content.actions[0].handler).toBe(
			'clearOpenItemSuggestion',
		)
		expect(widgets['open-items-groups'].content.actions[0].handler).toBe(
			'undoOpenItemClearing',
		)
	})

	it('reads the row itself or a scope holding it as item', () => {
		const row = { id: 'g-1' }
		expect(actionRow(row)).toBe(row)
		expect(actionRow({ item: row })).toBe(row)
		expect(actionRow(null)).toBeNull()
	})

	it('clears the suggested pair the table hands it', async () => {
		expect(
			await clearOpenItemSuggestion({
				reference: 'F-1',
				lineIds: ['l-1', 'l-2'],
			}),
		).toBe(true)
		expect(axiosMock.post).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/v1/open-items/clear',
			{ lineIds: ['l-1', 'l-2'] },
		)
	})

	it('still clears a pair given as an index scope', async () => {
		expect(
			await clearOpenItemSuggestion({ item: { lineIds: ['l-3', 'l-4'] } }),
		).toBe(true)
		expect(axiosMock.post).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/v1/open-items/clear',
			{ lineIds: ['l-3', 'l-4'] },
		)
	})

	it('clears nothing for a row without two lines', async () => {
		expect(await clearOpenItemSuggestion({ lineIds: ['l-1'] })).toBe(false)
		expect(axiosMock.post).not.toHaveBeenCalled()
	})

	it('undoes the group the table hands it', async () => {
		expect(await undoOpenItemClearing({ id: 'g-9', balance: 12.5 })).toBe(true)
		expect(axiosMock.post).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/v1/open-items/groups/g-9/undo',
		)
	})

	it('undoes nothing for a row without an id', async () => {
		expect(await undoOpenItemClearing({})).toBe(false)
		expect(axiosMock.post).not.toHaveBeenCalled()
	})
})
