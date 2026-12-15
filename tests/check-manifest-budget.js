#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// check-manifest-budget.js — fails the build when the byte size of the
// manifest JSON bundled into `main` (src/manifest.json + the generated
// src/manifest.d.shell.json) exceeds a defined budget
// (shillinq-manifest-boot-payload-reduction, REQ-MBP-001). Both files are
// imported statically by src/main.js, so every byte here ships on EVERY page
// load regardless of which feature area the user opens. The full
// `manifest.d/*.json` fragments are lazy chunks (`require.context(...,
// 'lazy')`) and are not counted; see the 2026-11-30 note below.
//
// Usage:
//   node tests/check-manifest-budget.js
//   MANIFEST_BUDGET_BYTES=1200000 node tests/check-manifest-budget.js
//
// Exit codes:
//   0 — combined size is at or under the budget
//   1 — combined size exceeds the budget (or the manifest files are unreadable)

'use strict'

const fs = require('fs')
const path = require('path')
const { generateShellDocument } = require('../scripts/generate-manifest-shell.js')

const REPO_ROOT = path.resolve(__dirname, '..')
const MANIFEST_PATH = path.join(REPO_ROOT, 'src', 'manifest.json')
const MANIFEST_D_DIR = path.join(REPO_ROOT, 'src', 'manifest.d')

// Budget set just above the measured post-cleanup total (removal of the
// duplicate bookings-resource-calendar.json fragment, REQ-MBP-002), leaving
// headroom for organic growth before this check starts failing builds.
// Re-measure and adjust deliberately if a legitimate large feature area is
// added — this is a tripwire, not a hard architectural ceiling.
//
// Re-measured 2026-07-13 (accountant-portal): the combined total had already
// drifted to 1,066,101 bytes from organic fragment growth across the
// intervening waves — BEFORE this change's own ~1KB
// accountant-portal.json fragment — so the gate was failing independent of
// this change. Bumped with headroom rather than trimmed: the actual
// structural fix (code-splitting manifest.d/ so an unopened feature area
// never ships its JSON) is the explicit, larger, still-undecided scope of
// shillinq-manifest-boot-payload-reduction (REQ-MBP-001) — this tripwire is
// deliberately kept loose, not re-architected, here.
//
// Re-measured 2026-08-10 (gate-53 effective-manifest-crossref): 1,110,250
// bytes, +16,588 on the 1,093,662 this branch started from. The growth is one
// deliberate, non-recurring addition — the v2 schema requires a `_note` on
// every `type:"custom"` page whose component is not a lib `Cn*` SFC,
// documenting why decomposition into a standard page type was not feasible,
// and 45 such pages had none. Writing those notes cost ~19 KB of prose; the
// same branch freed ~1 KB by deleting dead keys (featureFlag, group, kind,
// i18n, visibility) and ~3 KB by deleting the duplicate in-app Settings page.
// Raised, not trimmed, on purpose: trimming here means deleting the schema's
// required documentation, which is the opposite of what the gate asks for.
// The number of custom pages is bounded, so this is a one-off step, not a new
// growth rate — the structural fix (code-splitting manifest.d/) is still the
// undecided scope of REQ-MBP-001.
//
// HEADROOM IS PART OF THE SETTING, not a leftover. 1,120,000 leaves 9,750 B
// (0.88%), deliberately close to the 6,338 B (0.58%) this check ran with
// before, so the tripwire keeps its sensitivity. The first draft of this bump
// set 1,150,000 — 6.3x more slack than the change needed — which would have
// let the next ~38 KB of growth, none of it schema-mandated prose, land
// silently. A tripwire that only fires after 38 KB of drift is not measuring
// the thing it was written to measure. When a future change legitimately needs
// more, re-measure and re-state the ratio here rather than leaving slack
// behind for it.
//
// Re-measured 2026-08-17 (bookkeeping-provincies-bbv-variant, #866/#862):
// 1,121,104 bytes, +6,230 on the 1,114,874 this branch started from. The
// growth is one fragment,
// `src/manifest.d/bookkeeping-provincies-bbv-variant.json`, going 9,088 →
// 15,318: the BBV Compliance Dashboard's body was declared under a
// `config.dashboard.*` vocabulary NOTHING reads, and re-expressing it in the
// vocabulary CnDashboardPage does read costs bytes — seven widgets, each with
// its own `endpointSource` block carrying the three REQ-BBC-002 filter params,
// plus a `layout[]` entry apiece. That repetition is the declarative
// vocabulary's own shape, not prose: there is no way to hoist a shared
// endpoint binding across widgets.
//
// TRIMMED FIRST, then raised. The first draft of this change measured
// 1,122,261 (+7,387); cutting two widget `_note`s and tightening the two page
// notes recovered 1,157 B. What is left of the prose is the RECORD of the
// defect — that the page mounted empty for every visitor while the manifest
// validated — and this file's own note above says deleting the schema's
// documentation to fit is the opposite of what the gate asks for.
//
// HEADROOM RE-STATED, per the paragraph above: 1,126,300 leaves 5,196 B
// (0.46%), matching the 5,126 B (0.46%) this check ran with immediately
// before, so the tripwire keeps exactly the sensitivity it had. It is NOT
// rounded up to a comfortable number.
//
// Re-measured 2026-08-22 (spend-analytics-ui): 1,128,098 bytes, +2,447 on the
// 1,125,651 this branch started from. The growth is one new fragment,
// `src/manifest.d/spend-analytics-ui.json`, giving
// `GET /api/analytics/spend` its first frontend consumer — one dashboard page
// plus one nested menu leaf. TRIMMED FIRST, per this file's own rule: the
// first draft measured 3,373 B and moving the widget-choice argument out of
// the manifest `_note` and into the component docblock + proposal.md, where it
// does not ship in the main webpack chunk, recovered 926 B. What is left is
// the pointer, not the argument.
//
// ⚠️ THE HEADROOM HAD ALREADY GONE, and that is the finding worth recording.
// The 2026-08-17 entry above set 1,126,300 against a measured 1,121,104 and
// called the resulting 5,196 B "part of the setting". By the time this change
// branched, the base measured 1,125,651: +4,547 B of organic growth had landed
// against a budget nobody re-measured, leaving 649 B — 0.058%, not 0.46%. The
// gate did not fire for any of that growth; it fired for the first change
// unlucky enough to arrive after the slack ran out. A tripwire whose margin is
// consumed silently between re-measurements reports the arrival order of
// changes, not their size.
//
// HEADROOM RE-STATED, per the same rule: 1,128,750 leaves 652 B (0.058%),
// matching the 649 B (0.058%) this check ran with immediately before, so the
// tripwire keeps exactly the sensitivity it had — and is NOT topped back up to
// the 0.46% of 2026-08-17, because that slack is what let 4,547 B land
// unseen. At this ratio essentially every manifest change must re-measure,
// which is the honest consequence of the rule as written; if that is not the
// intended policy, the fix is to decide a margin deliberately and say why,
// not to round this constant up here.
//
// Re-measured 2026-08-27 (ADR-111 demo-data setup step): 1,128,758 bytes.
//
// 🔴 THE HEADROOM WAS ALREADY GONE BEFORE THIS CHANGE. `development` had
// grown to 1,128,545 on its own, leaving 205 B — 0.018% — against the
// 0.58-0.88% this file says the ratio should be. So the tripwire was one
// small edit away from firing for whoever touched the manifest next, and
// what it caught was not a payload problem but its own exhausted margin.
//
// TRIMMED FIRST, then raised, per the note above. ADR-111 rule 4 requires
// `setup.steps[0]` to be the demo-data offer, so the step itself is not
// negotiable; its prose is. The body went from 200 characters to 76
// ("Load example invoices, subscriptions and ledger entries. Skip on
// production."), recovering 124 B. What is left states the two things an
// operator needs: what lands, and not to run it on production.
//
// Raised to 1,135,500 — 6,742 B of headroom, 0.60%, back inside the ratio
// this file argues for and close to the 0.58% it ran with two bumps ago.
// Not more: the point of restating the ratio is that the next change
// re-measures rather than inheriting slack.
//
// Re-measured 2026-09-29 (ledger-booking-rules): 1,145,582 bytes. Inherited
// red first: `development` already stood at 1,136,982, 1,482 B over, from the
// fragments merged since 08-27. This change adds 8,600 B: the posting
// restrictions settings pages and full copies of JournalDetail and
// GeneralLedgerDetail (mergePages replaces a page wholesale), their notes
// trimmed to one line each before measuring. Raised to 1,151,800: 6,218 B of
// headroom, 0.54%, near the ratio above.
//
// Re-measured 2026-09-29 (receivables-payment-plans): 1,155,542 bytes. The
// stack below (banking-payment-run, purchasing-supplier-invoice-intake) left
// 1,147,341. This change adds 8,201 B: the Payment plans index and plan page
// (5,490 B fragment), and on CustomerDetail and ARInvoiceDetail the Agree a
// payment plan action and the customer's plans list. Raised to 1,162,000:
// 6,458 B of headroom, 0.56%.
//
// Re-measured 2026-09-29 (planning-budget-editing): 1,165,005 bytes. This
// change adds 9,129 B, all in its own fragment: index and detail pages for
// budget amendments (with Determine, files and history), the multi-year
// estimate and the multi-year budget lines, six pages over schemas that had
// none. Raised to 1,172,000: 6,995 B of headroom, 0.60%.
//
// Re-measured 2026-09-29 (public-sector-reserves-and-interest): 1,177,829
// bytes. The stack below left 1,165,325. This change adds 12,504 B, all in
// its own fragment written one page per line: index and detail pages for
// reserves, reserve mutations (with Realise), investments and interest runs
// (with Calculate, Reopen and Post), and the reserves-over-the-years
// dashboard, nine pages over four schemas that had none. Raised to
// 1,184,500: 6,671 B of headroom, 0.56%.
//
// Re-measured 2026-09-30 (reporting-relation-both-sides): development held
// 1,182,125 bytes. This change adds 9,701 B: its own fragment for the
// Relations both ways report (the linked relations and the suggested links),
// and on CustomerDetail the Link to a supplier action and five both-sides
// widgets, and a Both sides action on PayeeDetail. reporting-custom-analysis
// (#1815) adds 1,292 B beside it, so both together reach 1,193,118. Raised to
// 1,199,500: 6,382 B of headroom over both, 0.53%.
//
// Re-measured 2026-10-01 (assets-method-change-and-reserve): development held
// 1,198,446 bytes after platform-required-fields (#1821). This change adds
// 2,224 B: its own fragment for the Reinvestment reserves page and the
// Revise depreciation, Extra depreciation, Post missed depreciation and Apply
// reinvestment reserve actions on the asset page, plus their menu entry.
// Raised to 1,207,000: 6,330 B of headroom, 0.52%.
//
// Re-measured 2026-10-05 (receivables-object-request-refund-and-credit 3.2):
// development held 1,206,673 bytes, 327 B under the budget. This change adds
// 742 B to ar-invoice-payment-links.json: the Refunds to pay menu entry (a
// query lens on Payment requests, not a second index page), the Approve and
// Mark paid row actions and three state filter options. 1,207,415 in all.
// Raised to 1,213,500: 6,085 B of headroom, 0.50%.
//
// Re-measured 2026-10-14 (board navigation, screens round 10): development
// held 1,211,152 bytes. This change adds 2,531 B: the nav-board-sections.json
// fragment (the Verkoop, Inkoop, Bank and Boekhouding headings with their 15
// entries, and the All modules heading) and the root `nav` block (New booking,
// Help and guidance, footer order). 1,213,683 in all.
// Raised to 1,219,700: 6,017 B of headroom, 0.50%.
//
// Re-measured 2026-10-14 (sales invoice board, screens round 10): the branch
// it stacks on held 1,218,823 bytes after the sales, purchase and claims list
// headers. This change adds 979 B to add-shillinq-einvoicing-ubl-peppol.json:
// the invoice page's tab strip, side column cards, pill and breadcrumb, less
// the four totals tiles. 1,219,802 in all.
// Raised to 1,226,000: 6,198 B of headroom, 0.51%.
//
// Re-measured 2026-10-15 (liquidity board, screens round 10: board
// ShLiquidity on the cashflow dashboard, four key figures, the forecast
// chart, the Wet Fido norms, recurring costs and treasury counts): development
// held 1,220,469 bytes. This change adds 8,088 B. 1,228,557 in all.
// Raised to 1,234,700: 6,143 B of headroom, 0.50%.
//
// Re-measured 2026-10-15 (receivables board, screens round 10: board
// ShReceivables on the ar-aging page, five age tiles, the open invoices
// with their reminder step and the payment requests): development held
// 1,228,532 bytes. This change adds 8,037 B. 1,236,569 in all.
// Raised to 1,242,800: 6,231 B of headroom, 0.50%.
//
// Re-measured 2026-10-15 (bank board, screens round 10: board ShBank, the new
// bank-and-payments-board.json fragment with the Bank and payments page, its
// key figures and four views): development held 1,236,569 bytes. This change
// adds 9,601 B. 1,246,170 in all.
// Raised to 1,252,500: 6,330 B of headroom, 0.51%.
//
// Re-measured 2026-10-16 (provider payouts, board ShReceivables: the
// fourth tab of the receivables tab strip and its payouts table):
// development held 1,251,745 bytes. This change adds 1,393 B. 1,253,138 in all.
// Raised to 1,259,400: 6,262 B of headroom, 0.50%.
//
// Re-measured 2026-11-14 (receivables-sepa-direct-debit 2.1: the new
// receivables-sepa-direct-debit.json fragment with the mandates, direct debit
// batches and collections and their pages): development held 1,257,096 bytes.
// This change adds 9,467 B. 1,266,563 in all.
// Raised to 1,272,900: 6,337 B of headroom, 0.50%.
//
// Re-measured 2026-11-14 (investment deductions, tax-investment-deduction-
// claims REQ-IDC-003: the claims and investment assets pages under Taxes,
// their detail pages, and FixedAssetDetail copied whole to add the
// Investment deduction tab): development held 1,280,220 bytes, already over
// the 1,272,900 above. This change adds the 11,254 B
// tax-investment-deduction-claims.json. 1,291,474 in all.
// Raised to 1,297,900: 6,426 B of headroom, 0.50%.
//
// Re-measured 2026-11-15 (tax-cbcr-and-pillar2-returns: group entities,
// country-by-country reports and minimum tax returns under Taxes, merged with
// the investment deductions above): development held 1,295,159 bytes. This
// change adds 14,961 B. 1,310,120 in all.
// Raised to 1,316,700: 6,580 B of headroom, 0.50%.
//
// Re-measured 2026-11-17 (tax-icp-and-reverse-charge 2.3: the ICP page reads
// the line-bearing IcpOpgaaf statements, with Prepare, Reconcile, Download XML
// and File), merged with the country-by-country reports above: development
// held 1,339,003 bytes, already over the 1,316,700 above. This change adds
// 4,975 B in the tax-icp-and-reverse-charge.json fragment and the
// chart-of-accounts choice.
// 1,343,978 in all.
// Raised to 1,350,700: 6,722 B of headroom, 0.50%.
//
// Re-measured 2026-11-30 (the check measures what `main` ships): since the
// lazy split of REQ-MBP-001 landed, src/main.js imports only
// `src/manifest.json` and `src/manifest.d.shell.json` statically; each
// `manifest.d/*.json` fragment is its own lazy chunk
// (`require.context(..., 'lazy')`), fetched the first time a route of that
// fragment opens. This check still summed every fragment, so it reported
// 1,854,131 B against bytes that never ship on boot and stayed red for
// growth it was not written to measure. It now sums the two files main.js
// imports, the shell computed from manifest.d/ exactly as
// scripts/generate-manifest-shell.js writes it (the generated file is
// gitignored, so a stale copy on disk cannot hide growth). development
// measured manifest.json 917,935 B + shell 154,517 B = 1,072,452 B.
// Set to 1,077,800: 5,348 B of headroom, 0.50%, the ratio argued above.
// The lazy fragments are no longer budgeted here; their growth costs a
// visitor only when the feature area is opened.
//
// Re-measured 2026-11-30 (#3534, the config.fields sweep batch 2): 78 base
// detail pages that declared `config.fields`, which the detail page ignores,
// now place one `data` widget with their keys, order and labels, so they
// show the fields they declare. That is the widget vocabulary's own shape,
// not prose, and the base pages ship eagerly by design. It landed minutes
// before the re-basing above: manifest.json 1,028,383 B + shell 154,517 B =
// 1,182,900 B, +110,448 B. Not trimmed: reindenting manifest.json would save
// on-disk bytes only and conflict with every open manifest branch.
// Raised to 1,188,800: 5,900 B of headroom, 0.50%.
const DEFAULT_BUDGET_BYTES = 1_188_800

/**
 * Measure the manifest JSON that src/main.js bundles into the `main` webpack
 * chunk: `manifest.json` as it sits on disk, plus the slim
 * `manifest.d.shell.json` computed from `manifestDDir` byte for byte as
 * scripts/generate-manifest-shell.js writes it. The full `manifest.d/*.json`
 * fragments are lazy chunks and are not counted.
 *
 * @spec openspec/specs/manifest-boot-performance/spec.md#req-mbp-001
 *
 * @param {string} [manifestPath] Path of the base manifest.
 * @param {string} [manifestDDir] Directory holding the manifest fragments.
 * @return {{manifestBytes: number, shellBytes: number, total: number}} The boot payload in bytes.
 */
function measureBootPayload(
	manifestPath = MANIFEST_PATH,
	manifestDDir = MANIFEST_D_DIR,
) {
	const manifestBytes = fs.statSync(manifestPath).size
	const shell = generateShellDocument(manifestDDir)
	const shellBytes = Buffer.byteLength(
		JSON.stringify(shell, null, '\t') + '\n',
		'utf8',
	)
	return { manifestBytes, shellBytes, total: manifestBytes + shellBytes }
}

/**
 * CLI entrypoint: compare the boot payload with the budget and exit 1 when
 * it is over (or the manifest files are unreadable).
 *
 * @spec openspec/specs/manifest-boot-performance/spec.md#req-mbp-001
 *
 * @return {void}
 */
function main() {
	const budget = Number(process.env.MANIFEST_BUDGET_BYTES) || DEFAULT_BUDGET_BYTES

	let measured
	try {
		measured = measureBootPayload()
	} catch (err) {
		console.error(
			`[check-manifest-budget] could not read manifest files: ${err.message}`,
		)
		process.exit(1)
		return
	}

	const { manifestBytes, shellBytes, total } = measured

	console.log(
		`[check-manifest-budget] manifest.json=${manifestBytes}B manifest.d.shell.json=${shellBytes}B `
			+ `total=${total}B budget=${budget}B (lazy manifest.d/ fragments not counted)`,
	)

	if (total > budget) {
		console.error(
			`[check-manifest-budget] FAIL: manifest JSON in the main webpack chunk (${total}B) exceeds the `
				+ `${budget}B budget (REQ-MBP-001). Either trim manifest.json or the fragments' slim `
				+ `menu/page data, or raise MANIFEST_BUDGET_BYTES deliberately if the growth is `
				+ `justified, and re-state the headroom in this file.`,
		)
		process.exit(1)
		return
	}

	console.log('[check-manifest-budget] PASS')
}

if (require.main === module) {
	main()
}

module.exports = { measureBootPayload, DEFAULT_BUDGET_BYTES }
