/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Multi-currency, FX rates page: with no rates feed connected, the page says
 * that rates are entered by hand and names the newest rate date per currency
 * pair.
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md#req-bfx-004
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects'
const HEADERS = { 'OCS-APIRequest': 'true' }

/**
 * The administration the admin works in, from shillinq's settings.
 *
 * @param request The admin's request context.
 * @return The administration id, or '' when none is configured.
 */
async function administration(request: APIRequestContext): Promise<string> {
	const response = await request.get('/index.php/apps/shillinq/api/settings', {
		headers: HEADERS,
	})
	if (!response.ok()) {
		return ''
	}
	return String((await response.json()).administration_id ?? '')
}

test.describe('multi-currency: the FX rates page says where rates come from', () => {
	/*
	 * NOT tagged @e2e: the scenario a-controller-sees-that-rates-are-manual also
	 * needs the "entered by hand" statement on the page, which this build does
	 * not render (see the fixme below). Tag it when that part is green.
	 */
	test('the footer names the newest USD to EUR rate date', async ({
		page,
		request,
	}) => {
		const administrationId = await administration(request)
		test.skip(administrationId === '', 'no administration configured')

		// A far-future date keeps this the newest USD to EUR rate whatever else exists.
		const created = await request.post(`${OBJECTS}/shillinq/FxRate`, {
			headers: HEADERS,
			data: {
				transactionCurrency: 'USD',
				baseCurrency: 'EUR',
				date: '2036-09-25',
				source: 'manual',
				rate: 0.915,
				manualOverrideReason: 'e2e rates page',
				administrationId,
			},
		})
		expect(created.ok(), `create FxRate: ${await created.text()}`).toBeTruthy()

		await page.goto(APP + '/bookkeeping/multi-currency/fx-rates')

		await expect(
			page.getByText(/Newest rate: USD to EUR on 2036-09-25/).first(),
		).toBeVisible()
	})

	// The count line "{shown} of {total} rates · {feedStatus}" is configured in the
	// manifest, but the index page renders only "1 of 1", so the page never says
	// "Rates are entered by hand" (the endpoint answers it). App or library gap.
	test.fixme('the page states that rates are entered by hand', async ({
		page,
	}) => {
		await page.goto(APP + '/bookkeeping/multi-currency/fx-rates')
		await expect(
			page.getByText('Rates are entered by hand').first(),
		).toBeVisible()
	})
})
