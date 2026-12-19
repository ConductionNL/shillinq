/*
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The reconciliation screen's reads and counts.
 *
 * @spec openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	formatAmount,
	isOff,
	loadPeriods,
	loadReconciliation,
	summarise,
	visibleRows,
} from '../../src/utils/accountingSourceReconciliation.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))

const rows = [
	{
		code: '1300',
		side: 'both',
		sourceBalance: 112.5,
		shillinqBalance: 100,
		difference: 12.5,
	},
	{
		code: '4550',
		side: 'source-only',
		sourceBalance: 186.2,
		shillinqBalance: 0,
		difference: 186.2,
	},
	{
		code: '8000',
		side: 'both',
		sourceBalance: -100,
		shillinqBalance: -100,
		difference: 0,
	},
	{
		code: '8100',
		side: 'both',
		sourceBalance: -4120,
		shillinqBalance: -4107.5,
		difference: -12.5,
	},
]

describe('accounting-source reconciliation', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('counts matches, differences and one-sided codes', () => {
		expect(summarise(rows)).toEqual({
			compared: 4,
			matching: 1,
			differences: 2,
			oneSide: 1,
			total: 25,
		})
		expect(summarise([])).toEqual({
			compared: 0,
			matching: 0,
			differences: 0,
			oneSide: 0,
			total: 0,
		})
	})

	it('hides the matching rows on request', () => {
		expect(visibleRows(rows, false)).toHaveLength(4)
		expect(visibleRows(rows, true).map((r) => r.code)).toEqual([
			'1300',
			'4550',
			'8100',
		])
		expect(isOff(rows[2])).toBe(false)
	})

	it('formats an amount in euro', () => {
		expect(formatAmount(1234.5)).toMatch(/1\.234,50/)
		expect(formatAmount(null)).toMatch(/0,00/)
	})

	it('lists the periods newest first', async () => {
		axios.get.mockResolvedValue({
			data: {
				results: [
					{ periodId: '2026-10', startDate: '2026-10-01' },
					{ periodId: '2026-11', startDate: '2026-11-01' },
				],
			},
		})

		const periods = await loadPeriods('adm-1')

		expect(periods.map((p) => p.periodId)).toEqual(['2026-11', '2026-10'])
		expect(axios.get.mock.calls[0][1].params.administrationId).toBe('adm-1')
	})

	it('asks for one period with its first and last day', async () => {
		axios.get.mockResolvedValue({ data: { reconciled: true, rows: [] } })

		await loadReconciliation('adm 1', {
			periodId: '2026-11',
			startDate: '2026-11-01T00:00:00Z',
			endDate: '2026-11-30',
		})

		const [url, options] = axios.get.mock.calls[0]
		expect(url).toBe(
			'/index.php/apps/shillinq/api/administrations/adm%201/accounting-source-reconciliation',
		)
		expect(options.params).toEqual({
			periodId: '2026-11',
			periodFrom: '2026-11-01',
			periodTo: '2026-11-30',
		})
	})
})
