/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the Treasury Accounts page (REQ-SCHATKIST-009).
 *
 * An operator opens Governance > Treasury Accounts and sees the accounts of the
 * register with their number, IBAN, name, master-list status and lifecycle
 * state. Each test creates its account with a unique number and removes it
 * afterwards.
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md#REQ-SCHATKIST-009
 *
 * @e2e bookkeeping-schatkistbankieren::treasury-account-index-lists-accounts-with-compliance-status
 */

import { expect, test } from '@playwright/test'

const INDEX = '/index.php/apps/shillinq/governance/treasury-accounts'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq/TreasuryAccount'
const HEADERS = { 'OCS-APIRequest': 'true' }
const STAMP = Date.now()

test.describe('the Treasury Accounts page', () => {
	const accountNumber = `TA-E2E-${STAMP}`
	let id = ''

	test.setTimeout(120_000)

	test.afterEach(async ({ request }) => {
		if (id) {
			await request.delete(`${OBJECTS}/${id}`, { headers: HEADERS })
			id = ''
		}
	})

	test('lists a stored account with its IBAN, name, master-list status and lifecycle state', async ({
		page,
		request,
	}) => {
		const created = await request.post(OBJECTS, {
			headers: HEADERS,
			data: {
				accountNumber,
				iban: 'NL91ABNA0417164300',
				accountName: `Schatkist E2E ${STAMP}`,
				complianceClassification: 'master-list',
				masterListStatus: 'pending-review',
				administrationId: 'ADM-001',
				requiresApproval: false,
				approvalStatus: 'not-required',
				lifecycleState: 'draft',
			},
		})
		expect(created.ok(), await created.text()).toBeTruthy()
		id = (await created.json()).id as string

		await page.goto(INDEX)
		const row = page.getByRole('row', { name: new RegExp(accountNumber) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText('NL91ABNA0417164300')
		await expect(row).toContainText(`Schatkist E2E ${STAMP}`)
		await expect(row).toContainText('pending-review')
		await expect(row).toContainText('draft')
	})
})
