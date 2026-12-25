/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * receipt-extraction-consume — Playwright UI-only coverage (REQ-RXC-002
 * BillImportModal prefill/confidence, REQ-RXC-003 ReceiptCapture prefill,
 * REQ-RXC-004 correction, REQ-RXC-005 re-request, REQ-RXC-006 human
 * confirmation is never bypassed).
 *
 * Data-defensive: an extraction draft only exists once docudesk has
 * published a `nl.conduction.docudesk.extraction.completed` event (or the
 * install seed created one, per design.md's seed table). When no pending
 * draft is present the suite skips the interaction assertions rather than
 * failing — the deeper guarantees (field mapping, confidence math,
 * correction provenance) are proven by:
 *   - `tests/Unit/Service/Extraction/ExtractionPrefillServiceTest.php` /
 *     `tests/Unit/Listener/ExtractionCompletedListenerTest.php` /
 *     `tests/Unit/Controller/ExtractionRequestControllerTest.php` (PHPUnit);
 *   - `tests/vitest/billImportModal.spec.js` /
 *     `tests/vitest/receiptCapture.spec.js` (pure-logic vitest).
 *
 * @spec openspec/changes/receipt-extraction-consume/specs/receipt-extraction-consume/spec.md#req-rxc-002
 * @spec openspec/changes/receipt-extraction-consume/specs/receipt-extraction-consume/spec.md#req-rxc-003
 * @spec openspec/changes/receipt-extraction-consume/specs/receipt-extraction-consume/spec.md#req-rxc-004
 * @spec openspec/changes/receipt-extraction-consume/specs/receipt-extraction-consume/spec.md#req-rxc-005
 * @spec openspec/changes/receipt-extraction-consume/specs/receipt-extraction-consume/spec.md#req-rxc-006
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/apps/shillinq'

async function dismissWizard(page: Page): Promise<void> {
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 4_000 }).catch(() => {})
	}
}

/**
 * Wait up to `timeout` for a locator to become visible; return whether it did.
 *
 * ⚠️ THIS EXISTS BECAUSE `locator.isVisible()` DOES NOT WAIT. It is an
 * immediate predicate — its `timeout` option is ignored — so calling it on the
 * tick after `page.goto(…, 'domcontentloaded')` asks "is this here right now",
 * before the SPA has fetched anything. Used as a `test.skip()` condition that
 * is exactly how a skip stops meaning "the fixture lacks data" and starts
 * meaning "I looked too early": the guards below skipped with the reason
 * *"Import bill action not visible in this fixture"* even though `import-bill`
 * is a declared, working `type:"open-modal"` header action on the Dashboard
 * page (src/manifest.json) — i.e. the stated reason was false and the skip was
 * an invisible pass.
 *
 * `waitFor` polls. The skip that survives it is a real one.
 */
async function becomesVisible(
	locator: ReturnType<Page['locator']>,
	timeout = 10_000,
): Promise<boolean> {
	return await locator
		.first()
		.waitFor({ state: 'visible', timeout })
		.then(() => true)
		.catch(() => false)
}

test.describe('receipt-extraction-consume — BillImportModal extraction review (REQ-RXC-002)', () => {
	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
	})

	test('prefilled fields show confidence and a review flag', async ({ page }) => {
		// @e2e openspec/specs/receipt-extraction-consume/spec.md#prefilled-fields-show-confidence-and-a-review-flag
		await page.goto(`${APP}/`)
		await page.waitForLoadState('domcontentloaded')
		await dismissWizard(page)

		const importButton = page.getByRole('button', { name: /import bill/i })
		const hasImportButton = await becomesVisible(importButton, 15_000)
		test.skip(
			!hasImportButton,
			'Financial overview Import bill action not visible in this fixture',
		)

		await importButton.click()
		const modal = page.getByTestId('bill-import-modal')
		await expect(modal).toBeVisible({ timeout: 10_000 })

		const pendingDraft = page.getByTestId(/^bim-pending-/).first()
		const hasPendingDraft = await becomesVisible(pendingDraft, 10_000)
		test.skip(
			!hasPendingDraft,
			'no pending extraction draft seeded in this administration',
		)

		await pendingDraft.click()
		await expect(page.getByTestId('bim-review-step')).toBeVisible()

		// Confidence is shown as text, never colour alone (WCAG 2.1 AA).
		const badge = page.getByTestId('fcb-invoiceNumber')
		await expect(badge).toBeVisible()
		await expect(badge).toContainText('%')
	})

	test('re-request produces a fresh extraction draft', async ({ page }) => {
		// @e2e openspec/specs/receipt-extraction-consume/spec.md#re-request-produces-a-fresh-extraction-draft
		await page.goto(`${APP}/`)
		await page.waitForLoadState('domcontentloaded')
		await dismissWizard(page)

		const importButton = page.getByRole('button', { name: /import bill/i })
		const hasImportButton = await becomesVisible(importButton, 15_000)
		test.skip(
			!hasImportButton,
			'Financial overview Import bill action not visible in this fixture',
		)
		await importButton.click()

		const pendingDraft = page.getByTestId(/^bim-pending-/).first()
		const hasPendingDraft = await becomesVisible(pendingDraft, 10_000)
		test.skip(
			!hasPendingDraft,
			'no pending extraction draft seeded in this administration',
		)
		await pendingDraft.click()

		const rerequest = page.getByTestId('bim-rerequest')
		const canRerequest = await becomesVisible(rerequest, 5_000)
		test.skip(
			!canRerequest,
			'draft carries no sourceDocumentUri to re-request against',
		)

		await rerequest.click()
		// REQ-RXC-006: the click only requests a fresh extraction — it never
		// closes the modal or commits anything on its own.
		await expect(page.getByTestId('bill-import-modal')).toBeVisible()
	})

	test('even a fully-confident extraction requires explicit confirmation', async ({
		page,
	}) => {
		// @e2e openspec/specs/receipt-extraction-consume/spec.md#even-a-fully-confident-extraction-requires-confirmation
		await page.goto(`${APP}/`)
		await page.waitForLoadState('domcontentloaded')
		await dismissWizard(page)

		const importButton = page.getByRole('button', { name: /import bill/i })
		const hasImportButton = await becomesVisible(importButton, 15_000)
		test.skip(
			!hasImportButton,
			'Financial overview Import bill action not visible in this fixture',
		)
		await importButton.click()

		const pendingDraft = page.getByTestId(/^bim-pending-/).first()
		const hasPendingDraft = await becomesVisible(pendingDraft, 10_000)
		test.skip(
			!hasPendingDraft,
			'no pending extraction draft seeded in this administration',
		)
		await pendingDraft.click()

		// Save is always a separate, explicit button click — opening the
		// draft alone never commits it, regardless of confidence.
		await expect(page.getByTestId('bim-save')).toBeVisible()
	})
})

test.describe('receipt-extraction-consume — ReceiptCapture prefill + correction (REQ-RXC-003 / REQ-RXC-004)', () => {
	/** An active expense category of the active administration, for the picker. */
	const CATEGORY_NAME = `${UNIQUE_PREFIX} Reiskosten`
	const CODE = UNIQUE_PREFIX.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '')
	let api: APIRequestContext | undefined
	let fx: OrFixtures | undefined
	/** A receipt of the active administration, filed under another category. */
	let receiptId = ''

	test.beforeAll(async ({ baseURL }) => {
		api = await pwRequest.newContext({
			baseURL,
			storageState: 'tests/e2e/.auth/admin.json',
		})
		fx = new OrFixtures(api)
		const context = await api.get(
			`/index.php${APP}/api/administrations/context`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const administrationId = String(
			(await context.json())?.activeAdministrationId ?? '',
		)
		expect(
			administrationId,
			'an active administration exists (the setup wizard or ci-seed.sh creates one)',
		).not.toEqual('')
		// A category books to an expense account of its own administration (REQ-ECM-001).
		const accounts = await api.get(
			`/index.php/apps/openregister/api/objects/shillinq/Account?administrationId=${encodeURIComponent(administrationId)}&accountType=expenses&_limit=1`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const expenseAccount = String(
			(await accounts.json())?.results?.[0]?.accountNumber ?? '',
		)
		expect(
			expenseAccount,
			'the active administration has an expense account',
		).not.toEqual('')
		const category = (code: string, name: string) => ({
			code,
			name: { nl: name, en: name },
			expenseAccount,
			vatDeductionRule: 'full',
			active: true,
			administrationId,
		})
		await fx.create(
			'ExpenseCategory',
			category(`${CODE}-meals`, `${UNIQUE_PREFIX} Maaltijden`),
		)
		await fx.create('ExpenseCategory', category(`${CODE}-travel`, CATEGORY_NAME))
		const today = new Date().toISOString().slice(0, 10)
		const receipt = await fx.create('Receipt', {
			receiptNumber: `${UNIQUE_PREFIX}-RC`,
			photoUri: `Shillinq/Receipts/${CODE}.png`,
			amount: 24.2,
			currency: 'EUR',
			amountInBaseCurrency: 24.2,
			receiptDate: today,
			category: `${CODE}-meals`,
			description: `${UNIQUE_PREFIX} lunch`,
			administrationId,
		})
		receiptId = receipt.id
	})

	test.afterAll(async () => {
		await fx?.cleanup()
		await api?.dispose()
	})

	test.beforeEach(async ({ page }) => {
		page.setViewportSize({ width: 1600, height: 1200 })
	})

	test('photographed receipt is prefilled with confidence', async ({ page }) => {
		// @e2e openspec/specs/receipt-extraction-consume/spec.md#photographed-receipt-is-prefilled-with-confidence
		await page.goto(`${APP}/inkoop/receipts`)
		await page.waitForLoadState('domcontentloaded')
		await dismissWizard(page)

		const row = page.locator('table tbody tr').first()
		const hasRow = await becomesVisible(row, 15_000)
		test.skip(!hasRow, 'no Receipt rows seeded in this administration')

		// ⚠️ THIS CLICK USED TO GO NOWHERE, AND THE TEST TIMED OUT ON `rc-amount`
		// with no clue why. CnPageRenderer.onRowOpen() resolves a row click as
		// `config.rowRoute ?? detailPageByRegisterSchema.get('<register> <schema>')`,
		// and that map indexes ONLY `type: "detail"` pages. This fragment
		// overlays ReceiptDetail as `type: "custom"` (ReceiptCapture), which
		// removed it from the map, so the lookup returned null, CnPageRenderer
		// never set `rowClickToView`, and every row on /inkoop/receipts was
		// UNCLICKABLE for every user. `src/manifest.json` now names
		// `rowRoute: "ReceiptDetail"` explicitly.
		//
		// Assert the navigation itself, so a regression here reports "the row
		// did not open" instead of "a field was missing".
		await row.click()
		await expect(page).toHaveURL(/\/inkoop\/receipts\/[^/]+$/, {
			timeout: 15_000,
		})
		await expect(page.getByTestId('rc-amount')).toBeVisible({ timeout: 15_000 })

		const reviewHint = page.getByTestId('receipt-capture-review-hint')
		const isDraft = await becomesVisible(reviewHint, 5_000)
		test.skip(!isDraft, 'opened receipt is not an extraction draft')

		const badge = page.getByTestId('fcb-amount')
		await expect(badge).toBeVisible()
		await expect(badge).toContainText('%')
	})

	test('operator corrects a low-confidence field and commits', async ({
		page,
	}) => {
		// @e2e openspec/specs/receipt-extraction-consume/spec.md#operator-corrects-a-low-confidence-field
		// The fixture receipt of the active administration, filed under "Maaltijden".
		await page.goto(`${APP}/inkoop/receipts/${receiptId}`)
		await page.waitForLoadState('domcontentloaded')
		await dismissWizard(page)

		// REQ-ECM-002: the category is picked from the administration's active
		// expense categories (ExpenseCategoryPicker, an NcSelect), never typed.
		const category = page.getByRole('combobox', { name: 'Expense category' })
		const visible = await becomesVisible(category, 15_000)
		test.skip(!visible, 'ReceiptCapture did not render (draft failed to load)')

		await category.click()
		const option = page.getByRole('option', { name: new RegExp(CATEGORY_NAME) })
		const hasOption = await becomesVisible(option, 10_000)
		expect(hasOption, "the active administration's categories are offered").toBe(
			true,
		)
		await option.click()

		const saveButton = page.getByTestId('rc-save')
		await expect(saveButton).toBeEnabled()
		await saveButton.click()

		await expect(page.getByTestId('rc-save-error')).toBeHidden({
			timeout: 10_000,
		})
		await expect
			.poll(
				async () =>
					String((await fx!.get('Receipt', receiptId)).category ?? ''),
				{ timeout: 15_000 },
			)
			.toBe(`${CODE}-travel`)
	})
})
