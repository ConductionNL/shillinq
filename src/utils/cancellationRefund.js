// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// bookings-cancellation-rules: the refund a cancellation now would give, for
// the cancel dialog to show before the administrator confirms. It follows
// CancellationService::calculateRefund; the server's answer is what is saved.

/**
 * Whole days from `from` to `to`, 0 when `to` is not later.
 *
 * @param {Date} from The moment of cancelling.
 * @param {Date} to The appointment's start.
 * @return {number} Whole days.
 */
function wholeDaysBetween(from, to) {
	const seconds = (to.getTime() - from.getTime()) / 1000
	return seconds <= 0 ? 0 : Math.floor(seconds / 86400)
}

/**
 * The bracket that applies: the largest threshold the cancellation still
 * clears, else the smallest one.
 *
 * @param {object[]} brackets The late-fee brackets.
 * @param {number} days Whole days until the start.
 * @return {object|null} The bracket.
 */
function matchBracket(brackets, days) {
	const sorted = [...brackets].sort((a, b) => Number(b.daysBeforeStart || 0) - Number(a.daysBeforeStart || 0))
	return sorted.find((bracket) => Number(bracket.daysBeforeStart || 0) <= days) || sorted[sorted.length - 1] || null
}

/**
 * The fee a bracket charges on a cost, in cents.
 *
 * @param {object} bracket The bracket: feeType `fixed` or `percentage`, feeAmount.
 * @param {number} cost The cost in cents.
 * @return {number} The fee in cents.
 */
function bracketFee(bracket, cost) {
	const amount = Math.max(0, Number(bracket.feeAmount || 0))
	if (bracket.feeType === 'fixed') {
		return Math.min(amount, cost)
	}
	return Math.min(Math.round((cost * Math.min(amount, 100)) / 100), cost)
}

/**
 * The fee and refund a cancellation at `now` would give.
 *
 * @param {object} appointment The appointment: appointmentCost (cents), startTime, appliedPolicy.lateFeeBrackets.
 * @param {Date} [now] The moment of cancelling; defaults to now.
 * @return {{fee: number, refund: number}} Both in cents.
 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-admin-cancels-an-appointment
 */
export function estimateRefund(appointment, now = new Date()) {
	const cost = costOf(appointment)
	const bracket = cost === 0 ? null : bracketAt(appointment, now)
	const fee = bracket ? bracketFee(bracket, cost) : 0
	return { fee, refund: cost - fee }
}

/**
 * The late-fee bracket that applies when cancelling at `now`.
 *
 * @param {object} appointment The appointment: startTime, appliedPolicy.lateFeeBrackets.
 * @param {Date} now The moment of cancelling.
 * @return {object|null} The bracket, null without a policy or a valid start.
 */
function bracketAt(appointment, now) {
	const brackets = lateFeeBrackets(appointment)
	const start = startOf(appointment)
	if (brackets.length === 0 || start === null) {
		return null
	}
	return matchBracket(brackets, wholeDaysBetween(now, start))
}

/**
 * The cost of the appointment in cents.
 *
 * @param {object} appointment The appointment.
 * @return {number} The cost, 0 when it has none.
 */
function costOf(appointment) {
	return Math.max(0, Number(appointment?.appointmentCost || 0))
}

/**
 * The start of the appointment.
 *
 * @param {object} appointment The appointment.
 * @return {Date|null} The start, null when it has none or it is not a date.
 */
function startOf(appointment) {
	const start = new Date(String(appointment?.startTime || ''))
	return Number.isNaN(start.getTime()) ? null : start
}

/**
 * The late-fee brackets the appointment was booked under.
 *
 * @param {object} appointment The appointment.
 * @return {Array<object>} The brackets, empty without a policy.
 */
function lateFeeBrackets(appointment) {
	const brackets = appointment?.appliedPolicy?.lateFeeBrackets
	return Array.isArray(brackets) ? brackets : []
}
