/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The navigation corrections of shillinq-nav-ia-cleanup, as the menu shows
 * them (REQ-NAVIA-001 and REQ-NAVIA-004/006).
 *
 *  - The JournalEntry leaf reads "Manual Journals" beside "General Ledger".
 *  - A purchase order detail lights up the Purchase Orders leaf and not
 *    Goods Receipts; a goods receipt detail the other way round. Both leaves
 *    can sit in the menu twice (the Purchasing group and All modules), so
 *    every highlighted entry is read, not only the first.
 *  - A direct visit to the Projects route renders that page.
 *
 * The detail routes take a literal id: vue-router mounts the detail page and
 * the menu resolves its active leaf from the route, whether or not the id is
 * a stored object (the pattern of contracts-single-home.spec.ts).
 *
 * @e2e shillinq-nav-ia-cleanup::menu-shows-the-disambiguated-label
 * @e2e shillinq-nav-ia-cleanup::a-purchase-order-detail-lights-up-only-its-own-leaf
 * @e2e shillinq-nav-ia-cleanup::a-goods-receipt-detail-lights-up-only-its-own-leaf
 * @e2e shillinq-nav-ia-cleanup::e2e-verifies-the-ia-corrections
 * @spec openspec/specs/shillinq-nav-ia-cleanup/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP = '/index.php/apps/shillinq'

/**
 * Open a route of the app and wait for its menu.
 *
 * @param page The page.
 * @param path The route under the app.
 */
async function open(page: Page, path: string): Promise<void> {
	await page.goto(`${APP}/${path}`)
	await expect(page.locator('nav .app-navigation-entry').first()).toBeVisible({
		timeout: 60_000,
	})
}

/**
 * The labels of the menu entries that are highlighted.
 *
 * @param page The page.
 * @return One label per highlighted entry.
 */
async function activeLeaves(page: Page): Promise<string[]> {
	const active = page.locator('nav .app-navigation-entry.active')
	await expect(active.first()).toBeVisible({ timeout: 30_000 })
	return (await active.allInnerTexts()).map((text) => text.trim())
}

test.describe('shillinq-nav-ia-cleanup in the menu', () => {
	// @e2e shillinq-nav-ia-cleanup::menu-shows-the-disambiguated-label
	// @e2e shillinq-nav-ia-cleanup::e2e-verifies-the-ia-corrections
	test('the JournalEntry leaf reads "Manual Journals", a distinct entry beside "General Ledger"', async ({
		page,
	}) => {
		await open(page, 'journals')
		const nav = page.locator('nav')
		await expect(
			nav.getByText('Manual Journals', { exact: true }).first(),
		).toBeAttached()
		await expect(
			nav.getByText('General Ledger', { exact: true }).first(),
		).toBeAttached()
		const leaves = await activeLeaves(page)
		expect(
			new Set(leaves),
			'the journals route lights up Manual Journals only',
		).toEqual(new Set(['Manual Journals']))
	})

	// @e2e shillinq-nav-ia-cleanup::a-purchase-order-detail-lights-up-only-its-own-leaf
	// @e2e shillinq-nav-ia-cleanup::e2e-verifies-the-ia-corrections
	test('a purchase order detail lights up Purchase Orders and not Goods Receipts', async ({
		page,
	}) => {
		await open(page, 'inkoop/purchase-orders/e2e-nav-po')
		const leaves = await activeLeaves(page)
		expect(new Set(leaves)).toEqual(new Set(['Purchase Orders']))
		await expect(
			page.locator('nav .app-navigation-entry.active', {
				hasText: 'Goods Receipts',
			}),
		).toHaveCount(0)
	})

	// @e2e shillinq-nav-ia-cleanup::a-goods-receipt-detail-lights-up-only-its-own-leaf
	// @e2e shillinq-nav-ia-cleanup::e2e-verifies-the-ia-corrections
	test('a goods receipt detail lights up Goods Receipts and not Purchase Orders', async ({
		page,
	}) => {
		await open(page, 'inkoop/goods-receipts/e2e-nav-gr')
		const leaves = await activeLeaves(page)
		expect(new Set(leaves)).toEqual(new Set(['Goods Receipts']))
		await expect(
			page.locator('nav .app-navigation-entry.active', {
				hasText: 'Purchase Orders',
			}),
		).toHaveCount(0)
	})

	// @e2e shillinq-nav-ia-cleanup::e2e-verifies-the-ia-corrections
	test('a direct visit to the Projects route renders the Projects page', async ({
		page,
	}) => {
		await open(page, 'bookkeeping/dimensions/projects')
		// The Projects index itself, not a not-found page: its own create action
		// and its list of Project records.
		await expect(page.getByRole('button', { name: 'Add Project' })).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByRole('columnheader', { name: /Code/ })).toBeVisible()
		expect(await activeLeaves(page)).toContain('Projects')
	})
})
