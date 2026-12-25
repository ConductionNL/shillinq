/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reserves, the reserves over the years and the interest allocation
 * (public-sector-reserves-and-interest).
 *
 * The overview endpoint is answered through page.route with the seed of the
 * scenario, so the test proves the screens. The figures themselves are proven
 * by PublicSectorReservesAndInterestTest against the services and the real
 * register schema.
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

function row(
	year: number,
	opening: number,
	additions: number,
	withdrawals: number,
	planned: boolean,
) {
	return {
		reserveId: 'res-onderhoud-sport',
		reserveName: 'Reserve onderhoud sportaccommodaties',
		year,
		opening,
		additions,
		withdrawals,
		closing: opening + additions - withdrawals,
		planned,
		belowFloor: false,
		aboveCeiling: false,
	}
}

const OVERVIEW = {
	fromYear: 2026,
	rows: [
		row(2026, 800000, 0, 250000, false),
		row(2027, 550000, 150000, 0, true),
		row(2028, 700000, 150000, 0, true),
		row(2029, 850000, 150000, 0, true),
		row(2030, 1000000, 150000, 0, true),
	],
}

/**
 * Answer an index page's list read with one row, so the table and its
 * column headers render (an empty index shows only its empty state).
 *
 * @param page   The page.
 * @param schema The schema slug the page lists.
 * @param row    The one row.
 */
async function oneRow(
	page: Page,
	schema: string,
	row: Record<string, unknown>,
): Promise<void> {
	await page.route(`**/objects/shillinq/${schema}?**`, (route) =>
		route.fulfill({ json: { results: [row], total: 1, page: 1, pages: 1 } }),
	)
}

test.describe('bookkeeping-programmabegroting', () => {
	/**
	 * @e2e bookkeeping-programmabegroting::a-controller-records-a-withdrawal
	 */
	test('a controller records a withdrawal', async ({ page }) => {
		await oneRow(page, 'ReserveMutation', {
			id: 'rm-e2e',
			reserveName: 'Algemene reserve',
			year: 2026,
			kind: 'withdrawal',
			amount: 250000,
			councilResolution: 'RB-2026-014',
			status: 'draft',
		})
		await page.goto('/index.php/apps/shillinq/overheid/reserve-mutations')

		await expect(
			page.getByRole('columnheader', { name: 'Council resolution' }),
		).toBeVisible({ timeout: 15_000 })
		await expect(
			page.getByRole('columnheader', { name: 'Status' }),
		).toBeVisible()
	})

	/**
	 * @e2e bookkeeping-programmabegroting::the-overview-shows-the-plan
	 */
	test('the overview shows the plan', async ({ page }) => {
		await page.route(
			'**/apps/shillinq/api/v1/public-sector/reserves/overview**',
			(route) => route.fulfill({ json: OVERVIEW }),
		)
		await page.goto('/index.php/apps/shillinq/overheid/reserves/overview')

		await expect(
			page.getByRole('row').filter({ hasText: '2030' }),
		).toContainText(/1[.,]150[.,]000/, { timeout: 15_000 })
		await expect(
			page.getByRole('columnheader', { name: 'Planned' }),
		).toBeVisible()

		// Each planned year closes EUR 150,000 above the year before.
		const closings: Record<string, RegExp> = {
			'2027': /700[.,]000/,
			'2028': /850[.,]000/,
			'2029': /1[.,]000[.,]000/,
			'2030': /1[.,]150[.,]000/,
		}
		for (const [year, closing] of Object.entries(closings)) {
			const planned = page.getByRole('row').filter({ hasText: year })
			await expect(planned).toContainText(/150[.,]000/)
			await expect(planned).toContainText(closing)
			// The Planned column marks the year with a tick, not a dash.
			await expect(
				planned.locator('.cn-cell-renderer__icon--success'),
			).toHaveCount(1)
		}

		// The realised year is not marked planned.
		const realised = page.getByRole('row').filter({ hasText: '2026' })
		await expect(realised).toContainText(/550[.,]000/)
		await expect(
			realised.locator('.cn-cell-renderer__icon--success'),
		).toHaveCount(0)
	})

	/**
	 * @e2e bookkeeping-programmabegroting::the-2026-interest-run
	 */
	test('the 2026 interest run', async ({ page }) => {
		await oneRow(page, 'InterestAllocationRun', {
			id: 'iar-e2e',
			year: 2026,
			omslagrentePercentage: 1.5,
			investmentInterestTotal: 120000,
			reserveInterestTotal: 0,
			state: 'draft',
		})
		await page.goto('/index.php/apps/shillinq/overheid/interest-allocation')

		await expect(
			page.getByRole('columnheader', { name: 'Pooled rate (%)' }),
		).toBeVisible({ timeout: 15_000 })
		await expect(
			page.getByRole('columnheader', { name: 'Charged to task fields' }),
		).toBeVisible()
	})
})
