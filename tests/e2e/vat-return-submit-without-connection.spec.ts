/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: pressing Submit on a BTW return while no filing connection
 * is configured (bookkeeping-vat-btw-filing, REQ-TDF).
 *
 * A bookkeeper prepares a return, opens its page and presses Submit. On an
 * instance without integriq's Digipoort connector the refusal says SBR filing
 * is not configured and the return stays a draft: its status on the page and
 * in the register is still `draft` and it has no submission date.
 *
 * The return is made in the CI seed's administration `ADM-001` for 2020 Q1,
 * the first quarter the server prepares, and removed afterwards. An
 * instance that does have a filing connection would file the return; the test
 * skips there, because it would then not be testing the refusal.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @e2e bookkeeping-vat-btw-filing::without-a-filing-connection-nothing-is-claimed
 */

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const API = `${APP}/api/vat-returns`
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/BtwAangifte'
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMINISTRATION = 'ADM-001'
// The first quarter the server prepares, so no earlier return exists and the
// previous-period check has nothing to wait for.
const YEAR = 2020
const QUARTER = 1
const RETURN_NUMBER = `NL-${YEAR}-Q${QUARTER}`

test.describe('Submit on a BTW return without a filing connection', () => {
	let returnId: string | null = null

	test.beforeAll(async ({ request }) => {
		const found = await request.get(
			`${OBJECTS}?returnNumber=${RETURN_NUMBER}&_limit=50`,
			{ headers: HEADERS },
		)
		const body = await found.json().catch(() => ({ results: [] }))
		for (const row of body.results ?? []) {
			const id = row.id ?? row['@self']?.id
			if (id && row.returnNumber === RETURN_NUMBER) {
				await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
			}
		}
		const made = await request.post(API, {
			headers: HEADERS,
			data: {
				periodYear: YEAR,
				periodNumber: QUARTER,
				periodType: 'quarter',
				administrationId: ADMINISTRATION,
			},
		})
		expect(made.status(), await made.text()).toBeLessThan(300)
		const saved = (await made.json()).data
		returnId = String(saved.id)
	})

	test.afterAll(async ({ request }) => {
		if (returnId !== null) {
			await request.delete(`${OBJECTS}/${returnId}`, { headers: HEADERS })
		}
	})

	// @e2e bookkeeping-vat-btw-filing::without-a-filing-connection-nothing-is-claimed
	test('the refusal says SBR filing is not configured and the return stays a draft', async ({
		page,
		request,
	}) => {
		await page.goto(`${APP}/vat-returns/${returnId}`)
		await expect(page.getByText(RETURN_NUMBER).first()).toBeVisible({
			timeout: 30_000,
		})

		// The Submit action is an object transition; the register's guard refuses it.
		const submit = page.waitForResponse(
			(r) =>
				r.url().includes('/transition') && r.request().method() === 'POST',
		)
		await page
			.getByRole('button', { name: /^More$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /Submit/ })
			.first()
			.click()
		const response = await submit
		test.skip(
			response.status() < 300,
			'this instance has a filing connection, so Submit files the return',
		)
		expect(response.status(), await response.text()).toBe(422)

		await expect(
			page.getByText(/SBR filing is not configured/i).first(),
		).toBeVisible({ timeout: 10_000 })

		// Nothing is claimed: the return is still a draft with no submission date.
		const after = await request.get(`${API}/${returnId}`, { headers: HEADERS })
		const row = (await after.json()).data
		expect(row.statusCode).toBe('draft')
		expect(row.submissionDate).toBeNull()
		await page.reload()
		await expect(page.getByText(/draft/i).first()).toBeVisible({
			timeout: 30_000,
		})
	})
})
