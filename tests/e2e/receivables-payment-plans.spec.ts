/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Payment plans in the browser (bookkeeping-credit-control-dunning,
 * REQ-RPPL-001, REQ-RPPL-005 and REQ-RPPL-006).
 *
 *  - A café with two overdue invoices (EUR 1,815.00 and EUR 605.00) agrees six
 *    monthly instalments from the customer page: the schedule shows five
 *    instalments of EUR 403.33 and a last of EUR 403.35, and Activate plan
 *    turns the plan active on its own page. The mail the customer receives on
 *    activation has no surface in this suite (no mail catcher); the plan's
 *    payment reference, which that mail carries, is asserted on the plan page.
 *  - With five instalments paid, recording the sixth (EUR 403.35) on the plan
 *    page completes the plan and both invoices show paid.
 *  - A bank line naming the plan's reference is matched by hand on the
 *    Unmatched bank lines page: the dialog's Payment plan tab offers the plan
 *    as "Reference found", and confirming pays the first instalment, so the
 *    oldest invoice shows EUR 403.33 paid and EUR 1,411.67 due.
 *  - On the Payment plans page the Due this month filter lists a plan with an
 *    instalment due this month, with its amount and whether it is paid, and
 *    leaves out a plan whose first instalment falls next month.
 *
 * Every record is made in the CI seed's administration `ADM-001`, under this
 * run's unique prefix, and removed afterwards.
 *
 * @e2e bookkeeping-credit-control-dunning::a-caf-agrees-six-monthly-instalments
 * @e2e bookkeeping-credit-control-dunning::the-last-instalment-clears-the-debt
 * @e2e bookkeeping-credit-control-dunning::the-credit-controller-reviews-this-months-instalments
 * @e2e bookkeeping-credit-control-dunning::the-first-instalment-arrives-by-bank
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/index.php/apps/shillinq'
const PLANS_API = `${APP}/api/v1/payment-plans`
const ADMINISTRATION = 'ADM-001'
const API_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/**
 * Close the first-run wizard or support dialog when one is open.
 *
 * @param page The page.
 */
async function dismissDialogs(page: Page): Promise<void> {
	const dialog = page.getByRole('dialog')
	if (
		await dialog
			.first()
			.isVisible()
			.catch(() => false)
	) {
		await page.keyboard.press('Escape').catch(() => {})
		await dialog
			.first()
			.waitFor({ state: 'hidden', timeout: 4_000 })
			.catch(() => {})
	}
}

/**
 * The input of a field whose test id lands on the input itself or on a wrapper.
 *
 * @param field The element carrying the test id.
 */
function inputOf(field: Locator): Locator {
	return field.locator('input').or(field.locator('xpath=self::input'))
}

/**
 * The date of today plus a number of months, as YYYY-MM-DD, on day `day`.
 *
 * @param months Months from now.
 * @param day    Day of the month.
 */
function monthDate(months: number, day: number): string {
	const now = new Date()
	const date = new Date(
		Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + months, day),
	)
	return date.toISOString().slice(0, 10)
}

/**
 * A customer with overdue invoices, made in the register.
 *
 * @param or      The fixtures.
 * @param name    The customer's trade name.
 * @param amounts The invoices' amounts due.
 */
async function customerWithOverdueInvoices(
	or: OrFixtures,
	name: string,
	amounts: number[],
): Promise<{ customerId: string; invoices: { id: string; number: string }[] }> {
	const customer = await or.create('CustomerMaster', {
		customerId: `CUST-${UNIQUE_PREFIX}-${amounts.join('-')}`,
		legalName: `${name} B.V.`,
		tradeName: name,
		email: 'administratie@example.org',
		administrationId: ADMINISTRATION,
		lifecycleState: 'active',
	})
	const invoices: { id: string; number: string }[] = []
	for (const [index, amount] of amounts.entries()) {
		const number = `${UNIQUE_PREFIX}-${index + 1}-${Math.round(amount)}`
		const invoice = await or.create('ARInvoice', {
			invoiceNumber: number,
			customerId: customer.id,
			administrationId: ADMINISTRATION,
			invoiceDate: monthDate(-3, 1),
			dueDate: monthDate(-2, 1 + index),
			grossAmount: amount,
			netAmount: amount,
			totalAmount: amount,
			amountDue: amount,
			currency: 'EUR',
			periodId: monthDate(-3, 1).slice(0, 7),
			lifecycleState: 'overdue',
		})
		invoices.push({ id: invoice.id, number })
	}
	return { customerId: customer.id, invoices }
}

/**
 * Draw up and activate a plan through the app's own API, as the dialog does.
 *
 * @param request    The API context.
 * @param customerId The customer.
 * @param invoiceIds The invoices.
 * @param firstDue   The first due date.
 */
async function activePlan(
	request: APIRequestContext,
	customerId: string,
	invoiceIds: string[],
	firstDue: string,
): Promise<{ id: string; planNumber: string }> {
	const drawn = await request.post(PLANS_API, {
		headers: API_HEADERS,
		data: {
			administrationId: ADMINISTRATION,
			customerId,
			invoiceIds,
			instalmentCount: 6,
			instalmentAmount: null,
			frequency: 'monthly',
			firstDueDate: firstDue,
			graceDays: 14,
		},
	})
	expect(
		drawn.ok(),
		`draw up: HTTP ${drawn.status()} ${await drawn.text()}`,
	).toBeTruthy()
	const plan = (await drawn.json()).plan as { id: string; planNumber: string }
	const activated = await request.post(`${PLANS_API}/${plan.id}/activate`, {
		headers: API_HEADERS,
	})
	expect(
		activated.ok(),
		`activate: HTTP ${activated.status()} ${await activated.text()}`,
	).toBeTruthy()
	return plan
}

/**
 * Record a payment on a plan through the app's own API.
 *
 * @param request The API context.
 * @param planId  The plan.
 * @param amount  The amount paid.
 */
async function settle(
	request: APIRequestContext,
	planId: string,
	amount: number,
): Promise<void> {
	const response = await request.post(`${PLANS_API}/${planId}/settle`, {
		headers: API_HEADERS,
		data: { amount, paidDate: monthDate(0, 1), reference: 'e2e' },
	})
	expect(
		response.ok(),
		`settle: HTTP ${response.status()} ${await response.text()}`,
	).toBeTruthy()
}

test.describe('payment plans in the browser', () => {
	let or: OrFixtures

	test.beforeEach(async ({ request }) => {
		or = new OrFixtures(request)
		const missing = await or.missingSchema([
			'PaymentPlan',
			'PaymentPlanInstalment',
			'CustomerMaster',
			'ARInvoice',
		])
		test.skip(missing !== null, `the shillinq register lacks ${missing}`)
	})

	test.afterEach(async ({ request }) => {
		// Plans and instalments are made by the app, not by the fixtures: remove them by plan number.
		for (const schema of ['PaymentPlanInstalment', 'PaymentPlan']) {
			const listed = await request
				.get(
					`/index.php/apps/openregister/api/objects/shillinq/${schema}?_search=${encodeURIComponent(UNIQUE_PREFIX)}&_limit=200`,
					{ headers: API_HEADERS },
				)
				.catch(() => null)
			if (listed === null || !listed.ok()) {
				continue
			}
			const body = await listed.json()
			for (const row of (body.results ?? []) as Record<string, unknown>[]) {
				const id = String(
					(row['@self'] as Record<string, unknown> | undefined)?.id
						?? row.id
						?? '',
				)
				if (id !== '') {
					await or.remove(schema, id).catch(() => {})
				}
			}
		}
		await or?.cleanup()
	})

	// @e2e bookkeeping-credit-control-dunning::a-caf-agrees-six-monthly-instalments
	test('a café agrees six monthly instalments on the customer page and activates the plan', async ({
		page,
	}) => {
		const name = `Café De Zwaan ${UNIQUE_PREFIX}`
		const { customerId, invoices } = await customerWithOverdueInvoices(
			or,
			name,
			[1815, 605],
		)

		await page.goto(`${APP}/bookkeeping/customers/${customerId}`)
		await dismissDialogs(page)
		const agree = page
			.getByRole('button', { name: 'Agree a payment plan' })
			.or(page.getByRole('menuitem', { name: 'Agree a payment plan' }))
		if (
			!(await agree
				.first()
				.isVisible({ timeout: 30_000 })
				.catch(() => false))
		) {
			await page
				.getByRole('button', { name: /^(More|Actions)/ })
				.first()
				.click()
		}
		await agree.first().click()

		const dialog = page.getByTestId('agree-payment-plan-modal')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		// Both overdue invoices are offered and selected.
		for (const invoice of invoices) {
			const row = dialog.getByTestId(`agree-plan-invoice-${invoice.number}`)
			await expect(row).toBeVisible({ timeout: 15_000 })
			await expect(inputOf(row)).toBeChecked()
		}
		await inputOf(dialog.getByTestId('agree-plan-count')).fill('6')
		await inputOf(dialog.getByTestId('agree-plan-first-due')).fill(
			monthDate(1, 1),
		)
		await dialog.getByTestId('agree-plan-draw-up').click()

		const schedule = dialog
			.getByTestId('agree-plan-schedule')
			.getByRole('listitem')
		await expect(schedule).toHaveCount(6, { timeout: 30_000 })
		for (let index = 0; index < 5; index++) {
			await expect(schedule.nth(index)).toContainText('EUR 403.33')
		}
		await expect(schedule.nth(5)).toContainText('EUR 403.35')
		const summary = await dialog.getByTestId('agree-plan-summary').innerText()
		expect(summary).toContain('EUR 2420.00')
		const planNumber = /RGL-\d{4}-\d{4}/.exec(summary)?.[0] ?? ''
		expect(planNumber, 'the summary names the plan number').not.toEqual('')

		await dialog.getByTestId('agree-plan-activate').click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(
			page.getByText(`Payment plan ${planNumber} is active.`).first(),
		).toBeVisible({ timeout: 15_000 })

		// The plan's own page: active, with the reference the customer's mail carries.
		await page.goto(`${APP}/bookkeeping/payment-plans`)
		await dismissDialogs(page)
		await page.getByRole('searchbox').first().fill(UNIQUE_PREFIX)
		await page
			.getByRole('link', { name: planNumber, exact: true })
			.first()
			.click({ timeout: 30_000 })
		await expect(page).toHaveURL(/\/bookkeeping\/payment-plans\/[0-9a-f-]{36}/, {
			timeout: 30_000,
		})
		const terms = page.locator('main')
		await expect(terms.getByText(/^\s*active\s*$/).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(terms.getByText('Payment reference').first()).toBeVisible()
		await expect(
			terms.getByText(planNumber, { exact: true }).first(),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: 'Activate plan' }),
		).toHaveCount(0)
	})

	// @e2e bookkeeping-credit-control-dunning::the-last-instalment-clears-the-debt
	test('recording the last instalment completes the plan and both invoices are paid', async ({
		page,
		request,
	}) => {
		const { customerId, invoices } = await customerWithOverdueInvoices(
			or,
			`Café Het Anker ${UNIQUE_PREFIX}`,
			[1815, 605],
		)
		const plan = await activePlan(
			request,
			customerId,
			invoices.map((invoice) => invoice.id),
			monthDate(-5, 1),
		)
		// Five instalments of EUR 403.33 paid.
		await settle(request, plan.id, 2016.65)

		await page.goto(`${APP}/bookkeeping/payment-plans/${plan.id}`)
		await dismissDialogs(page)
		const record = page
			.getByRole('button', { name: 'Record a payment' })
			.or(page.getByRole('menuitem', { name: 'Record a payment' }))
		if (
			!(await record
				.first()
				.isVisible({ timeout: 30_000 })
				.catch(() => false))
		) {
			await page
				.getByRole('button', { name: /^(More|Actions)/ })
				.first()
				.click()
		}
		await record.first().click()

		const dialog = page.getByTestId('payment-plan-action-modal')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await inputOf(dialog.getByTestId('payment-plan-amount')).fill('403.35')
		await inputOf(dialog.getByTestId('payment-plan-paid-date')).fill(
			monthDate(0, 1),
		)
		await dialog.getByTestId('payment-plan-action-submit').click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(page.getByText('The payment is recorded.').first()).toBeVisible(
			{ timeout: 15_000 },
		)

		// The plan shows completed: no payment can be recorded any more.
		await page.reload()
		await dismissDialogs(page)
		await expect(page.getByText(/^\s*completed\s*$/i).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByRole('button', { name: 'Record a payment' }),
		).toHaveCount(0)

		// Both invoices show paid on their own page.
		for (const invoice of invoices) {
			await page.goto(`${APP}/bookkeeping/accounts-receivable/${invoice.id}`)
			await dismissDialogs(page)
			await expect(page.getByText(invoice.number).first()).toBeVisible({
				timeout: 30_000,
			})
			await expect(page.getByText(/^\s*paid\s*$/i).first()).toBeVisible({
				timeout: 30_000,
			})
		}
	})

	// @e2e bookkeeping-credit-control-dunning::the-credit-controller-reviews-this-months-instalments
	test('the Due this month filter lists the plans with an instalment due this month, with amount and paid', async ({
		page,
		request,
	}) => {
		const thisMonth = await customerWithOverdueInvoices(
			or,
			`Bakkerij Deze Maand ${UNIQUE_PREFIX}`,
			[1200],
		)
		const nextMonth = await customerWithOverdueInvoices(
			or,
			`Bakkerij Volgende Maand ${UNIQUE_PREFIX}`,
			[600],
		)
		const due = await activePlan(
			request,
			thisMonth.customerId,
			[thisMonth.invoices[0].id],
			monthDate(0, 1),
		)
		const later = await activePlan(
			request,
			nextMonth.customerId,
			[nextMonth.invoices[0].id],
			monthDate(1, 1),
		)
		// This month's instalment of EUR 200.00 is paid.
		await settle(request, due.id, 200)

		await page.goto(`${APP}/bookkeeping/payment-plans`)
		await dismissDialogs(page)
		const search = page.getByRole('searchbox').first()
		await expect(search).toBeVisible({ timeout: 30_000 })
		await search.fill(UNIQUE_PREFIX)
		await expect(page.getByText(due.planNumber, { exact: true })).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText(later.planNumber, { exact: true })).toBeVisible({
			timeout: 30_000,
		})

		await page
			.getByRole('button', { name: 'Due this month' })
			.or(page.getByRole('radio', { name: 'Due this month' }))
			.or(page.getByText('Due this month', { exact: true }))
			.first()
			.click()
		const row = page.getByRole('row').filter({ hasText: due.planNumber })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(later.planNumber, { exact: true })).toHaveCount(
			0,
			{ timeout: 30_000 },
		)
		// Its amount due this month and whether it has been paid.
		await expect(row).toContainText('200')
		// Paid this month is the tick of a boolean column.
		const paidThisMonth = row.getByRole('cell').nth(9)
		await expect(
			paidThisMonth.locator(
				'.cn-cell-renderer--boolean .cn-cell-renderer__icon--success',
			),
		).toBeVisible()
	})
	// @e2e bookkeeping-credit-control-dunning::the-first-instalment-arrives-by-bank
	test('a bank line naming the plan pays the first instalment from the match dialog', async ({
		page,
		request,
	}) => {
		const payer = `Café De Haven ${UNIQUE_PREFIX}`
		const { customerId, invoices } = await customerWithOverdueInvoices(
			or,
			payer,
			[1815, 605],
		)
		const firstDue = monthDate(0, 1)
		const plan = await activePlan(
			request,
			customerId,
			invoices.map((invoice) => invoice.id),
			firstDue,
		)
		await or.create('BankStatementLine', {
			lineId: `BL-${UNIQUE_PREFIX}-1`,
			statementId: randomUUID(),
			lineNumber: 1,
			valueDate: firstDue,
			amount: 403.33,
			currency: 'EUR',
			counterpartyName: payer,
			remittanceInfo: `${plan.planNumber} termijn 1`,
			status: 'unmatched',
			administrationId: ADMINISTRATION,
		})

		await page.goto(`${APP}/bookkeeping/bank-lines/unmatched`)
		await dismissDialogs(page)
		const search = page.getByRole('searchbox').first()
		if (await search.isVisible({ timeout: 30_000 }).catch(() => false)) {
			await search.fill(UNIQUE_PREFIX)
		}
		const line = page.getByRole('row').filter({ hasText: payer }).first()
		await expect(line).toBeVisible({ timeout: 30_000 })
		await line.getByRole('button', { name: /actions/i }).click()
		await page.getByRole('menuitem', { name: 'Match by hand' }).click()

		const dialog = page.getByTestId('bank-line-match-modal')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.getByTestId('bank-line-match-tab-plan').click()
		const candidate = dialog.getByTestId(
			`bank-line-match-plan-${plan.planNumber}`,
		)
		await expect(candidate).toBeAttached({ timeout: 30_000 })
		// The plan the remittance names is offered first and preselected.
		const offer = dialog
			.locator('li')
			.filter({
				has: page.getByTestId(`bank-line-match-plan-${plan.planNumber}`),
			})
		await expect(offer).toContainText(plan.planNumber)
		await expect(offer).toContainText('EUR 403.33')
		await expect(offer).toContainText('Reference found')
		await expect(inputOf(candidate)).toBeChecked()
		await dialog.getByTestId('bank-line-match-confirm').click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		// The line has left the unmatched list.
		await page.reload()
		await dismissDialogs(page)
		if (await search.isVisible({ timeout: 30_000 }).catch(() => false)) {
			await search.fill(UNIQUE_PREFIX)
		}
		await expect(page.getByRole('row').filter({ hasText: payer })).toHaveCount(
			0,
			{ timeout: 30_000 },
		)

		// The oldest invoice carries the instalment: EUR 403.33 paid, EUR 1,411.67 due.
		await page.goto(`${APP}/bookkeeping/accounts-receivable/${invoices[0].id}`)
		await dismissDialogs(page)
		const main = page.locator('main')
		await expect(main.getByText(invoices[0].number).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(main).toContainText(/1[.,]?411[.,]67/, { timeout: 30_000 })
		await expect(main).toContainText(/403[.,]33/)
	})
})
