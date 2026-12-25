/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e (API level): which stage the daily dunning job picks for an
 * invoice. The Next run preview computes the choice with the same selection as
 * the job and writes nothing, so it is the surface that shows the job's
 * decision without waiting for cron:
 *
 *   1. an invoice 120 days overdue that never got a reminder starts at stage 1,
 *      the friendly reminder, not at the last stage of the ladder;
 *   2. a customer with an active override gets the override's first stage
 *      (its own channel) and not the Standard ladder's;
 *   3. an invoice whose payment is matched drops out of the next run.
 *
 * Own administration per run; every record is removed again by the fixture
 * cleanup.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * @e2e bookkeeping-credit-control-dunning::a-long-overdue-invoice-starts-at-the-friendly-reminder
 * @e2e bookkeeping-credit-control-dunning::a-municipality-gets-a-gentler-schedule
 * @e2e bookkeeping-credit-control-dunning::a-payment-arrives-in-the-morning
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const API = '/index.php/apps/shillinq/api'
const HEADERS = { 'OCS-APIRequest': 'true' }

interface PreviewRow {
	invoiceId: string
	stageNr: number
	channel: string
	ladderId: string
}

/**
 * The date `days` days before today, as YYYY-MM-DD.
 *
 * @param days Days back.
 * @return The date.
 */
function daysAgo(days: number): string {
	return new Date(Date.now() - days * 86_400_000).toISOString().slice(0, 10)
}

test.describe('the stage the daily dunning job picks', () => {
	let api: APIRequestContext
	let fx: OrFixtures
	const code = `E2E-DN-${UNIQUE_PREFIX}`
	let ladderId = ''

	/**
	 * An issued invoice of this run's administration.
	 *
	 * @param customerId The customer uuid; '' for a customer without an override.
	 * @param overdueDays How many days past its due date.
	 * @return The invoice id.
	 */
	async function invoice(
		customerId: string,
		overdueDays: number,
	): Promise<string> {
		const created = await fx.create('ARInvoice', {
			administrationId: code,
			customerId: customerId || randomUUID(),
			customerReference: customerId || '',
			invoiceNumber: `E2E-${UNIQUE_PREFIX}-${overdueDays}-${customerId.slice(0, 4) || 'x'}`,
			invoiceDate: daysAgo(overdueDays + 30),
			dueDate: daysAgo(overdueDays),
			grossAmount: 1210,
			netAmount: 1000,
			currency: 'EUR',
			periodId: 'P-2026-01',
			lifecycleState: 'issued',
		})
		return created.id
	}

	/**
	 * What the next run would send for this administration.
	 *
	 * @return The preview rows.
	 */
	async function nextRun(): Promise<PreviewRow[]> {
		const res = await api.get(
			`${API}/dunning/next-run?administrationId=${encodeURIComponent(code)}`,
			{ headers: HEADERS },
		)
		expect(res.status(), await res.text()).toBe(200)
		const body = (await res.json()) as {
			administrations: Array<{ rows: PreviewRow[] }>
		}
		return body.administrations[0]?.rows ?? []
	}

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
		const ladder = await fx.create('DunningLadder', {
			name: `Standaard ${UNIQUE_PREFIX}`,
			customerGroup: 'DEFAULT',
			actief: true,
			administrationId: code,
			lifecycleState: 'active',
			stages: [
				{
					nr: 1,
					daysAfterExpiryDate: 7,
					name: 'Friendly reminder',
					channel: 'EMAIL',
				},
				{
					nr: 2,
					daysAfterExpiryDate: 21,
					name: 'Second reminder',
					channel: 'EMAIL',
				},
				{
					nr: 3,
					daysAfterExpiryDate: 60,
					name: 'Collection costs',
					channel: 'EMAIL',
				},
				{
					nr: 4,
					daysAfterExpiryDate: 90,
					name: 'Collection agency',
					channel: 'COLLECTION_AGENCY_API',
				},
			],
		})
		ladderId = ladder.id
	})

	test.afterAll(async () => {
		await fx?.cleanup()
		await api?.dispose()
	})

	// @e2e bookkeeping-credit-control-dunning::a-long-overdue-invoice-starts-at-the-friendly-reminder
	test('an invoice 120 days overdue that never got a reminder starts at stage 1', async () => {
		const id = await invoice('', 120)

		const row = (await nextRun()).find((r) => r.invoiceId === id)
		expect(row, 'the invoice is on the next run').toBeDefined()
		expect(row?.stageNr).toBe(1)
		expect(row?.channel).toBe('EMAIL')
		expect(row?.ladderId).toBe(ladderId)
	})

	// @e2e bookkeeping-credit-control-dunning::a-municipality-gets-a-gentler-schedule
	test('a customer with an active override gets the override stage, not the Standard one', async () => {
		const customer = randomUUID()
		await fx.create('KlantLadderOverride', {
			customerId: customer,
			baseLadderId: ladderId,
			administrationId: code,
			reason: `Wet betalingstermijnen overheid ${UNIQUE_PREFIX}`,
			lifecycleState: 'active',
			overrides: {
				stages: [
					{
						nr: 1,
						daysAfterExpiryDate: 14,
						name: 'Gentle reminder',
						channel: 'eMAILPostRegistration',
					},
					{
						nr: 2,
						daysAfterExpiryDate: 30,
						name: 'Gentle second',
						channel: 'eMAILPostRegistration',
					},
				],
			},
		})
		const own = await invoice(customer, 14)
		const plain = await invoice('', 14)

		const rows = await nextRun()
		const gentle = rows.find((r) => r.invoiceId === own)
		expect(gentle?.stageNr).toBe(1)
		expect(gentle?.channel, 'the override stage, not Standard stage 1').toBe(
			'eMAILPostRegistration',
		)
		// Without the override the same age gets the Standard ladder's stage.
		expect(rows.find((r) => r.invoiceId === plain)?.channel).toBe('EMAIL')
	})

	// @e2e bookkeeping-credit-control-dunning::a-payment-arrives-in-the-morning
	test('an invoice whose payment is matched drops out of the next run', async () => {
		const id = await invoice('', 25)
		expect((await nextRun()).some((r) => r.invoiceId === id)).toBe(true)

		const res = await api.patch(
			`/index.php/apps/openregister/api/objects/shillinq/ARInvoice/${id}`,
			{
				headers: {
					...HEADERS,
					requesttoken: await requestToken(),
					'Content-Type': 'application/json',
				},
				data: { lifecycleState: 'paid' },
			},
		)
		expect(res.ok(), await res.text()).toBe(true)

		expect((await nextRun()).some((r) => r.invoiceId === id)).toBe(false)
	})

	/**
	 * The CSRF token OpenRegister's write routes require.
	 *
	 * @return The token.
	 */
	async function requestToken(): Promise<string> {
		const html = await (await api.get('/index.php/apps/shillinq/')).text()
		return html.match(/data-requesttoken="([^"]+)"/)?.[1] ?? ''
	}
})
