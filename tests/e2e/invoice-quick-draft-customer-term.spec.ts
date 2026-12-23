/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the quick draft invoice takes its due date from the
 * customer's payment term (REQ-SIS-005).
 *
 * A customer with a payment term of 14 days and one with 45 days are saved.
 * Picking each in the quick draft dialog, with the invoice date set to
 * 2026-10-01, fills the due date with the date that many days later.
 * Both customers are deleted afterwards.
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * @e2e bookkeeping-accounts-receivable-core::the-quick-draft-uses-the-customer-s-term
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/CustomerMaster'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = Date.now()
const SHORT = { name: `E2E Korenaar ${RUN}`, days: 14, due: '2026-10-15' }
const LONG = { name: `E2E Voorbeeld ${RUN}`, days: 45, due: '2026-11-15' }

const created: string[] = []

/**
 * Save one customer with a payment term.
 *
 * @param request The request context.
 * @param administrationId The active administration.
 * @param customer The name and term.
 * @param customer.name The legal name.
 * @param customer.days The payment term in days.
 */
async function saveCustomer(
	request: APIRequestContext,
	administrationId: string,
	customer: { name: string; days: number },
): Promise<void> {
	const res = await request.post(OBJECTS, {
		headers: HEADERS,
		data: {
			customerId: `E2E-TERM-${customer.days}-${RUN}`,
			legalName: customer.name,
			email: `facturen-${customer.days}@e2e.example`,
			paymentTermDays: customer.days,
			deliveryMethod: 'email',
			lifecycleState: 'active',
			administrationId,
		},
	})
	expect(res.ok(), await res.text()).toBe(true)
	const body = (await res.json()) as { id?: string; '@self'?: { id?: string } }
	created.push(String(body.id ?? body['@self']?.id ?? ''))
}

test.describe('quick draft invoice: the customer sets the due date', () => {
	test.beforeAll(async ({ request }) => {
		const ctx = await request.get(
			'/index.php/apps/shillinq/api/administrations/context',
			{
				headers: HEADERS,
			},
		)
		const administrationId = String(
			((await ctx.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(
			administrationId,
			'the suite user has an active administration',
		).not.toBe('')
		await saveCustomer(request, administrationId, SHORT)
		await saveCustomer(request, administrationId, LONG)
	})

	test.afterAll(async ({ request }) => {
		for (const id of created) {
			if (id) {
				await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
			}
		}
	})

	// @e2e bookkeeping-accounts-receivable-core::the-quick-draft-uses-the-customer-s-term
	test('picking a customer fills the due date with the invoice date plus its term', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1200 })
		await page.goto(`${APP}/`)
		await page.getByTestId('cn-action-create-invoice').click()
		const modal = page.getByTestId('invoice-quick-draft-modal')
		await expect(modal).toBeVisible({ timeout: 10_000 })

		await page.getByTestId('iqd-invoice-date').fill('2026-10-01')

		for (const customer of [SHORT, LONG]) {
			await page.getByTestId('iqd-customer').click()
			await page
				.locator('.vs__dropdown-option', { hasText: customer.name })
				.click()
			await expect(page.getByTestId('iqd-due-date')).toHaveValue(customer.due)
		}
	})
})
