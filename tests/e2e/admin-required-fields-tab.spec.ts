/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Required fields tab of the admin page lists the active requirements of
 * the administrator's administrations, each with its switch; a retired one is
 * not listed (app-administration, REQ-PRF-001, board ShSettings tab
 * Verplichte velden).
 *
 * Three real FieldRequirement records are seeded in ADM-001 (the
 * administration the CI seed gives the admin): two active, the second
 * switched off, and one retired. Nothing is mocked. They are deleted again
 * afterwards.
 *
 * @e2e app-administration::the-tab-lists-the-requirements-with-their-switch
 *
 * @spec openspec/specs/app-administration/spec.md
 */

import { expect, test } from '@playwright/test'

const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/FieldRequirement'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()

const seeds = [
	{ field: 'costCenter', enabled: true, lifecycleState: 'active' },
	{ field: 'projectCode', enabled: false, lifecycleState: 'active' },
	{ field: 'paymentReference', enabled: true, lifecycleState: 'retired' },
]

test.describe('the Required fields tab', () => {
	const ids: string[] = []

	test.beforeAll(async ({ request }) => {
		for (const seed of seeds) {
			const res = await request.post(OBJECTS, {
				headers: HEADERS,
				data: {
					administrationId: 'ADM-001',
					schema: 'SupplierInvoice',
					reason: `E2E ${STAMP} ${seed.field}`,
					...seed,
				},
			})
			expect(res.status(), await res.text()).toBeLessThan(300)
			const body = await res.json()
			ids.push(String(body.id ?? body['@self']?.id))
		}
	})

	test.afterAll(async ({ request }) => {
		for (const id of ids) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
		}
	})

	// @e2e app-administration::the-tab-lists-the-requirements-with-their-switch
	test('lists the two active requirements in order, the first on and the second off, and not the retired one', async ({
		page,
	}) => {
		const [on, off, retired] = ids
		await page.goto('/index.php/settings/admin/shillinq#required-fields')
		const section = page.getByTestId('admin-section-required-fields')
		await expect(section).toBeVisible({ timeout: 30_000 })
		const table = section.getByTestId('cn-toggle-table')

		const onRow = table.getByTestId(`cn-toggle-table-row-${on}`)
		const offRow = table.getByTestId(`cn-toggle-table-row-${off}`)
		await expect(onRow).toBeVisible({ timeout: 30_000 })
		await expect(offRow).toBeVisible()
		await expect(
			table.getByTestId(`cn-toggle-table-row-${retired}`),
		).toHaveCount(0)

		// Each row names the field on its record type and carries a switch.
		await expect(onRow).toContainText(/Cost ?Center/i)
		await expect(offRow).toContainText(/Project ?Code/i)
		await expect(onRow.getByRole('switch')).toBeChecked()
		await expect(offRow.getByRole('switch')).not.toBeChecked()

		// The first seeded is listed first.
		const order = await table
			.locator('tr[data-testid^="cn-toggle-table-row-"]')
			.evaluateAll((rows) =>
				rows.map((row) => row.getAttribute('data-testid')),
			)
		expect(order.indexOf(`cn-toggle-table-row-${on}`)).toBeLessThan(
			order.indexOf(`cn-toggle-table-row-${off}`),
		)
	})
})
