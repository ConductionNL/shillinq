// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// ledger-booking-rules (REQ-LBR-003): the booking lines of a journal entry
// or a ledger transaction, each with its account's name and guidance, the
// account's description telling the bookkeeper when to use it.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const REGISTER = 'shillinq'

/**
 * The results array of an OpenRegister list response.
 *
 * @param {object} data The response body.
 * @return {Array<object>} The rows.
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
 */
export function resultsOf(data) {
	if (Array.isArray(data)) {
		return data
	}
	return Array.isArray(data?.results) ? data.results : []
}

/**
 * Pair each line with its account's name and guidance.
 *
 * @param {Array<object>} lines The lines: accountNumber, side, amount,
 *   costCenterCode, projectCode.
 * @param {Array<object>} accounts The administration's accounts on those lines.
 * @return {Array<object>} One row per line: key, accountNumber, accountName,
 *   guidance, controlAccountFor, side, amount, costCenterCode, projectCode.
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
 */
export function guidanceRows(lines, accounts) {
	const byNumber = new Map()
	for (const account of accounts ?? []) {
		byNumber.set(String(account?.accountNumber ?? ''), account)
	}
	return (lines ?? []).map((line, index) => {
		const number = String(line?.accountNumber ?? '')
		return {
			key: String(line?.id ?? index),
			accountNumber: number,
			...accountFields(byNumber.get(number)),
			...lineFields(line),
		}
	})
}

/**
 * The name, guidance and control role of a line's account.
 *
 * @param {object|null|undefined} account The account, when known.
 * @return {object} accountName, guidance and controlAccountFor.
 */
function accountFields(account) {
	const known = account ?? {}
	return {
		accountName: String(known.name ?? ''),
		guidance: String(known.description ?? '').trim(),
		controlAccountFor: String(known.controlAccountFor ?? ''),
	}
}

/**
 * The side, amount and dimensions of a line.
 *
 * @param {object|null|undefined} line The line.
 * @return {object} side, amount, costCenterCode and projectCode.
 */
function lineFields(line) {
	return {
		side: String(line?.side ?? ''),
		amount: Number(line?.amount ?? 0),
		costCenterCode: String(line?.costCenterCode ?? ''),
		projectCode: String(line?.projectCode ?? ''),
	}
}

/**
 * The URL of an OpenRegister object list of one schema.
 *
 * @param {string} schema The schema slug.
 * @param {object} filters Field filters.
 * @return {string} The URL.
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
 */
export function objectsUrl(schema, filters = {}) {
	const query = new URLSearchParams()
	for (const [key, value] of Object.entries(filters)) {
		if (isFilterValue(value)) {
			query.set(key, String(value))
		}
	}
	query.set('_limit', '200')
	return (
		generateUrl(`/apps/openregister/api/objects/${REGISTER}/${schema}`)
		+ '?'
		+ query.toString()
	)
}

/**
 * Whether a filter value narrows the list: anything but undefined, null and ''.
 *
 * @param {unknown} value The filter value.
 * @return {boolean}
 */
function isFilterValue(value) {
	return value !== undefined && value !== null && value !== ''
}

/**
 * Load the lines of a journal entry or a ledger transaction with their
 * accounts' guidance.
 *
 * @param {string} schema JournalEntry or GLTransaction.
 * @param {string} objectId The object's id.
 * @return {Promise<Array<object>>} The rows of guidanceRows().
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
 */
export async function loadGuidanceRows(schema, objectId) {
	const id = encodeURIComponent(String(objectId))
	const { data: object } = await axios.get(
		generateUrl(`/apps/openregister/api/objects/${REGISTER}/${schema}/${id}`),
	)
	const lines =
		schema === 'GLTransaction'
			? await transactionLines(objectId)
			: ownLines(object)
	const accounts = await lineAccounts(lines, object?.administrationId)
	return guidanceRows(lines, accounts)
}

/**
 * The lines a journal entry carries itself.
 *
 * @param {object|null} object The journal entry.
 * @return {Array<object>} The lines.
 */
function ownLines(object) {
	return Array.isArray(object?.lines) ? object.lines : []
}

/**
 * A ledger transaction's GL lines in line order.
 *
 * @param {string} objectId The transaction's id.
 * @return {Promise<Array<object>>} The lines.
 */
async function transactionLines(objectId) {
	const { data } = await axios.get(
		objectsUrl('GLLine', { transactionId: String(objectId) }),
	)
	return resultsOf(data).sort(
		(a, b) => Number(a?.lineNumber ?? 0) - Number(b?.lineNumber ?? 0),
	)
}

/**
 * The first account of the administration for each distinct account number on the lines.
 *
 * @param {Array<object>} lines The lines.
 * @param {string} administrationId The administration.
 * @return {Promise<Array<object>>} The accounts.
 */
async function lineAccounts(lines, administrationId) {
	const numbers = [
		...new Set(lines.map((line) => String(line?.accountNumber ?? ''))),
	].filter((number) => number !== '')
	const responses = await Promise.all(
		numbers.map((accountNumber) =>
			axios.get(objectsUrl('Account', { administrationId, accountNumber })),
		),
	)
	return responses.flatMap(({ data }) => resultsOf(data).slice(0, 1))
}
