/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Corporate tax tab refuses reminder days that are not days: the form
 * marks the field and sends nothing, the server answers 400 when the value
 * reaches it anyway, and the stored days stay as they were
 * (app-administration, "The admin page is one shell with tabs").
 *
 * @e2e app-administration::days-that-are-not-days-are-refused
 *
 * @spec openspec/specs/app-administration/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'

const SETTINGS = '/index.php/apps/shillinq/api/settings'
const FIELD = 'Reminder days before a deadline'

/**
 * The stored reminder days, as the settings endpoint answers them.
 *
 * @param api The admin's API context.
 * @return The stored value.
 */
async function storedDays(api: APIRequestContext): Promise<string> {
	const res = await api.get(SETTINGS)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const config = body.config ?? body.data?.config ?? body
	return String(config.vpb_reminder_days ?? '')
}

let api: APIRequestContext

test.beforeAll(async ({ baseURL }) => {
	const user = process.env.NC_ADMIN_USER ?? 'admin'
	const pass = process.env.NC_ADMIN_PASSWORD ?? 'admin'
	api = await request.newContext({
		baseURL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${pass}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
})

test.afterAll(async () => {
	await api?.dispose()
})

test('reminder days "7,next week" are refused and nothing is stored', async ({
	page,
}) => {
	await page.goto('/index.php/settings/admin/shillinq#vpb')
	const section = page.getByTestId('admin-section-vpb')
	await expect(section).toBeVisible({ timeout: 30_000 })

	// GIVEN a known stored value.
	const given = await api.put(SETTINGS, {
		data: { vpb_reminder_days: '14,3' },
	})
	expect(given.status(), await given.text()).toBe(200)
	expect(await storedDays(api)).toBe('14,3')
	await page.reload()
	await expect(section.getByLabel(FIELD)).toHaveValue('14,3', { timeout: 30_000 })

	// WHEN the administrator saves "7,next week".
	const writes: string[] = []
	page.on('request', (req) => {
		if (
			['PUT', 'POST'].includes(req.method())
			&& req.url().includes('/apps/shillinq/api/settings')
		) {
			writes.push(`${req.method()} ${req.url()}`)
		}
	})
	await section.getByLabel(FIELD).fill('7,next week')
	await section.getByTestId('cn-settings-fields-save').click()

	// THEN the form refuses it with the reason, and sends nothing.
	await expect(section).toContainText(
		'Use whole numbers of days separated by commas, such as 7,1',
	)
	expect(writes).toEqual([])

	// The server refuses the same value when it is sent past the form.
	const refused = await api.put(SETTINGS, {
		data: { vpb_reminder_days: '7,next week' },
	})
	expect(refused.status()).toBe(400)
	expect((await refused.json()).success).toBe(false)

	// Nothing was stored.
	expect(await storedDays(api)).toBe('14,3')
	await page.reload()
	await expect(section.getByLabel(FIELD)).toHaveValue('14,3', { timeout: 30_000 })
})
