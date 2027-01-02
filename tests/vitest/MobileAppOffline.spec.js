/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Shillinq Mobile: a receipt needs its photo, amount, date and category; work
 * done offline is queued, sent once, and sent again only when it failed; an
 * invoice is issued only online and only from a synced draft. The real queue
 * and payload builders run; only HTTP and the Nextcloud helpers are replaced.
 *
 * @spec openspec/specs/shillinq-mobile/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'ann' }) }))
vi.mock('@nextcloud/axios', () => ({ default: {} }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => '/index.php' + url,
	generateRemoteUrl: (url) => '/remote.php/' + url,
}))

const {
	buildReceiptPayload,
	canIssue,
	issueInvoice,
	mobileQueue,
	receiptComplete,
	resetMobileQueue,
} = await import('../../src/views/mobile/mobileApp.js')
const {
	QUEUE_KINDS,
	QUEUE_STATES,
	enqueue,
	listQueue,
	memoryQueueStore,
	syncQueue,
} = await import('../../src/composables/useOfflineQueue.js')

const photo = { type: 'image/jpeg' }
const form = { amount: '24.20', receiptDate: '2026-12-29', category: 'meals' }

describe('a receipt at the till (REQ-PMP-002)', () => {
	it('is complete with a photo, an amount, a date and a known category', () => {
		expect(receiptComplete(form, photo)).toBe(true)
		expect(receiptComplete(form, null)).toBe(false)
		expect(receiptComplete({ ...form, amount: '' }, photo)).toBe(false)
		expect(receiptComplete({ ...form, receiptDate: '29-12-2026' }, photo)).toBe(false)
		expect(receiptComplete({ ...form, category: 'yacht' }, photo)).toBe(false)
	})

	it('becomes a receipt record of EUR 24.20 with a dated number', () => {
		expect(buildReceiptPayload({ ...form, description: ' lunch ' }, 'ab12')).toEqual({
			receiptNumber: 'REC-M-20261229-ab12',
			amount: 24.2,
			currency: 'EUR',
			amountInBaseCurrency: 24.2,
			receiptDate: '2026-12-29',
			category: 'meals',
			description: 'lunch',
		})
	})
})

describe('work done offline is queued and synced once (REQ-PMP-003)', () => {
	it('keeps both items queued, then syncs each once and not again', async () => {
		const store = memoryQueueStore()
		await enqueue(store, { kind: QUEUE_KINDS.RECEIPT, payload: buildReceiptPayload(form, 'a') })
		await enqueue(store, { kind: QUEUE_KINDS.INVOICE_DRAFT, payload: { customerId: 'c1' } })
		expect((await listQueue(store)).map((i) => i.state)).toEqual([
			QUEUE_STATES.QUEUED,
			QUEUE_STATES.QUEUED,
		])

		const send = vi.fn(async (item) => ({ id: `rec-${item.kind}` }))
		const transport = { send, uploadImage: vi.fn() }
		expect(await syncQueue(store, transport)).toEqual({ synced: 2, failed: 0 })
		expect((await listQueue(store)).map((i) => i.state)).toEqual([
			QUEUE_STATES.SYNCED,
			QUEUE_STATES.SYNCED,
		])

		expect(await syncQueue(store, transport)).toEqual({ synced: 0, failed: 0 })
		expect(send).toHaveBeenCalledTimes(2)
	})

	it('marks a failed item and retries it on the next sync', async () => {
		const store = memoryQueueStore()
		await enqueue(store, { kind: QUEUE_KINDS.RECEIPT, payload: {} })
		const send = vi
			.fn()
			.mockRejectedValueOnce(new Error('no signal'))
			.mockResolvedValueOnce({ id: 'rec-1' })
		const transport = { send, uploadImage: vi.fn() }

		expect(await syncQueue(store, transport)).toEqual({ synced: 0, failed: 1 })
		const [failed] = await listQueue(store)
		expect(failed.state).toBe(QUEUE_STATES.FAILED)
		expect(failed.error).toBe('no signal')

		expect(await syncQueue(store, transport)).toEqual({ synced: 1, failed: 0 })
		expect((await listQueue(store))[0]).toMatchObject({
			state: QUEUE_STATES.SYNCED,
			recordId: 'rec-1',
		})
	})

	it('keeps the queue in memory, online only, when IndexedDB cannot open', async () => {
		resetMobileQueue()
		const queue = await mobileQueue({ open: async () => { throw new Error('blocked') } })
		expect(queue.persistent).toBe(false)
		resetMobileQueue()
	})
})

describe('an invoice is issued from the phone only online (REQ-PMP-004)', () => {
	const synced = {
		kind: QUEUE_KINDS.INVOICE_DRAFT,
		state: QUEUE_STATES.SYNCED,
		recordId: 'inv-1',
	}

	it('offers Issue for a synced draft with a connection only', () => {
		expect(canIssue(synced, true)).toBe(true)
		expect(canIssue(synced, false)).toBe(false)
		expect(canIssue({ ...synced, state: QUEUE_STATES.QUEUED }, true)).toBe(false)
		expect(canIssue({ ...synced, recordId: '' }, true)).toBe(false)
		expect(canIssue({ ...synced, invoiceNumber: 'F-1' }, true)).toBe(false)
		expect(canIssue({ ...synced, kind: QUEUE_KINDS.RECEIPT }, true)).toBe(false)
	})

	it('runs the issue transition and returns the number it was given', async () => {
		const http = {
			post: vi.fn(async () => ({})),
			get: vi.fn(async () => ({
				data: { invoiceNumber: 'F-2026-0007', lifecycleState: 'issued' },
			})),
		}
		expect(await issueInvoice('inv-1', http)).toEqual({
			invoiceNumber: 'F-2026-0007',
			lifecycleState: 'issued',
		})
		expect(http.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/inv-1/transition',
			{ action: 'issue', data: {} },
		)
	})
})
