/*!
 * A `?generate=<id>` link from the Reporting & Compliance page finds its report
 * in the server's catalogue, and nothing for an empty or unknown id.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g12-reporting-compliance-overview/specs/declarative-pages/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const { reportToGenerate } = await import('../../src/utils/reportToGenerate.js')

const VAT = { id: 'vat-return', label: 'BTW-aangifte', formats: ['xml', 'pdf'] }

describe('reportToGenerate', () => {
	beforeEach(() => {
		get.mockReset().mockResolvedValue({
			data: {
				categories: {},
				groups: {
					tax: [VAT, { id: 'ib47' }],
					ledger: [{ id: 'trial-balance' }],
				},
			},
		})
	})

	it('answers the catalogue report the link names', async () => {
		expect(await reportToGenerate('vat-return')).toEqual(VAT)
		expect(get).toHaveBeenCalledWith('/apps/shillinq/api/reporting/types')
	})

	it('answers null for an id the catalogue does not hold', async () => {
		expect(await reportToGenerate('no-such-report')).toBeNull()
	})

	it('reads nothing for an empty id', async () => {
		expect(await reportToGenerate('')).toBeNull()
		expect(await reportToGenerate(undefined)).toBeNull()
		expect(get).not.toHaveBeenCalled()
	})
})
