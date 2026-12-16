/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * bookkeeping-sepa-direct-debit, REQ-SDD-001: a bookkeeper registers a SEPA
 * mandate through the "Add SEPA Mandate" form. A consumer mandate under CORE
 * is stored active with the supplied reference; a B2B mandate for a consumer
 * account is refused on activation and stays pending. The page names the failed
 * check generically, not the rulebook's sdd.mandate.scheme.mismatch code, and a
 * duplicate reference is accepted on create, so those two scenarios are not
 * marked here.
 *
 * The run registers its mandates under the signed-in user's active
 * administration and removes them afterwards. The target comes from PLAYWRIGHT_BASE_URL
 * (base-url.ts, through playwright.config.ts); there is no localhost default.
 *
 * @e2e bookkeeping-sepa-direct-debit::core-mandate-for-consumer-is-accepted
 */
import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const STAMP = Date.now()

/** What this run created, as schema and id, removed in reverse order. */
const created: Array<{ schema: string; id: string }> = []

/**
 * Call a route from inside the page, carrying the session and its token.
 *
 * @param page   The page to run in.
 * @param method The HTTP verb.
 * @param url    The url.
 * @param body   The request body, for a write.
 *
 * @return The status and the parsed body.
 */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: Record<string, unknown>,
): Promise<{ status: number; body: Record<string, unknown> }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let parsed: Record<string, unknown>
			try {
				parsed = JSON.parse(text)
			} catch {
				parsed = { raw: text.slice(0, 300) }
			}
			return { status: res.status, body: parsed }
		},
		{ method, url, body },
	)
}

/**
 * The id of an object answer.
 *
 * @param body The answer.
 *
 * @return The id, or ''.
 */
function idOf(body: Record<string, unknown> | undefined): string {
	return String(
		body?.id
			?? (body?.['@self'] as Record<string, unknown> | undefined)?.id
			?? '',
	)
}

/**
 * Open the app at a route and wait for it, past a first-run wizard.
 *
 * @param page  The page.
 * @param route The app route, from the app root.
 *
 * @return Resolves once the page has loaded.
 */
async function open(page: Page, route = '/'): Promise<void> {
	await page.goto(`${APP}${route}`)
	await page.waitForLoadState('domcontentloaded')
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 4_000 }).catch(() => {})
	}
}

/**
 * Run an action of the detail page's header: its own button when the header
 * shows one, otherwise the entry in the header's More menu, where the page
 * lists its lifecycle transitions and handler actions.
 *
 * @param page The page, on a detail route.
 * @param name The action's label.
 *
 * @return Resolves once the action was clicked.
 */
async function headerAction(page: Page, name: string): Promise<void> {
	const detail = page.getByTestId('cn-detail-page')
	await expect(detail).toBeVisible({ timeout: 30_000 })
	const button = detail.getByRole('button', { name, exact: true })
	if (await button.isVisible().catch(() => false)) {
		await button.click()
		return
	}
	await detail
		.getByRole('button', { name: /^more$/i })
		.first()
		.click()
	await page.getByRole('menuitem', { name }).click()
}

/**
 * Pick an option of a select field of the open form.
 *
 * @param page  The page.
 * @param field The field key (the form input's cn-form-<key> id).
 * @param label The option's visible text.
 *
 * @return Resolves once the option was chosen.
 */
async function choose(page: Page, field: string, label: string): Promise<void> {
	await page.locator(`#cn-form-${field}`).click()
	await page.getByRole('option', { name: label, exact: true }).click()
}

/**
 * Fill and submit the "Add SEPA Mandate" form.
 *
 * @param page   The page, on the mandates index.
 * @param values The mandate: reference, scheme and debtor account type.
 *
 * @return The form dialog.
 */
async function submitMandate(
	page: Page,
	values: {
		reference: string
		scheme: string
		accountType: string
		status?: string
	},
): Promise<Locator> {
	await page.getByTestId('cn-cta-primary').click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible()
	await expect(dialog.getByText('Create SEPA Mandate').first()).toBeVisible()
	await page.locator('#cn-form-mandateReference').fill(values.reference)
	await page.locator('#cn-form-creditorIdentifier').fill('NL98ZZZ999999999999')
	await page.locator('#cn-form-debtorName').fill('J. de Vries')
	await page.locator('#cn-form-debtorIban').fill('NL91ABNA0417164300')
	await page.locator('#cn-form-signedBy').fill('J. de Vries')
	await page.locator('#cn-form-signedAt').fill('2026-05-10')
	await choose(page, 'scheme', values.scheme)
	await choose(page, 'type', 'recurring')
	await choose(page, 'debtorAccountType', values.accountType)
	await choose(page, 'status', values.status ?? 'active')
	await dialog.getByRole('button', { name: 'Create', exact: true }).click()
	return dialog
}

/**
 * The stored mandates with a reference.
 *
 * @param page      The page.
 * @param reference The mandate reference.
 *
 * @return The matching objects.
 */
async function mandatesWith(
	page: Page,
	reference: string,
): Promise<Array<Record<string, unknown>>> {
	const res = await api(
		page,
		'GET',
		`${OBJECTS}/SepaMandate?mandateReference=${encodeURIComponent(reference)}&_limit=10`,
	)
	return (res.body.results ?? []) as Array<Record<string, unknown>>
}

test.describe('Registering a SEPA mandate', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	const reference = `MAND-${STAMP}`

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await open(page)
		for (const row of await mandatesWith(page, reference)) {
			created.push({ schema: 'SepaMandate', id: idOf(row) })
		}
		for (const { schema, id } of created.reverse()) {
			if (id !== '') {
				await api(page, 'DELETE', `${OBJECTS}/${schema}/${id}`)
			}
		}
		await page.close()
	})

	test('a CORE mandate for a consumer is stored active under the given reference', async ({
		page,
	}) => {
		await open(page, '/bookkeeping/sepa-mandates')
		await submitMandate(page, {
			reference,
			scheme: 'CORE',
			accountType: 'consumer',
		})

		await expect
			.poll(async () => (await mandatesWith(page, reference)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [stored] = await mandatesWith(page, reference)
		expect(stored.status).toBe('active')
		expect(stored.scheme).toBe('CORE')
		expect(stored.mandateReference).toBe(reference)
		await expect(page.getByText(reference, { exact: true })).toBeVisible()
	})

	test('a B2B mandate for a consumer account cannot be activated and stays pending', async ({
		page,
	}) => {
		const b2bReference = `${reference}-B2B`
		await open(page, '/bookkeeping/sepa-mandates')
		await submitMandate(page, {
			reference: b2bReference,
			scheme: 'B2B',
			accountType: 'consumer',
			status: 'pending',
		})
		await expect
			.poll(async () => (await mandatesWith(page, b2bReference)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [stored] = await mandatesWith(page, b2bReference)

		await open(page, `/bookkeeping/sepa-mandates/${idOf(stored)}`)
		await headerAction(page, 'Activate mandate')
		const confirm = page
			.getByRole('dialog')
			.getByRole('button', { name: /Activate mandate|Confirm/ })
		if (await confirm.isVisible({ timeout: 3_000 }).catch(() => false)) {
			await confirm.click()
		}
		await expect(page.getByTestId('cn-lifecycle-actions-error')).toContainText(
			'This step is not allowed',
			{ timeout: 30_000 },
		)
		const [after] = await mandatesWith(page, b2bReference)
		expect(after.status).toBe('pending')
	})
})
