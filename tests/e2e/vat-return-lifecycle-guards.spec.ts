/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e (API level): the lifecycle of a BTW return is only walked
 * through the transition engine. A draft return cannot be written straight
 * into `submitted`, `verified` or `filed`, a draft can be edited, and a draft
 * (which has nothing filed yet) cannot be rebased.
 *
 * Own administration and own return per run; the return is deleted again and
 * the administration records are removed by the fixture cleanup.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP_API = '/index.php/apps/shillinq/api/vat-returns'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe('BTW return lifecycle guards', () => {
	let api: APIRequestContext
	let fx: OrFixtures
	let returnId = ''
	const code = `E2E-LC-${UNIQUE_PREFIX}`

	test.beforeAll(async ({ baseURL }) => {
		api = await pwRequest.newContext({
			baseURL,
			storageState: 'tests/e2e/.auth/admin.json',
		})
		fx = new OrFixtures(api)
		await fx.create('Administration', {
			administrationCode: code,
			name: `E2E ${code}`,
			legalForm: 'bv',
			status: 'actief',
			jurisdiction: 'NL',
			vatNumber: 'NL001234567B01',
			rsin: '001234567',
		})
		await fx.create('AdministrationMembership', {
			userId: process.env.NC_ADMIN_USER ?? 'admin',
			administrationId: code,
			role: 'controller',
			mayPostJournalEntries: true,
			validFrom: '2024-01-01',
			validUntil: null,
		})
		const created = await api.post(APP_API, {
			headers: HEADERS,
			data: {
				administrationId: code,
				periodYear: 2026,
				periodNumber: 1,
				period: 'quarter',
				regime: 'standard',
				startDate: '2026-01-01',
				endDate: '2026-03-31',
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		returnId = String(body.data.id)
		expect(body.data.statusCode).toBe('draft')
	})

	test.afterAll(async () => {
		if (returnId !== '') {
			await api.delete(`${APP_API}/${returnId}`, { headers: HEADERS })
		}
		await fx?.cleanup()
		await api?.dispose()
	})

	async function stored(): Promise<Record<string, unknown>> {
		const res = await api.get(`${APP_API}/${returnId}`, { headers: HEADERS })
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		return body.data ?? body
	}

	for (const target of ['submitted', 'verified', 'filed']) {
		test(`a direct write of statusCode ${target} on a draft is refused @spec REQ-VAT-005`, async () => {
			const res = await api.put(
				`/index.php/apps/openregister/api/objects/shillinq/BtwAangifte/${returnId}`,
				{
					headers: HEADERS,
					data: {
						administrationId: code,
						returnNumber: String((await stored()).returnNumber),
						period: 'quarter',
						regime: 'standard',
						periodYear: 2026,
						periodNumber: 1,
						startDate: '2026-01-01',
						endDate: '2026-03-31',
						statusCode: target,
					},
				},
			)
			expect(res.status(), await res.text()).toBe(422)
			const body = await res.json()
			expect(body.errors.code).toBe('lifecycle-invalid-transition')
			expect(body.errors.from).toBe('draft')
			expect(body.errors.attempted).toBe(target)
			expect((await stored()).statusCode, 'the return is still a draft').toBe(
				'draft',
			)
		})
	}

	test('a draft return can be edited and keeps its status @spec REQ-VAT-008', async () => {
		const note = `edited by ${UNIQUE_PREFIX}`
		const res = await api.put(`${APP_API}/${returnId}`, {
			headers: HEADERS,
			data: { notes: note },
		})
		expect(res.status(), await res.text()).toBe(200)
		const row = await stored()
		expect(row.notes).toBe(note)
		expect(row.statusCode).toBe('draft')
	})

	test('a draft return cannot be rebased, only a submitted one can @spec REQ-VAT-008', async () => {
		const res = await api.post(`${APP_API}/${returnId}/rebase`, {
			headers: HEADERS,
		})
		expect(res.status(), await res.text()).toBe(409)
		const body = await res.json()
		expect(body.error).toBe('vat-return-rebase-failed')
		expect((await stored()).statusCode).toBe('draft')
	})
})
