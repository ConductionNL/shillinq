/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contract repository in Dutch (contract-lifecycle-management REQ-CLM-009):
 * a reader whose Nextcloud language is nl sees the page's English source keys
 * resolved to their Dutch catalogue values.
 *
 * The admin's language is set to nl over the provisioning API for this test
 * and put back to en in a `finally`, so the run leaves the account as it was.
 * One contract in the CI seed's administration makes the table render its
 * column headers.
 *
 * @e2e contract-lifecycle-management::dutch-ui-renders-translated-strings-from-english-keys
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/index.php/apps/shillinq'

/**
 * Set the admin's Nextcloud language over the provisioning API.
 *
 * @param request The admin's request context.
 * @param language The language code.
 */
async function setLanguage(
	request: APIRequestContext,
	language: string,
): Promise<void> {
	const res = await request.put('/ocs/v2.php/cloud/users/admin', {
		headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		form: { key: 'language', value: language },
	})
	expect(res.status(), await res.text()).toBe(200)
}

test.describe('the contract repository in Dutch', () => {
	// @e2e contract-lifecycle-management::dutch-ui-renders-translated-strings-from-english-keys
	test("a Dutch reader sees the contract repository's labels in Dutch", async ({
		page,
		request,
	}) => {
		const or = new OrFixtures(request)
		const missing = await or.missingSchema(['Contract'])
		test.skip(missing !== null, `the shillinq register lacks ${missing}`)
		await or.create('Contract', {
			contractNumber: `C-${UNIQUE_PREFIX}-nl`,
			title: `Schoonmaak ${UNIQUE_PREFIX}`,
			contractType: 'service',
			status: 'draft',
			administrationId: 'ADM-001',
		})

		try {
			await setLanguage(request, 'nl')
			await page.goto(`${APP}/contracts`)
			await expect(
				page.getByRole('columnheader', { name: /Contractnr\./ }),
			).toBeVisible({ timeout: 60_000 })
			await expect(
				page.getByRole('columnheader', { name: /Verlengingsbeslisdatum/ }),
			).toBeVisible()
			await expect(
				page.getByRole('columnheader', { name: /Tegenpartij/ }),
			).toBeVisible()
			await expect(
				page.getByRole('columnheader', { name: /Einddatum/ }),
			).toBeVisible()
			// The English source keys do not show.
			await expect(
				page.getByRole('columnheader', { name: /Renewal decision date/ }),
			).toHaveCount(0)
			await expect(
				page.getByRole('columnheader', { name: /Counterparty/ }),
			).toHaveCount(0)
		} finally {
			await setLanguage(request, 'en')
			await or.cleanup()
		}
	})
})
