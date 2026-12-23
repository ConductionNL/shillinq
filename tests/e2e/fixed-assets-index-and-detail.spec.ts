/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Fixed Assets pages (REQ-FA-010). An operator opens the
 * asset index and sees the register's assets with number, name, category,
 * cost, book value and status; the detail page lists the year-by-year
 * depreciation schedule with the accumulated charge and the book value.
 * Every test creates its own asset and schedule rows and removes them after.
 *
 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md#REQ-FA-010
 *
 * @e2e bookkeeping-fixed-assets-depreciation::asset-index-lists-fixed-assets
 * @e2e bookkeeping-fixed-assets-depreciation::asset-detail-shows-depreciation-history
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

const BASE = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()

test.describe('the Fixed Assets pages', () => {
	const created: Array<{ schema: string; id: string }> = []

	test.setTimeout(120_000)

	test.afterEach(async ({ request }) => {
		for (const { schema, id } of created.splice(0)) {
			await request.delete(`${BASE}/${schema}/${id}`, { headers: HEADERS })
		}
	})

	async function make(
		request: APIRequestContext,
		schema: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const res = await request.post(`${BASE}/${schema}`, {
			headers: HEADERS,
			data,
		})
		expect(res.ok(), await res.text()).toBeTruthy()
		const id = (await res.json()).id as string
		created.push({ schema, id })
		return id
	}

	function asset(number: string, name: string) {
		return {
			assetNumber: number,
			name,
			assetCategory: 'machinery',
			acquisitionDate: '2024-01-01',
			acquisitionCost: 36000,
			currency: 'EUR',
			usefulLifeMonths: 36,
			residualValue: 0,
			depreciationMethod: 'linear',
			assetAccountNumber: '0200',
			accumulatedDepAccountNumber: '0290',
			depreciationExpenseAccountNumber: '4800',
			monthlyDepreciation: 1000,
			currentBookValue: 24000,
			lifecycleState: 'active',
			administrationId: 'ADM-001',
		}
	}

	test('the index lists a stored asset with its number, name, category, cost, book value and status', async ({
		page,
		request,
	}) => {
		const number = `FA-E2E-${STAMP}`
		await make(request, 'FixedAsset', asset(number, `Freesbank E2E ${STAMP}`))

		await page.goto('/index.php/apps/shillinq/fixed-assets')
		const row = page.getByRole('row', { name: new RegExp(number) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(`Freesbank E2E ${STAMP}`)
		await expect(row).toContainText('machinery')
		await expect(row).toContainText(/36[.,]?000/)
		await expect(row).toContainText(/24[.,]?000/)
		await expect(row).toContainText('active')
		for (const header of [
			'Asset Number',
			'Name',
			'Cost',
			'Book Value',
			'Status',
		]) {
			await expect(
				page.getByRole('columnheader', { name: header }),
			).toBeVisible()
		}
	})

	test('the detail page lists the schedule year by year with accumulated depreciation and book value', async ({
		page,
		request,
	}) => {
		const number = `FA-E2E-D-${STAMP}`
		const assetId = await make(
			request,
			'FixedAsset',
			asset(number, `Freesbank detail ${STAMP}`),
		)
		const years = [
			{ year: 2024, charge: 12000, accumulated: 12000, book: 24000 },
			{ year: 2025, charge: 12000, accumulated: 24000, book: 12000 },
			{ year: 2026, charge: 12000, accumulated: 36000, book: 0 },
		]
		for (const y of years) {
			await make(request, 'DepreciationSchedule', {
				scheduleNumber: `${number}-${y.year}`,
				assetRef: assetId,
				depreciationMethod: 'linear',
				annualRate: 33.33,
				rateType: 'percentage',
				periodStartDate: `${y.year}-01-01`,
				periodEndDate: `${y.year}-12-31`,
				depreciationAmount: y.charge,
				accumulatedDepreciation: y.accumulated,
				bookValue: y.book,
				fiscalYear: y.year,
				status: 'completed',
				administrationId: 'ADM-001',
			})
		}

		await page.goto(`/index.php/apps/shillinq/fixed-assets/${assetId}`)
		await expect(
			page.getByText(`Freesbank detail ${STAMP}`).first(),
		).toBeVisible({
			timeout: 30_000,
		})
		// The asset's own book value is on the page beside the schedule tab.
		await expect(page.locator('[id$="currentBookValue-value"]')).toContainText(
			/24[.,]?000/,
		)
		// Asset details, method and life, cost and accumulated charge on the page.
		await expect(page.locator('[id$="assetCategory-value"]')).toContainText(
			'machinery',
		)
		await expect(page.locator('[id$="acquisitionCost-value"]')).toContainText(
			/36[.,]?000/,
		)
		await expect(page.locator('[id$="acquisitionDate-value"]')).toContainText(
			/2024|Jan 1/,
		)
		await expect(page.locator('[id$="depreciationMethod-value"]')).toContainText(
			'linear',
		)
		await expect(page.locator('[id$="usefulLifeMonths-value"]')).toContainText(
			'36',
		)
		await page.getByRole('tab', { name: /Depreciation schedule/i }).click()

		for (const y of years) {
			const row = page.getByRole('row', {
				name: new RegExp(`${number}-${y.year}`),
			})
			await expect(row).toBeVisible({ timeout: 30_000 })
			await expect(row).toContainText(new RegExp(`Jan 1(, ${y.year})?`))
			await expect(row).toContainText(String(y.charge))
			await expect(row).toContainText(String(y.accumulated))
			await expect(row).toContainText('completed')
		}
		for (const header of [
			'Charge (EUR)',
			'Accumulated (EUR)',
			'Book value (EUR)',
		]) {
			await expect(
				page.getByRole('columnheader', { name: header }).first(),
			).toBeVisible()
		}
	})
})
