/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared helpers for the gate-19 behavioural spec-coverage suite.
 *
 * Shillinq renders almost all of its ~107 navigation pages through the
 * generic `@conduction/nextcloud-vue` manifest renderer (CnIndexPage),
 * mounted into `#content-vue`. These pages do not ship bespoke `h1`/`h2`
 * markup — the page title is rendered as plain text and the index body is
 * a CnIndexPage surface (data table, empty-content block, list, or a
 * primary-action toolbar with "Add Item" / "Actions" buttons).
 *
 * `gotoPage()` deep-links to the manifest route (proven to resolve without
 * bouncing back to the Dashboard), settles the SPA, dismisses the
 * first-run wizard + the cn-support-dialog overlay, and starts a recorder
 * that captures ONLY shillinq-origin 5xx responses and uncaught page
 * errors — Nextcloud core noise (user_status 500, missing-avatar 404) is
 * filtered out so a failing assertion always points at a real shillinq
 * defect.
 *
 * `assertIndexSurface()` makes the data-independent behavioural assertion:
 * the page title text is visible AND a recognised index surface rendered
 * (table | empty-state | list | a primary action button). This holds on a
 * bare environment with no seeded data — an empty CnIndexPage still renders
 * its empty-content block and toolbar.
 *
 * ⚠️ WHY NO SPEC IN THIS DIRECTORY DECLARES `mode: 'serial'` ANY MORE
 * -------------------------------------------------------------------
 * All nine specs here used to open with
 *
 *     test.describe.configure({ mode: 'serial' })
 *
 * and it was measuring nothing while costing a great deal. In `serial` mode
 * the FIRST failure in a describe block marks every remaining test in that
 * block as "did not run" — not skipped-with-a-reason, not failed: simply
 * never executed, and therefore never a verdict about anything.
 *
 * Measured on run 31040595126 (271 collected): **45 of the 271 tests "did
 * not run", and every single one of them was a serial-cascade victim in
 * this directory** — 30 in `bookkeeping.spec.ts`, 13 in `inventory.spec.ts`,
 * 2 in `dashboard-settings.spec.ts`. Each cascade was triggered by exactly
 * ONE failing test. Two hand-written route entries (`/bookkeeping/vendors`,
 * `/inventory/products`) that the manifest does not declare were costing 43
 * unrelated pages their measurement.
 *
 * `serial` bought nothing in exchange, because these specs have no ordering
 * dependency to protect: every test takes its own `page` fixture, calls
 * `recordShillinqErrors()` on it, deep-links, asserts about that page only,
 * and shares no mutable state with its neighbours. (`bookkeeping.spec.ts`
 * hoisted a `let rec`, but assigned it at the top of every test before
 * reading it — a leftover, not a dependency.)
 *
 * Removing the declaration does NOT introduce concurrency inside a file:
 * `tests/e2e/playwright.config.ts` sets `fullyParallel: false`, so a file's
 * tests still run one at a time, in declaration order, on a single worker.
 * The only behaviour dropped is "abort the rest of the block on the first
 * failure". Strictly more of the suite reports a verdict; no assertion is
 * relaxed and no failing test can become passing.
 */

import type { Page } from '@playwright/test'

import { expect } from '@playwright/test'

export const APP = '/apps/shillinq'

export type PageRec = {
	shillinq5xx: string[]
	pageErrors: string[]
}

/**
 * Attach a recorder that captures only shillinq-origin failures.
 * Returns the mutable record; clear it with `rec.shillinq5xx.length = 0`
 * before the navigation you want to assert against.
 */
export function recordShillinqErrors(page: Page): PageRec {
	const rec: PageRec = { shillinq5xx: [], pageErrors: [] }
	page.on('response', (r) => {
		if (r.status() >= 500 && /\/apps\/shillinq\//.test(r.url())) {
			rec.shillinq5xx.push(
				`${r.status()} ${r.url().replace(/.*\/apps\/shillinq/, '…/shillinq')}`,
			)
		}
	})
	page.on('pageerror', (e) => {
		rec.pageErrors.push(String(e).slice(0, 200))
	})
	return rec
}

/** Dismiss the NC first-run wizard and the cn-support-dialog overlay if present. */
export async function dismissOverlays(page: Page): Promise<void> {
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 4_000 }).catch(() => {})
	}
	// cn-support-dialog / generic NC modal that can intercept clicks.
	const support = page
		.locator('.cn-support-dialog, [class*="support-dialog" i]')
		.first()
	if (await support.isVisible().catch(() => false)) {
		const close = support
			.locator(
				'button[aria-label*="lose" i], button[aria-label*="luiten" i], .modal-container__close',
			)
			.first()
		if (await close.isVisible().catch(() => false)) {
			await close.click({ timeout: 2_000 }).catch(() => {})
		} else {
			await page.keyboard.press('Escape').catch(() => {})
		}
		await support.waitFor({ state: 'hidden', timeout: 3_000 }).catch(() => {})
	}
}

/** Strip `/index.php`, the query/hash and any trailing slash from a path. */
function normalisePath(urlOrPath: string): string {
	const path = urlOrPath.startsWith('http')
		? new URL(urlOrPath).pathname
		: urlOrPath.split(/[?#]/)[0]
	return path.replace('/index.php', '').replace(/\/+$/, '') || '/'
}

/**
 * Deep-link to a manifest route and settle the SPA. Returns once
 * `#content-vue` is mounted AND the SPA has actually RESOLVED the
 * requested route.
 *
 * ⚠️ THE ROUTE-RESOLUTION ASSERTION IS THE POINT OF THIS HELPER.
 * `src/main.js` ends its route table with
 *
 *     routes.push({ path: '/:pathMatch(.*)*', redirect: '/' })
 *
 * so **any** URL the manifest does not declare is redirected to the
 * Dashboard. The previous assertion here was
 * `expect(page.url()).toContain('/apps/shillinq')`, which the redirect
 * target satisfies trivially — so a deep link to a page that does not
 * exist landed on "Financial overview" and every downstream check in
 * `assertIndexSurface()` (a table? a button? an empty-state?) was
 * satisfied by the DASHBOARD's own chrome. Run 30881746678 proved it:
 * `/inventory/products` and `/bookkeeping/vendors` are declared nowhere in
 * `src/manifest*.json`, and their page snapshots show
 * `main > heading "Financial overview"`. They only failed at all because
 * the dashboard's charts happened to raise an uncaught error; the other
 * five undeclared routes in this suite passed green on the same
 * fallback.
 *
 * Comparing the settled path to the requested one turns "the SPA silently
 * sent me somewhere else" back into a failure. It is deliberately a path
 * comparison, not a title match: a title matcher is fragile when a page
 * re-cases or truncates its header, whereas the redirect is unambiguous.
 */
export async function gotoPage(page: Page, route: string): Promise<void> {
	const target = APP + route
	await page.goto(target, { waitUntil: 'domcontentloaded', timeout: 25_000 })
	await page.waitForSelector('#content-vue', { timeout: 15_000 })
	await dismissOverlays(page)
	await page.waitForTimeout(900)
	expect(
		page.url(),
		`route ${route} should stay on the shillinq surface`,
	).toContain('/apps/shillinq')
	expect(
		normalisePath(page.url()),
		`route ${route} must be declared by the manifest and resolve to itself — `
			+ 'a path other than the requested one means vue-router hit the '
			+ "'/:pathMatch(.*)*' catch-all in src/main.js and redirected to the Dashboard",
	).toBe(normalisePath(target))
}

/**
 * A one-line snapshot of the page's own readiness at the moment a surface
 * assertion failed, appended to that failure's message.
 *
 * The old message was precise about counts and silent about state, so a zero
 * read identically whether the page was blank, erroring, or simply still
 * fetching. Distinguishing those cost a trace download and a clock alignment;
 * this line makes the next occurrence self-diagnosing. In particular
 * `slowestXhr` names the request that was still in flight, which is exactly
 * what the audit-trail investigation had to reconstruct by hand.
 *
 * Never throws: a probe that can break a test is worse than no probe.
 */
async function describeReadiness(page: Page): Promise<string> {
	return await page
		.evaluate(() => {
			const host =
				document.querySelector('#app-content-vue')
				?? document.querySelector('main')
			const busy = document.querySelectorAll(
				'#app-content-vue .icon-loading, #app-content-vue .loading, '
					+ '#app-content-vue [aria-busy="true"], #app-content-vue [role="progressbar"]',
			).length
			const xhr = performance
				.getEntriesByType('resource')
				.filter((r) =>
					['xmlhttprequest', 'fetch'].includes(
						(r as PerformanceResourceTiming).initiatorType,
					),
				)
			const slowest = xhr.slice().sort((a, b) => b.duration - a.duration)[0]
			const lastEnd = xhr.reduce(
				(m, r) => Math.max(m, r.startTime + r.duration),
				0,
			)
			return [
				`readyState=${document.readyState}`,
				`host=${host ? 'present' : 'MISSING'}`,
				`hostText=${(host?.textContent ?? '').trim().length}chars`,
				`busyIndicators=${busy}`,
				`xhrDone=${xhr.length}`,
				`slowestXhr=${
					slowest
						? `${Math.round(slowest.duration)}ms ${slowest.name.split('/').pop()?.slice(0, 60)}`
						: 'none'
				}`,
				`lastXhrEndedAt=${Math.round(lastEnd)}ms`,
				`now=${Math.round(performance.now())}ms`,
			].join(' ')
		})
		.catch(
			(e: unknown) =>
				`readiness probe unavailable (${String(e).slice(0, 80)})`,
		)
}

/**
 * Assert the genuine, data-independent index surface for a manifest page:
 *  - the page title text is visible, AND
 *  - at least one recognised index surface rendered (table | empty-state |
 *    list | a primary-action toolbar button).
 *
 * `titleRe` lets callers pass a looser matcher for titles that the renderer
 * truncates or re-cases.
 */
export async function assertIndexSurface(
	page: Page,
	title: string,
	opts: { titleRe?: RegExp } = {},
): Promise<void> {
	// ⚠️ SCOPE EVERY SURFACE LOCATOR TO `#app-content-vue`, NOT `#content-vue`.
	// `#content-vue` is NcContent — it wraps BOTH `#app-navigation-vue` (the
	// sidebar) and `#app-content-vue` (the page), and the sidebar is IDENTICAL
	// on all ~107 pages. A single `[role="row"]` or a nav button whose label
	// contains "Add"/"Filter"/"Export" therefore satisfied `surfaces > 0` for
	// every page in this suite, including one whose `<main>` was empty — which
	// made the count a constant rather than an observation. The title check
	// below was already moved to `#app-content-vue` for exactly this reason
	// (see its comment); the surface count was left behind.
	const host = page.locator('#app-content-vue, main').first()

	// 1) A recognised CnIndexPage index surface rendered. This is the core
	//    behavioural proof the page mounted (vs a blank shell or an error
	//    page): a data table, an empty-content block, a list, or the
	//    primary-action toolbar (Add / Actions / Export / Reconcile …).
	const tablesLoc = host.locator('table:visible')
	// Scoped to the page too: a `.empty-content` block belonging to a
	// Nextcloud dialog, a toast, or CnAppRoot's "OpenRegister required"
	// dependency state is not evidence that THIS page's index rendered.
	const emptyLoc = host.locator(
		'.empty-content, .emptycontent, [class*="empty-content" i]',
	)
	const listsLoc = host.locator(
		'ul[class*="list" i] li, [class*="app-content-list" i] [class*="item" i], [role="row"]',
	)
	// Page-specific action affordances. The global "Settings" button is
	// deliberately excluded — it renders on every shillinq page and is not
	// proof that this page's index surface mounted.
	const actionsLoc = host.locator(
		'button:has-text("Add"), button:has-text("Nieuw"), button:has-text("New"), button:has-text("Toevoegen"), '
			+ 'button:has-text("Actions"), button:has-text("Acties"), button:has-text("Export"), button:has-text("Reconcile"), '
			+ 'button:has-text("Filter"), button:has-text("Post"), button:has-text("Lock"), button:has-text("Vastleggen")',
	)

	// ⚠️ WAIT FOR THE SURFACE BEFORE COUNTING IT.
	// `gotoPage()` gives the page a flat `waitForTimeout(900)` and nothing
	// else, and `.count()` is a ONE-SHOT read: unlike a web-first assertion it
	// does not retry, so a surface that mounts 1 ms late counts as zero and
	// the test fails with no recovery. That is not a hypothesis — it is the
	// measured cause of the `/bookkeeping/audit-trail` failure in run
	// 34532776354 (334 passed, 1 failed), read off that run's own trace:
	//
	//     t=5.789s  GET /apps/openregister/api/audit-trails?objectTypes=… fired
	//     t=7.772s  `table:visible` counted  → 0   ← the assertion looked HERE
	//     t=8.345s  that request returned 200 after 2556 ms
	//     t=8.359s  expect(0).toBeGreaterThan(0) threw
	//     t≈8.9s    failure screenshot: the table, fully painted, 12 rows
	//
	// The page was never broken. The count simply ran 573 ms too early, and
	// the screenshot attached to the failure proved it by showing the very
	// surface the message said was absent. Audit Trail is the suite's slowest
	// index because it queries audit trails across ~20 object types in a
	// single request, so it is the page that crosses the 900 ms line first —
	// which is also why this failure is intermittent rather than permanent.
	//
	// So: wait, bounded, for ANY of the four surfaces to attach, then count.
	// This is not a blanket timeout bump. It costs a passing page nothing
	// (the wait resolves the moment a surface is there, which for every other
	// page in this suite is immediately), and it is spent only on a page that
	// was going to fail anyway. The budget is set from the measurement above:
	// 10 s is ~4x the slowest observed index fetch (2556 ms) and still well
	// inside the 60 s per-test timeout.
	const SURFACE_TIMEOUT = 10_000
	await tablesLoc
		.or(emptyLoc)
		.or(listsLoc)
		.or(actionsLoc)
		.first()
		.waitFor({ state: 'attached', timeout: SURFACE_TIMEOUT })
		.catch(() => {
			// Deliberately swallowed: the counted assertion below is the
			// verdict, and it reports which surfaces were missing plus the
			// page's readiness state. Throwing here would replace that
			// diagnosis with a bare locator timeout.
		})

	const tables = await tablesLoc.count().catch(() => 0)
	const empty = await emptyLoc.count().catch(() => 0)
	const lists = await listsLoc.count().catch(() => 0)
	const actionBtns = await actionsLoc.count().catch(() => 0)
	const surfaces = tables + empty + lists + actionBtns

	// Only probe readiness when we are about to fail: the probe is an extra
	// round trip and it is worthless on a green run.
	const readiness = surfaces > 0 ? '' : ` | ${await describeReadiness(page)}`

	expect(
		surfaces,
		`page "${title}" should render an index surface `
			+ `(tables=${tables} empty=${empty} lists=${lists} actions=${actionBtns}) `
			+ `after waiting ${SURFACE_TIMEOUT} ms${readiness}`,
	).toBeGreaterThan(0)

	// 2) Title text. CnIndexPage prints the page title as plain text (not an
	//    h1/h2). Most pages show it verbatim; a minority render only the
	//    menu-label or an empty-state heading, so a missing title is only a
	//    failure when there is NO real index surface to fall back on. Here we
	//    already proved a surface exists, so a visible title is asserted as a
	//    soft signal: if the matcher is found it must be visible; if the page
	//    genuinely renders a different header we still have surface proof.
	//
	//    ⚠️ SCOPE THIS TO THE CONTENT REGION, NOT `#content-vue`.
	//    `#content-vue` is NcContent — it wraps BOTH `#app-navigation-vue`
	//    (the sidebar) and `#app-content-vue` (the page). Every shillinq page
	//    title is also a navigation label, so `host.getByText(title)` matched
	//    the SIDEBAR entry first, and a nav entry inside a collapsed group is
	//    `hidden` — so `toBeVisible()` failed on every page, on every run,
	//    without ever having looked at the page. Run 30862869279 recorded it
	//    literally:
	//
	//        18 × locator resolved to
	//        <span class="app-navigation-entry__name">KOR registration</span>
	//
	//    …while the same page's `<main>` had rendered fine ("Add KOR Regime",
	//    "Actions", "No items found"). Because every spec-coverage describe is
	//    `mode: 'serial'`, that one false failure aborted the rest of its file:
	//    it is where the bulk of the suite's "did not run" count came from.
	//
	//    `#app-content-vue` is NcAppContent's own id (it is the `<main>`); the
	//    `main` alternative keeps this working if a page mounts the content
	//    region without that id. When neither exists the locator simply finds
	//    nothing and the soft check is skipped — the same degradation the
	//    "matcher not found" path already had, and the mandatory surface
	//    assertion above is untouched and still gates.
	//    `host` is now already `#app-content-vue` (see the scoping note at the
	//    top of this function), so the title is searched inside it directly —
	//    re-nesting `host.locator('#app-content-vue, main')` would look for a
	//    content region INSIDE the content region and always find nothing,
	//    silently disabling this check.
	const matcher =
		opts.titleRe ?? new RegExp(title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i')
	//
	//    ⚠️ THE BOARD LOOK HIDES THE INDEX HEADER VISUALLY
	//    (`cn-page-header--visually-hidden`): its h1 still names the page for a
	//    screen reader but paints 0 px wide, so `toBeVisible()` on it failed on
	//    every page. When that hidden header carries the title it counts as
	//    present, not painted. The check stays soft as before: a header that
	//    names the page differently (an English page title where this list
	//    holds the Dutch menu label) is not a failure, and any other title
	//    text in the page must still be visible.
	const header = host
		.locator('.cn-page-header--visually-hidden .cn-page-header__title')
		.filter({ hasText: matcher })
	if (await header.count().catch(() => 0)) {
		await expect(header.first()).toBeAttached()
		return
	}
	const titleNode = host
		.getByText(matcher)
		.and(host.locator(':not(.cn-page-header--visually-hidden *)'))
		.first()
	if (await titleNode.count().catch(() => 0)) {
		await expect(
			titleNode,
			`title "${title}" should be visible when present`,
		).toBeVisible({ timeout: 8_000 })
	}
}

/** Assert no shillinq-origin 5xx response and no uncaught page error occurred. */
export function assertNoShillinqFailures(rec: PageRec, label: string): void {
	expect(rec.shillinq5xx, `${label}: no shillinq-origin 5xx responses`).toEqual([])
	expect(rec.pageErrors, `${label}: no uncaught page errors`).toEqual([])
}
