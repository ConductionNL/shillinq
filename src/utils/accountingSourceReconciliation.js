/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads and summarises the reconciliation of an accounting source against the trial balance.
 *
 * @spec openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The row sides the server answers. */
export const SIDE_BOTH = 'both'
export const SIDE_SOURCE_ONLY = 'source-only'
export const SIDE_SHILLINQ_ONLY = 'shillinq-only'

/**
 * The administration's fiscal periods, newest first.
 *
 * @param {string} administrationId The administration.
 * @return {Promise<Array<object>>} The periods.
 */
export async function loadPeriods(administrationId) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/objects/shillinq/FiscalPeriod'),
		{ params: { administrationId, _limit: 100 } },
	)
	const periods = response.data?.results || []
	return [...periods].sort((a, b) =>
		String(b.startDate || '').localeCompare(String(a.startDate || '')),
	)
}

/**
 * The reconciliation of one period.
 *
 * @param {string} administrationId The administration.
 * @param {object} period The fiscal period: periodId, startDate, endDate.
 * @return {Promise<object>} periodId, reconciled, rows, findings.
 */
export async function loadReconciliation(administrationId, period) {
	const url = generateUrl(
		`/apps/shillinq/api/administrations/${encodeURIComponent(administrationId)}/accounting-source-reconciliation`,
	)
	const response = await axios.get(url, {
		params: {
			periodId: period.periodId,
			periodFrom: String(period.startDate || '').slice(0, 10),
			periodTo: String(period.endDate || '').slice(0, 10),
		},
	})
	return response.data
}

/**
 * Counts for the cards above the table.
 *
 * @param {Array<object>} rows The rows.
 * @return {{compared: number, matching: number, differences: number, oneSide: number, total: number}} The counts; total is the summed difference.
 */
export function summarise(rows) {
	const counts = {
		compared: rows.length,
		matching: 0,
		differences: 0,
		oneSide: 0,
		total: 0,
	}
	for (const row of rows) {
		if (row.side !== SIDE_BOTH) {
			counts.oneSide++
		} else if (Number(row.difference) === 0) {
			counts.matching++
		} else {
			counts.differences++
		}
		if (row.side === SIDE_BOTH) {
			counts.total += Math.abs(Number(row.difference) || 0)
		}
	}
	counts.total = Math.round(counts.total * 100) / 100
	return counts
}

/**
 * Whether a row needs attention.
 *
 * @param {object} row The row.
 * @return {boolean} True for a difference or a code on one side only.
 */
export function isOff(row) {
	return row.side !== SIDE_BOTH || Number(row.difference) !== 0
}

/**
 * The rows to show.
 *
 * @param {Array<object>} rows The rows.
 * @param {boolean} differencesOnly Hide the rows that match.
 * @return {Array<object>} The rows.
 */
export function visibleRows(rows, differencesOnly) {
	return differencesOnly ? rows.filter(isOff) : rows
}

/**
 * An amount in euro, Dutch notation.
 *
 * @param {number|null} amount The amount.
 * @return {string} The formatted amount.
 */
export function formatAmount(amount) {
	return new Intl.NumberFormat('nl-NL', {
		style: 'currency',
		currency: 'EUR',
	}).format(Number(amount) || 0)
}
