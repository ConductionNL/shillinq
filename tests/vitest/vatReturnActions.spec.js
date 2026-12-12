/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * bookkeeping-vat-btw-filing: the BTW return page's Submit, Reopen, Record
 * confirmation and Finalize. The manifest, the handler map and the routes
 * are held to each other; each action calls the route that runs it and a
 * refusal shows the server's sentence, never its error code. Only HTTP, the
 * toasts, the event bus and the dialog spawner are replaced.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#requirement-a-vat-return-is-filed-through-its-xbrl-instance-req-tdf-001
 */

import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ post: vi.fn() }))
const toast = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
const bus = vi.hoisted(() => ({ emit: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/dialogs', () => toast)
vi.mock('@nextcloud/event-bus', () => bus)
vi.mock('@nextcloud/vue/functions/dialog', () => ({ spawnDialog: vi.fn() }))
vi.mock('../../src/modals/PrepareVatReturnModal.vue', () => ({ default: {} }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))

const actions = await import('../../src/utils/vatReturnActions.js')

const ROOT = path.resolve(__dirname, '../..')
const fragment = JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.d/bookkeeping-vat-btw-filing.json'), 'utf8'))
const routes = fs.readFileSync(path.join(ROOT, 'appinfo/routes.php'), 'utf8')
const actionsJs = fs.readFileSync(path.join(ROOT, 'src/manifestActions.js'), 'utf8')
const detail = fragment.pages.find((p) => p.id === 'VATReturnDetail')
const scope = { item: { id: 'r-1', statusCode: 'draft' } }

beforeEach(() => {
	http.post.mockReset()
	for (const fn of [...Object.values(toast), bus.emit]) {
		fn.mockReset()
	}
})

describe('the BTW return page offers its lifecycle as handlers', () => {
	it('declares no action type the library cannot run', () => {
		expect(detail.config.actions.filter((a) => a.type === 'lifecycle')).toEqual([])
	})

	it.each([
		['submit', 'submitVatReturn', 'draft'],
		['rebase', 'reopenVatReturn', 'submitted'],
		['verify', 'recordVatReturnConfirmation', 'submitted'],
		['file', 'finalizeVatReturn', 'verified'],
	])('%s runs %s and shows on a %s return', (id, handler, status) => {
		const action = detail.config.actions.find((a) => a.id === id)
		expect(action).toMatchObject({ type: 'handler', handler, visibleWhen: { field: 'statusCode', op: 'eq', value: status } })
		expect(actionsJs).toContain('\t' + handler + ',')
		expect(typeof actions[handler]).toBe('function')
	})

	it('posts to routes the app and OpenRegister serve', () => {
		expect(routes).toContain("'url' => '/api/vat-returns/{returnId}/submit', 'verb' => 'POST'")
		expect(routes).toContain("'url' => '/api/vat-returns/{returnId}/rebase', 'verb' => 'POST'")
	})
})

describe('the actions', () => {
	it('submits, says so and refreshes the page', async () => {
		http.post.mockResolvedValue({ data: { data: { statusCode: 'submitted' } } })
		await actions.submitVatReturn(scope)
		expect(http.post).toHaveBeenCalledWith('/index.php/apps/shillinq/api/vat-returns/r-1/submit', undefined)
		expect(toast.showSuccess).toHaveBeenCalledWith('The return is submitted.')
		expect(bus.emit).toHaveBeenCalledWith('cn:page:refresh', {})
	})

	it('names the failing check, not the error code', async () => {
		http.post.mockRejectedValue({ response: { status: 409, data: { error: 'vat-return-checks-failed', message: 'Every VAT line has a box: line 7 has no box.' } } })
		expect(await actions.submitVatReturn(scope)).toBeNull()
		expect(toast.showError).toHaveBeenCalledWith('Every VAT line has a box: line 7 has no box.')
		expect(bus.emit).not.toHaveBeenCalled()
	})

	it('says when SBR filing is not configured', async () => {
		http.post.mockRejectedValue({ response: { status: 503, data: { error: 'sbr-filing-not-configured', message: 'SBR filing is not configured: integriq and its Digipoort connector file with the Belastingdienst and the KvK.' } } })
		await actions.submitVatReturn(scope)
		expect(toast.showError.mock.calls[0][0]).toMatch(/^SBR filing is not configured/)
	})

	it('falls back to words when the server gave only a code', async () => {
		http.post.mockRejectedValue({ response: { status: 500, data: { error: 'boom-code' } } })
		await actions.reopenVatReturn(scope)
		expect(http.post).toHaveBeenCalledWith('/index.php/apps/shillinq/api/vat-returns/r-1/rebase', undefined)
		expect(toast.showError).toHaveBeenCalledWith('Unable to rebase VAT return')
	})

	it('records the confirmation and finalizes through OpenRegister transitions', async () => {
		http.post.mockResolvedValue({ data: {} })
		await actions.recordVatReturnConfirmation(scope)
		await actions.finalizeVatReturn(scope)
		expect(http.post.mock.calls).toEqual([
			['/index.php/apps/openregister/api/objects/r-1/transition', { action: 'verify' }],
			['/index.php/apps/openregister/api/objects/r-1/transition', { action: 'file' }],
		])
		expect(toast.showError).toHaveBeenCalledTimes(0)
	})

	it('does nothing without a return', async () => {
		expect(await actions.submitVatReturn({})).toBeNull()
		expect(http.post).not.toHaveBeenCalled()
	})
})
