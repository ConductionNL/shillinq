/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * shillinq's dialogs on the nextcloud-vue dialog shell (CnDialog): one form
 * dialog and one confirm dialog, both on the Inventory lots index. The shell
 * draws the title in its own header with the close button on that line,
 * labels the dialog by the title alone, and puts Cancel first and the primary
 * last in the footer; the delete confirm's primary carries the error fill.
 *
 * The lot is made through the form itself, with a stamp in its number, and
 * deleted through the confirm, so the spec leaves nothing behind. The list
 * shows the active administration's lots only and the form does not fill that
 * in by itself, so the spec reads it from the list's own request and enters it.
 */

import { expect, test } from '@playwright/test'

const LOT = `DS-${Date.now()}`

/**
 * The open dialog, waited for.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<import('@playwright/test').Locator>} The dialog.
 */
async function openDialog(page) {
	const dialog = page.getByRole('dialog').last()
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

/**
 * Assert the shell's header on an open dialog.
 *
 * @param {import('@playwright/test').Locator} dialog The dialog.
 * @param {string} title The title the dialog shows.
 * @return {Promise<void>} Resolves once checked.
 */
async function expectShell(dialog, title) {
	const heading = dialog.getByTestId('cn-dialog-title')
	await expect(heading).toHaveText(title)
	await expect(dialog).toHaveAccessibleName(title)
	await expect(dialog.getByTestId('cn-dialog-header')).toHaveCount(1)

	const titleBox = await heading.boundingBox()
	const closeBox = await dialog.locator('.cn-dialog-header__close').boundingBox()
	expect(titleBox && closeBox).toBeTruthy()
	const titleMiddle = titleBox.y + titleBox.height / 2
	expect(closeBox.y).toBeLessThan(titleMiddle)
	expect(closeBox.y + closeBox.height).toBeGreaterThan(titleMiddle)
	expect(closeBox.x).toBeGreaterThan(titleBox.x + titleBox.width)
}

/**
 * The first and the last footer button, by label: Cancel and the primary.
 * A form dialog may show a hint between them naming the fields still empty.
 *
 * @param {import('@playwright/test').Locator} dialog The dialog.
 * @return {Promise<string[]>} Their labels.
 */
async function footerEnds(dialog) {
	const labels = await dialog.locator('.dialog__actions button').allInnerTexts()
	const shown = labels.map((label) => label.trim()).filter((label) => label !== '')
	return [shown[0], shown[shown.length - 1]]
}

test.describe('dialog shell: a form dialog and a confirm dialog in shillinq', () => {
	test('the create form and the delete confirm are drawn by the shell', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.setViewportSize({ width: 1440, height: 1000 })
		const listed = page.waitForRequest((req) =>
			/\/objects\/shillinq\/InventoryLot\?/.test(req.url()),
		)
		await page.goto('/index.php/apps/shillinq/inventory/lots')
		const administration =
			new URL((await listed).url()).searchParams.get('administrationId') ?? ''

		// Form dialog: a new inventory lot.
		await page
			.locator('#content-vue')
			.getByRole('button', { name: 'Add Inventory Lot' })
			.click()
		let dialog = await openDialog(page)
		await expectShell(dialog, 'Create Inventory Lot')
		expect(await footerEnds(dialog)).toEqual(['Cancel', 'Create'])
		await dialog.getByLabel('Lot Number').first().fill(LOT)
		await dialog.getByLabel('Product ID').first().fill('dialog-shell-product')
		await dialog.getByLabel('Quantity').first().fill('5')
		if (administration !== '') {
			await dialog
				.getByLabel(/^Administration ID/)
				.first()
				.fill(administration)
		}
		await dialog
			.locator('.dialog__actions button')
			.filter({ hasText: 'Create' })
			.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })
		const row = page.locator('tbody tr').filter({ hasText: LOT })
		await expect(row).toHaveCount(1, { timeout: 20_000 })

		// Confirm dialog: delete it.
		await row
			.getByRole('button', { name: /^Actions/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		dialog = await openDialog(page)
		await expectShell(dialog, 'Delete item')
		expect(await footerEnds(dialog)).toEqual(['Cancel', 'Delete'])
		const confirm = dialog
			.locator('.dialog__actions button')
			.filter({ hasText: 'Delete' })
		await expect(confirm).toHaveClass(/button-vue--(error|danger)/)
		await confirm.click()
		await expect(row).toHaveCount(0, { timeout: 20_000 })
	})
})
