/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Generate invoice wizard drafts an invoice whose due date
 * follows the customer's payment term (REQ-SIS-005).
 *
 * A customer with a payment term of 21 days is saved. The wizard is driven on
 * the Accounts Receivable page (Generate invoices) for that customer with period end 2026-10-31 and a
 * fixed fee; its review step shows the due date 2026-11-21 and the saved draft
 * states payment terms of net 21. The customer and the draft invoice it
 * creates are deleted afterwards.
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * @e2e bookkeeping-accounts-receivable-core::the-time-and-expense-generator-uses-the-customer-s-term
 */

import { expect, test } from '@playwright/test'

const PAGE = '/index.php/apps/shillinq/bookkeeping/accounts-receivable'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }
const RUN = Date.now()
const NAME = `E2E Gemeente ${RUN}`

test.describe('generate invoice: the customer sets the due date', () => {
	let customerId = ''
	let draftId = ''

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
		const res = await request.post(`${OBJECTS}/CustomerMaster`, {
			headers: HEADERS,
			data: {
				customerId: `E2E-GEN-${RUN}`,
				legalName: NAME,
				email: `facturen-${RUN}@e2e.example`,
				paymentTermDays: 21,
				deliveryMethod: 'email',
				lifecycleState: 'active',
				administrationId,
			},
		})
		expect(res.ok(), await res.text()).toBe(true)
		const body = (await res.json()) as { id?: string; '@self'?: { id?: string } }
		customerId = String(body.id ?? body['@self']?.id ?? '')
	})

	test.afterAll(async ({ request }) => {
		if (draftId) {
			await request.delete(`${OBJECTS}/BillableInvoice/${draftId}`, {
				headers: HEADERS,
			})
		}
		if (customerId) {
			await request.delete(`${OBJECTS}/CustomerMaster/${customerId}`, {
				headers: HEADERS,
			})
		}
	})

	// @e2e bookkeeping-accounts-receivable-core::the-time-and-expense-generator-uses-the-customer-s-term
	test('the drafted invoice is due 21 days after the period end', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1600, height: 1200 })
		await page.goto(PAGE)
		await page
			.getByRole('button', { name: /^Actions$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /Generate invoices/ })
			.first()
			.click()
		const wizard = page.getByTestId('invoice-generate-wizard')
		await expect(wizard).toBeVisible({ timeout: 30_000 })

		await wizard.getByTestId('igw-customer').click()
		await page.locator('.vs__dropdown-option', { hasText: NAME }).click()
		await wizard.getByTestId('igw-from').fill('2026-10-01')
		await wizard.getByTestId('igw-to').fill('2026-10-31')
		await wizard.getByTestId('igw-model').click()
		await page
			.locator('.vs__dropdown-option', { hasText: 'Fixed fee' })
			.first()
			.click()
		await wizard.getByTestId('igw-fixed-fee').fill('1000')
		await wizard.getByRole('button', { name: 'Next' }).click()
		// The lines step is up once the chosen-lines counter shows.
		await expect(wizard).toContainText('draft invoice')
		await wizard.getByRole('button', { name: 'Next' }).click()

		await expect(wizard.getByText('Due date')).toBeVisible({ timeout: 30_000 })
		await expect(wizard).toContainText('2026-11-21')

		// The saved draft states the same term.
		const found = await page.request.get(
			`${OBJECTS}/BillableInvoice?customerId=${customerId}&_limit=5`,
			{ headers: HEADERS },
		)
		const rows =
			((await found.json()) as { results?: Array<Record<string, unknown>> })
				.results ?? []
		expect(rows).toHaveLength(1)
		expect(rows[0].dueDate).toContain('2026-11-21')
		expect(rows[0].paymentTerms).toBe('net 21')
		draftId = String(rows[0].id ?? '')
	})
})
