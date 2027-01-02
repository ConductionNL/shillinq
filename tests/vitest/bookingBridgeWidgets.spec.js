/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The two widgets the AfspraakDetail manifest page mounts in its body: the
 * Pipelinq profile and the paged transaction history. Methods run bound to a
 * fake `this` seeded from the real `data()`.
 *
 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import BookingBridgeHistory from '../../src/components/pipelinq/BookingBridgeHistory.vue'
import BookingBridgeProfile from '../../src/components/pipelinq/BookingBridgeProfile.vue'
import manifestFragment from '../../src/manifest.d/10-bookings-create-appointment.json'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))

const URL = '/index.php/apps/shillinq/api/v1/bookings/b%2F1'

/**
 * A fake history widget for booking `b/1`, with its methods and watcher bound.
 *
 * @param {object|null} klantbeeld The first page of history.
 * @return {object}
 */
function history(klantbeeld) {
	const self = {
		...BookingBridgeHistory.data.call({}),
		objectId: 'b/1',
		klantbeeld,
	}
	for (const [name, method] of Object.entries(BookingBridgeHistory.methods)) {
		self[name] = method.bind(self)
	}
	self.contact = { externalId: 'c-1' }
	self.contactError = ''
	self.notLinkedToPipelinq = false
	BookingBridgeHistory.watch.klantbeeld.handler.call(self, klantbeeld)
	for (const key of ['payload', 'hasMore']) {
		Object.defineProperty(self, key, {
			get: () => BookingBridgeHistory.computed[key].call(self),
			configurable: true,
		})
	}
	return self
}

describe('the AfspraakDetail manifest page', () => {
	const page = manifestFragment.pages.find((p) => p.id === 'AfspraakDetail')

	it('is a detail page over the bookings endpoint, not a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe(
			'/apps/shillinq/api/v1/bookings/{id}',
		)
		expect(page.config.sourceConfig.recordPath).toBe('booking')
	})

	it('places the facts card in the layout', () => {
		expect(page.config.layout.map((cell) => cell.widgetId)).toEqual(['summary'])
	})

	it('mounts the profile and the history in its body and keeps every summary field', () => {
		expect(page.config.bodyWidgets.map((w) => w.component)).toEqual([
			'BookingBridgeProfile',
			'BookingBridgeHistory',
		])
		const paths = page.config.widgets[0].content.fields.map((f) => f.path)
		expect(paths).toEqual([
			'appointmentId',
			'startTime',
			'endTime',
			'serviceId',
			'resourceId',
			'customerId',
			'status',
			'notes',
			'administrationId',
			'pipelinqContactId',
		])
	})
})

describe('BookingBridgeHistory', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('seeds the transactions from the first page and offers more on a full page', () => {
		const vm = history({ transactions: [1, 2], limit: 2, offset: 0 })
		expect(vm.transactions).toEqual([1, 2])
		expect(vm.hasMore).toBe(true)
		expect(history({ transactions: [1], limit: 2, offset: 0 }).hasMore).toBe(
			false,
		)
		expect(
			history({ transactions: [1, 2], limit: 2, unavailable: true }).hasMore,
		).toBe(false)
		expect(history(null).payload.klantbeeld).toBeNull()
	})

	it('appends the next page read with its window and mirrors the window', async () => {
		axios.get.mockResolvedValueOnce({
			data: { klantbeeld: { transactions: [3], limit: 2, offset: 2 } },
		})
		const vm = history({ transactions: [1, 2], limit: 2, offset: 0 })

		await vm.onLoadMore({ limit: 2, offset: 2 })

		expect(axios.get).toHaveBeenCalledWith(URL, {
			params: { limit: 2, offset: 2 },
		})
		expect(vm.transactions).toEqual([1, 2, 3])
		expect(vm.window).toEqual({ limit: 2, offset: 2, unavailable: false })
		expect(vm.hasMore).toBe(false)
		expect(vm.pagingLoading).toBe(false)
	})

	it('shows the server error when a page fails, and ignores a second click while loading', async () => {
		axios.get.mockRejectedValueOnce({ response: { data: { error: 'boom' } } })
		const vm = history({ transactions: [1, 2], limit: 2, offset: 0 })

		await vm.onLoadMore({ limit: 2, offset: 2 })
		expect(vm.pagingError).toBe('boom')
		expect(vm.transactions).toEqual([1, 2])

		vm.pagingLoading = true
		await vm.onLoadMore({ limit: 2, offset: 2 })
		expect(axios.get).toHaveBeenCalledTimes(1)
	})
})

describe('BookingBridgeProfile', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('hands the contact to the profile card as one payload', () => {
		const payload = BookingBridgeProfile.computed.payload.call({
			contact: { externalId: 'c-1' },
			contactError: '',
			notLinkedToPipelinq: false,
		})
		expect(payload).toEqual({
			contact: { externalId: 'c-1' },
			contactError: '',
			notLinkedToPipelinq: false,
		})
	})

	it('reads the Pipelinq base url from the settings and leaves it blank on failure', async () => {
		const self = { pipelinqBaseUrl: '' }
		axios.get.mockResolvedValueOnce({ data: { baseUrl: 'https://p.example' } })
		await BookingBridgeProfile.created.call(self)
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/settings/pipelinq',
		)
		expect(self.pipelinqBaseUrl).toBe('https://p.example')

		axios.get.mockRejectedValueOnce(new Error('down'))
		await BookingBridgeProfile.created.call(self)
		expect(self.pipelinqBaseUrl).toBe('')
	})
})
