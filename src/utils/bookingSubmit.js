// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The submit handler of the BookingsForm manifest page (form page type). The
// page collects the fields; this turns them into the body the bookings API
// reads and posts it. A 409 is thrown as the request error, which the form
// page shows as a conflict with a "Send anyway" button that sends the same
// body again with `overrideConflict: true`.
//
// @spec openspec/changes/declarative-pages-g4b-bookings-form/specs/declarative-pages/spec.md

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const MIN_DURATION_MS = 15 * 60 * 1000

/**
 * The first reason the booking cannot be sent, or '' when it can.
 *
 * @param {object} values The page's field values.
 * @return {string} The reason, already translated, or ''.
 * @spec openspec/changes/declarative-pages-g4b-bookings-form/specs/declarative-pages/spec.md#requirement-the-bookingsform-page-is-manifest-config-over-the-shared-form-page-type
 */
export function bookingProblem(values) {
	const start = new Date(values.startTime).getTime()
	const end = new Date(values.endTime).getTime()
	if (Number.isNaN(start) || Number.isNaN(end)) {
		return t('shillinq', 'Start and end time must be valid')
	}

	if (end <= start) {
		return t('shillinq', 'End time must be after start time')
	}

	if (end - start < MIN_DURATION_MS) {
		return t('shillinq', 'Booking duration must be at least 15 minutes')
	}

	return ''
}

/**
 * The body the bookings API reads for one booking.
 *
 * @param {object} values The page's field values.
 * @return {object} The request body; times are UTC ISO strings.
 * @spec openspec/changes/declarative-pages-g4b-bookings-form/specs/declarative-pages/spec.md#requirement-the-bookingsform-page-is-manifest-config-over-the-shared-form-page-type
 */
export function bookingBody(values) {
	return {
		title: String(values.title ?? '').trim(),
		startTime: new Date(values.startTime).toISOString(),
		endTime: new Date(values.endTime).toISOString(),
		attendee: String(values.attendee ?? '').trim(),
		confirm: values.status === 'confirmed',
		overrideConflict: values.overrideConflict === true,
	}
}

/**
 * Create the booking on the calendar the route names.
 *
 * @param {object} values The page's field values.
 * @param {object} route The current route; `params.calendarId` names the calendar.
 * @return {Promise<object>} The created booking.
 * @spec openspec/changes/declarative-pages-g4b-bookings-form/specs/declarative-pages/spec.md#requirement-the-bookingsform-page-is-manifest-config-over-the-shared-form-page-type
 * @throws {Error} With the reason when the booking is invalid; the request
 *   error when the API refuses it (409 is a conflict the user may override).
 */
export async function submitBooking(values, route) {
	const problem = bookingProblem(values)
	if (problem !== '') {
		throw new Error(problem)
	}

	const url = generateUrl(
		'/apps/shillinq/api/v2/calendars/{calendarId}/bookings',
		{
			calendarId: route.params.calendarId,
		},
	)
	const response = await axios.post(url, bookingBody(values))

	return response.data
}
