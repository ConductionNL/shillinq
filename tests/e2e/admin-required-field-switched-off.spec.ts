/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An administrator switches a required field off on the Required fields tab
 * of the admin page; from then on a supplier invoice without that field is
 * saved, and the requirement and its reason are kept (app-administration,
 * REQ-RFS-001).
 *
 * A real FieldRequirement (cost centre on supplier invoices, ADM-001) is
 * seeded. While it is switched on the object API refuses a supplier invoice
 * without a cost centre, so the later save proves the switch, not an
 * unrelated gap. Everything written is deleted again afterwards.
 *
 * @e2e app-administration::the-cost-centre-check-is-switched-off
 *
 * @spec openspec/specs/app-administration/spec.md
 */

import { expect, test } from '@playwright/test'

const BASE = '/index.php/apps/openregister/api/objects/shillinq'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()
const REASON = `E2E ${STAMP} cost centre`

test.describe('switching a required field off', () => {
	let requirementId = ''
	const invoiceIds: string[] = []

	test.beforeAll(async ({ request }) => {
		const res = await request.post(`${BASE}/FieldRequirement`, {
			headers: HEADERS,
			data: {
				administrationId: 'ADM-001',
				schema: 'SupplierInvoice',
				field: 'costCenter',
				enabled: true,
				lifecycleState: 'active',
				reason: REASON,
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = await res.json()
		requirementId = String(body.id ?? body['@self']?.id)
	})

	test.afterAll(async ({ request }) => {
		for (const id of invoiceIds) {
			await request.delete(`${BASE}/SupplierInvoice/${id}`, {
				headers: HEADERS,
			})
		}
		await request.delete(`${BASE}/FieldRequirement/${requirementId}`, {
			headers: HEADERS,
		})
	})

	// @e2e app-administration::the-cost-centre-check-is-switched-off
	test('a supplier invoice without a cost centre is saved once the check is off', async ({
		page,
		request,
	}) => {
		const invoice = (suffix: string) => ({
			invoiceNumber: `E2E-REQ-${STAMP}-${suffix}`,
			invoiceDate: '2026-09-01',
			currency: 'EUR',
			statusCode: 'received',
			administrationId: 'ADM-001',
		})

		// While the requirement is on, the save is refused.
		const refused = await request.post(`${BASE}/SupplierInvoice`, {
			headers: HEADERS,
			data: invoice('before'),
		})
		expect(refused.status()).toBe(422)
		expect(await refused.text()).toContain('Cost Center')

		await page.goto('/index.php/settings/admin/shillinq#required-fields')
		const section = page.getByTestId('admin-section-required-fields')
		await expect(section).toBeVisible({ timeout: 30_000 })
		const row = section
			.getByTestId('cn-toggle-table')
			.getByTestId(`cn-toggle-table-row-${requirementId}`)
		await expect(row).toBeVisible({ timeout: 30_000 })
		const toggle = row.getByRole('switch')
		await expect(toggle).toBeChecked()

		const written = page.waitForResponse(
			(r) =>
				['PUT', 'PATCH', 'POST'].includes(r.request().method())
				&& r.url().includes(`FieldRequirement/${requirementId}`),
		)
		await row.locator('.checkbox-radio-switch__content').click()
		expect((await written).status()).toBeLessThan(300)
		await expect(toggle).not.toBeChecked()

		// Now the same invoice is saved.
		const saved = await request.post(`${BASE}/SupplierInvoice`, {
			headers: HEADERS,
			data: invoice('after'),
		})
		expect(saved.status(), await saved.text()).toBeLessThan(300)
		const body = await saved.json()
		invoiceIds.push(String(body.id ?? body['@self']?.id))

		// The requirement and its reason are kept, switched off.
		const kept = await request.get(`${BASE}/FieldRequirement/${requirementId}`, {
			headers: HEADERS,
		})
		const requirement = await kept.json()
		expect(requirement.enabled).toBe(false)
		expect(requirement.reason).toBe(REASON)
		expect(requirement.lifecycleState).toBe('active')
	})
})
