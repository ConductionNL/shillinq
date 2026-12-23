/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dunning records in the browser (bookkeeping-credit-control-dunning,
 * REQ-CCD-001 and REQ-CCD-002): what a credit controller reads on the
 * Dunning runs and Customer overrides pages.
 *
 *   1. an executed stage-3 run shows its evidence on its detail page: stage,
 *      channel, the 14-day letter text, the PDF hash and the delivery status;
 *   2. a government customer's override is listed with its reason;
 *   3. a written-off invoice's page shows the art. 29 OB reason, the VAT
 *      recovery, the GL posting and the BTW return period.
 *
 * The records are made in the register through OpenRegister's object API, as
 * the job writes them; the assertions are on what the page shows.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * @e2e bookkeeping-credit-control-dunning::stage-3-dunning-run-captures-14-dagen-brief-evidence
 * @e2e bookkeeping-credit-control-dunning::overheid-klant-gets-extended-term-ladder-via-override
 * @e2e bookkeeping-credit-control-dunning::write-off-creates-gl-posting-btw-teruggaaf-prep
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/index.php/apps/shillinq'
const ADMINISTRATION = 'ADM-001'
const LETTER = `Dit is uw 14-dagenbrief ${UNIQUE_PREFIX}: betaal binnen veertien dagen, anders volgen incassokosten (art. 6:96 BW).`
const OVERRIDE_REASON = `Wet betalingstermijnen overheid — 30-dagensbetaaltermijn ${UNIQUE_PREFIX}`

/** The days a ladder's stages fire on. */
const STAGES = [0, 30, 60, 90].map((days, index) => ({
	nr: index + 1,
	daysAfterExpiryDate: days,
	name: `Stage ${index + 1}`,
	channel: 'EMAIL',
}))

/**
 * Close the first-run wizard or support dialog when one is open.
 *
 * @param page The page.
 */
async function dismissDialogs(page: Page): Promise<void> {
	const dialog = page.getByRole('dialog')
	if (
		await dialog
			.first()
			.isVisible()
			.catch(() => false)
	) {
		await page.keyboard.press('Escape').catch(() => {})
		await dialog
			.first()
			.waitFor({ state: 'hidden', timeout: 4_000 })
			.catch(() => {})
	}
}

test.describe('dunning runs and customer overrides in the browser', () => {
	let or: OrFixtures

	test.beforeEach(async ({ request }) => {
		or = new OrFixtures(request)
		const missing = await or.missingSchema([
			'DunningLadder',
			'DunningRun',
			'KlantLadderOverride',
			'OninbaarAfschrijving',
		])
		test.skip(missing !== null, `the shillinq register lacks ${missing}`)
	})

	test.afterEach(async () => {
		await or?.cleanup()
	})

	/**
	 * A ladder and an executed stage-3 run on it.
	 */
	async function executedRun(): Promise<{ runId: string; ladderId: string }> {
		const ladder = await or.create('DunningLadder', {
			name: `Standard ladder ${UNIQUE_PREFIX}`,
			customerGroup: 'DEFAULT',
			stages: STAGES,
			actief: true,
			administrationId: ADMINISTRATION,
			lifecycleState: 'active',
		})
		const run = await or.create('DunningRun', {
			invoiceId: `INV-${UNIQUE_PREFIX}`,
			ladderId: ladder.id,
			stageNr: 3,
			executedOn: new Date().toISOString(),
			channel: 'eMAILPostRegistration',
			recipientEmail: 'debiteur@example.org',
			recipientName: 'Debiteur B.V.',
			templateId: `tpl-${UNIQUE_PREFIX}`,
			renderedSubject: `Laatste aanmaning ${UNIQUE_PREFIX}`,
			renderedBody: LETTER,
			renderedPdfHash: 'a3f5c0de'.repeat(8),
			deliveryStatus: 'DELIVERED',
			postageStatus: {
				barcode: `3SDEVC${UNIQUE_PREFIX}`,
				deliveredAt: new Date().toISOString(),
			},
			invoiceAmount: 8400,
			administrationId: ADMINISTRATION,
			lifecycleState: 'executed',
		})
		return { runId: run.id, ladderId: ladder.id }
	}

	// @e2e bookkeeping-credit-control-dunning::stage-3-dunning-run-captures-14-dagen-brief-evidence
	test('an executed stage-3 run shows its letter text, PDF hash and delivery on its page', async ({
		page,
	}) => {
		const { runId } = await executedRun()

		await page.goto(`${APP}/bookkeeping/dunning/runs/${runId}`)
		await dismissDialogs(page)

		const main = page.locator('main')
		await expect(main.getByText(LETTER).first()).toBeVisible({ timeout: 30_000 })
		await expect(
			main.getByText(`Laatste aanmaning ${UNIQUE_PREFIX}`).first(),
		).toBeVisible()
		await expect(main.getByText('a3f5c0de'.repeat(8)).first()).toBeVisible()
		await expect(main.getByText('DELIVERED').first()).toBeVisible()
		await expect(main.getByText('eMAILPostRegistration').first()).toBeVisible()
	})

	// @e2e bookkeeping-credit-control-dunning::overheid-klant-gets-extended-term-ladder-via-override
	test('a government customer override is listed with its reason', async ({
		page,
	}) => {
		const ladder = await or.create('DunningLadder', {
			name: `Government ladder ${UNIQUE_PREFIX}`,
			customerGroup: 'GOVERNMENT',
			stages: STAGES,
			actief: true,
			administrationId: ADMINISTRATION,
			lifecycleState: 'active',
		})
		const override = await or.create('KlantLadderOverride', {
			customerId: `Gemeente Amsterdam ${UNIQUE_PREFIX}`,
			baseLadderId: ladder.id,
			overrides: { stageDays: [0, 30, 60, 90] },
			reason: OVERRIDE_REASON,
			createdBy: 'admin',
			approvedBy: 'admin',
			administrationId: ADMINISTRATION,
			lifecycleState: 'active',
		})

		await page.goto(`${APP}/bookkeeping/dunning/overrides`)
		await dismissDialogs(page)
		await page.getByRole('searchbox').first().fill(UNIQUE_PREFIX)
		const row = page
			.getByRole('row')
			.filter({ hasText: `Gemeente Amsterdam ${UNIQUE_PREFIX}` })
		await expect(row.first()).toBeVisible({ timeout: 30_000 })
		await expect(row.first()).toContainText('active')

		await page.goto(`${APP}/bookkeeping/dunning/overrides/${override.id}`)
		await dismissDialogs(page)
		await expect(
			page.locator('main').getByText(OVERRIDE_REASON).first(),
		).toBeVisible({ timeout: 30_000 })
	})

	// @e2e bookkeeping-credit-control-dunning::write-off-creates-gl-posting-btw-teruggaaf-prep
	test('a written-off invoice shows its art. 29 OB reason, VAT recovery, GL posting and BTW period', async ({
		page,
	}) => {
		const reason = `Faillissement vonnis 2026-04-12 ${UNIQUE_PREFIX}`
		const writeOff = await or.create('OninbaarAfschrijving', {
			invoiceId: `INV-${UNIQUE_PREFIX}`,
			principalDepreciated: 3318,
			vatAmount: 882,
			art29OBDeclaration: reason,
			entryId: `JE-${UNIQUE_PREFIX}`,
			vatTaxReturnPeriod: `2026-Q4 ${UNIQUE_PREFIX}`,
			administrationId: ADMINISTRATION,
			lifecycleState: 'posted',
		})

		await page.goto(`${APP}/bookkeeping/dunning/oninbaar/${writeOff.id}`)
		await dismissDialogs(page)
		const main = page.locator('main')
		await expect(main.getByText(reason).first()).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText('882').first()).toBeVisible()
		await expect(main.getByText(`JE-${UNIQUE_PREFIX}`).first()).toBeVisible()
		await expect(
			main.getByText(`2026-Q4 ${UNIQUE_PREFIX}`).first(),
		).toBeVisible()
		await expect(main.getByText('posted').first()).toBeVisible()
	})
})
