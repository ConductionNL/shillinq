/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
 * (REQ-AIM-013, task 3.2: the reconciliation screen, board shillinq/ShReconciliation).
 *
 * A fake source: the browser's calls for the administration context, the
 * fiscal periods and the reconciliation are answered by the test, so no
 * accounting source, integriq or vendor is needed. The difference rules
 * themselves are covered by ReconciliationServiceTest (PHPUnit); this spec
 * covers what the screen makes of an answer.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const ADMINISTRATION = 'e2e-administration'
const PERIOD = {
	id: 'e2e-period-2026-11',
	periodId: 'e2e-period-2026-11',
	name: '2026-11',
	title: '2026-11',
	startDate: '2026-11-01',
	endDate: '2026-11-30',
	administrationId: ADMINISTRATION,
}

/**
 * Answer the screen's three reads with a fixed administration, one period and
 * the given reconciliation.
 *
 * @param page The page.
 * @param reconciliation The reconciliation answer.
 */
async function fakeSource(
	page: Page,
	reconciliation: Record<string, unknown>,
): Promise<void> {
	const json = (route: Route, body: unknown) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify(body),
		})
	await page.route('**/apps/shillinq/api/administrations/context**', (route) =>
		json(route, { activeAdministrationId: ADMINISTRATION, administrations: [] }),
	)
	await page.route(
		// The app's OpenRegister client reads the versioned path (/api/v1/objects).
		/\/apps\/openregister\/api\/(v1\/)?objects\/shillinq\/FiscalPeriod/,
		(route) => json(route, { results: [PERIOD], total: 1 }),
	)
	await page.route(
		'**/apps/shillinq/api/administrations/*/accounting-source-reconciliation**',
		(route) => json(route, reconciliation),
	)
}

test.describe('accounting-source reconciliation screen', () => {
	test('a reconciled period', async ({ page }) => {
		// @e2e accounting-source-import/administration-import-migration::a-reconciled-period
		await fakeSource(page, {
			periodId: PERIOD.periodId,
			reconciled: true,
			rows: [
				{
					code: '1000',
					side: 'both',
					sourceBalance: 125.5,
					shillinqBalance: 125.5,
					difference: 0,
				},
				{
					code: '8000',
					side: 'both',
					sourceBalance: -300,
					shillinqBalance: -300,
					difference: 0,
				},
			],
			findings: [],
		})
		await page.goto(`${APP}/import/accounting-source-reconciliation`)

		const screen = page.getByTestId('accounting-source-reconciliation')
		await expect(screen).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('as-reconciliation-compared')).toHaveText(
			'2',
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('as-reconciliation-differences')).toHaveText(
			'0',
		)
		await expect(page.getByTestId('as-reconciliation-status')).toContainText(
			'This period reconciles: every account matches.',
		)
		await expect(page.getByTestId('as-reconciliation-row-1000')).toBeVisible()
		await expect(page.getByTestId('as-reconciliation-row-8000')).toBeVisible()
	})

	test('a drift is shown', async ({ page }) => {
		// @e2e accounting-source-import/administration-import-migration::a-drift-is-shown
		await fakeSource(page, {
			periodId: PERIOD.periodId,
			reconciled: false,
			rows: [
				{
					code: '1000',
					side: 'both',
					sourceBalance: 125.5,
					shillinqBalance: 125.5,
					difference: 0,
				},
				{
					code: '8000',
					side: 'both',
					sourceBalance: -310,
					shillinqBalance: -300,
					difference: -10,
				},
				{
					code: '9999',
					side: 'source-only',
					sourceBalance: 5,
					shillinqBalance: 0,
					difference: 5,
				},
			],
			findings: [],
		})
		await page.goto(`${APP}/import/accounting-source-reconciliation`)

		await expect(page.getByTestId('as-reconciliation-compared')).toHaveText(
			'3',
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('as-reconciliation-differences')).toHaveText(
			'1',
		)
		await expect(page.getByTestId('as-reconciliation-status')).toContainText(
			'2 accounts differ',
		)
		await expect(page.getByTestId('as-reconciliation-row-8000')).toContainText(
			'10',
		)
		await expect(page.getByTestId('as-reconciliation-row-9999')).toBeVisible()
	})
})
