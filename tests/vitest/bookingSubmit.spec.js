/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The BookingsForm page is a form page over the bookings API: where each old
 * function of the hand-written page is reachable now (fields, the checks, the
 * UTC body, the conflict override) and that the handler the page names exists.
 *
 * @spec openspec/changes/declarative-pages-g4b-bookings-form/specs/declarative-pages/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const post = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { post: (...args) => post(...args) },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params) => path.replace('{calendarId}', params.calendarId),
}))

const { bookingBody, bookingProblem, submitBooking } =
	await import('../../src/utils/bookingSubmit.js')
const actionsSource = readFileSync(
	resolve(__dirname, '../../src/manifestActions.js'),
	'utf8',
)

const page = JSON.parse(
	readFileSync(
		resolve(
			__dirname,
			'../../src/manifest.d/10-bookings-resource-calendar.json',
		),
		'utf8',
	),
).pages.find((entry) => entry.id === 'BookingsForm')

const values = {
	title: ' Consult ',
	attendee: 'Bob Jansen ',
	startTime: '2026-05-21T14:00',
	endTime: '2026-05-21T14:30',
	status: 'pending',
}

beforeEach(() => {
	globalThis.t = (app, text) => text
	post.mockReset()
})

describe('the BookingsForm page', () => {
	it('is a form page, not a custom page, on the route of the old page', () => {
		expect(page.route).toBe('/bookings/calendar/:calendarId/new')
		expect(page.type).toBe('form')
		expect(page.component).toBeUndefined()
	})

	it('asks for the fields of the old form, the first four required', () => {
		const fields = page.config.fields
		expect(fields.map((field) => field.key)).toEqual([
			'title',
			'attendee',
			'startTime',
			'endTime',
			'status',
		])
		expect(
			fields.filter((field) => field.required).map((field) => field.key),
		).toEqual(['title', 'attendee', 'startTime', 'endTime'])
		expect(fields.find((field) => field.key === 'status').default).toBe(
			'pending',
		)
	})

	it('offers the override of a 409 and names a submit handler that exists', () => {
		expect(page.config.onConflict).toBe('confirm-override')
		expect(page.config.conflictOverrideKey).toBe('overrideConflict')
		expect(page.config.submitHandler).toBe('submitBooking')
		expect(actionsSource).toContain(
			"import { submitBooking } from './utils/bookingSubmit.js'",
		)
		expect(actionsSource).toMatch(
			/Object\.freeze\(\{[\s\S]*\n\tsubmitBooking,\n/,
		)
	})
})

describe('bookingBody', () => {
	it('sends UTC times, trimmed text and confirm only for Confirmed', () => {
		const body = bookingBody(values)

		expect(body).toEqual({
			title: 'Consult',
			startTime: new Date('2026-05-21T14:00').toISOString(),
			endTime: new Date('2026-05-21T14:30').toISOString(),
			attendee: 'Bob Jansen',
			confirm: false,
			overrideConflict: false,
		})
		expect(bookingBody({ ...values, status: 'confirmed' }).confirm).toBe(true)
	})

	it('overrides a conflict only when the page asked to send it anyway', () => {
		expect(
			bookingBody({ ...values, overrideConflict: true }).overrideConflict,
		).toBe(true)
		expect(
			bookingBody({ ...values, overrideConflict: 'yes' }).overrideConflict,
		).toBe(false)
	})
})

describe('bookingProblem', () => {
	it('accepts a booking of at least 15 minutes', () => {
		expect(bookingProblem(values)).toBe('')
	})

	it.each([
		[{ startTime: 'soon' }, 'Start and end time must be valid'],
		[{ endTime: '2026-05-21T13:00' }, 'End time must be after start time'],
		[
			{ endTime: '2026-05-21T14:10' },
			'Booking duration must be at least 15 minutes',
		],
	])('refuses %j', (change, reason) => {
		expect(bookingProblem({ ...values, ...change })).toBe(reason)
	})
})

describe('submitBooking', () => {
	it('posts the body to the calendar the route names and returns the booking', async () => {
		post.mockResolvedValue({ data: { id: 'bk-1' } })

		const created = await submitBooking(values, {
			params: { calendarId: 'cal-001' },
		})

		expect(created).toEqual({ id: 'bk-1' })
		expect(post).toHaveBeenCalledWith(
			'/apps/shillinq/api/v2/calendars/cal-001/bookings',
			bookingBody(values),
		)
	})

	it('posts nothing for an invalid booking and says why', async () => {
		await expect(
			submitBooking(
				{ ...values, endTime: '2026-05-21T13:00' },
				{ params: { calendarId: 'cal-001' } },
			),
		).rejects.toThrow('End time must be after start time')
		expect(post).not.toHaveBeenCalled()
	})

	it('lets a 409 through so the page can offer the override', async () => {
		const conflict = Object.assign(new Error('conflict'), {
			response: { status: 409 },
		})
		post.mockRejectedValue(conflict)

		await expect(
			submitBooking(values, { params: { calendarId: 'cal-001' } }),
		).rejects.toBe(conflict)
	})
})
