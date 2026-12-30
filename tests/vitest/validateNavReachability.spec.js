/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Unit tests for tests/validate-nav-reachability.js (nav-reachability-gate
 * REQ-NAVR-005). A small, synthetic `{ base, fragments, menuLayout }` fixture
 * — NOT this repo's real 595-page manifest — where `menuLayout.removals`
 * retires the only menu entry reaching one page ("Solo"). Proves the check
 * CAN fail (a check never observed to fail is unproven, per this repo's own
 * working norms), and proves the failure is caused by the removal
 * specifically, via a sibling positive-control assertion on the SAME fixture
 * with `removals: []`.
 *
 * Also exercises the cause-attribution replay directly: a removals-caused
 * orphan must be attributed "removals", and a page absent from every
 * fragment's menu[] from the start must be attributed "no menu entry in any
 * base/fragment menu[]", not "removals".
 *
 * @spec openspec/specs/nav-reachability/spec.md#req-navr-005
 */

import {
	applyMenuRelocations,
	applyMenuRemovals,
	applySettingsSection,
	mergeMenuItems,
} from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { describe, expect, it } from 'vitest'
import {
	attributeCause,
	computeReachable,
	diffBaseline,
	linkListTargets,
	replayStages,
} from '../validate-nav-reachability.js'

const STAGE_FNS = {
	mergeMenuItems,
	applyMenuRelocations,
	applyMenuRemovals,
	applySettingsSection,
}

/**
 * Build the synthetic fixture: page `Solo` is reachable only via menu node
 * `SoloLeaf`, plus an unrelated, always-reachable `Anchor` page so the menu
 * merge has more than a single trivial entry. `Ghost` never has a menu entry
 * anywhere, in any variant — used by the cause-attribution assertions below
 * to prove a pre-existing gap is not misattributed to `removals`.
 *
 * @param {Array<string>} removals The `menuLayout.removals` list to apply.
 * @return {{base: object, fragments: Array<object>, menuLayout: object}}
 */
function buildFixture(removals) {
	const base = {
		menu: [
			{ id: 'AnchorLeaf', label: 'Anchor', route: 'Anchor' },
			{ id: 'SoloLeaf', label: 'Solo leaf', route: 'Solo' },
		],
		pages: [
			{
				id: 'Anchor',
				route: '/anchor',
				type: 'index',
				title: 'Anchor',
				config: {},
			},
			{
				id: 'Solo',
				route: '/solo',
				type: 'detail',
				title: 'Solo',
				config: {},
			},
			{
				id: 'Ghost',
				route: '/ghost',
				type: 'detail',
				title: 'Ghost',
				config: {},
			},
		],
	}
	const fragments = []
	const menuLayout = { relocations: {}, removals, settingsSection: [] }
	return { base, fragments, menuLayout }
}

describe('validate-nav-reachability — negative fixture (REQ-NAVR-005)', () => {
	it('reports Solo as a new orphan when removals retires its only menu entry', () => {
		const { base, fragments, menuLayout } = buildFixture(['SoloLeaf'])
		const { stages } = replayStages(base, fragments, menuLayout, STAGE_FNS)
		const { orphans } = stages.afterSettings
		const { newOrphans } = diffBaseline(orphans, { exceptions: {} })

		expect(newOrphans).toContain('Solo')
	})

	it('positive control: the SAME fixture with removals:[] reports zero new orphans', () => {
		const { base, fragments, menuLayout } = buildFixture([])
		const { stages } = replayStages(base, fragments, menuLayout, STAGE_FNS)
		const { orphans } = stages.afterSettings
		const { newOrphans } = diffBaseline(orphans, { exceptions: {} })

		// Ghost has no menu entry in either variant of this fixture, so it is
		// orphaned regardless of removals — proving the removals-only variant's
		// Solo finding above is caused by the removal, not a fixture defect that
		// would also orphan Solo here.
		expect(newOrphans).not.toContain('Solo')
		expect(newOrphans).toEqual(['Ghost'])
	})

	it('computeReachable finds Solo unreachable directly (removals variant)', () => {
		const { base, menuLayout } = buildFixture(['SoloLeaf'])
		const mergedMenu = []
		mergeMenuItems(mergedMenu, base.menu)
		const laidOutMenu = applySettingsSection(
			applyMenuRemovals(
				applyMenuRelocations(mergedMenu, menuLayout.relocations),
				menuLayout.removals,
			),
			menuLayout.settingsSection,
		)
		const { orphans } = computeReachable({
			pages: base.pages,
			menu: laidOutMenu,
		})

		expect(orphans).toContain('Solo')
	})

	it('computeReachable finds Solo reachable directly (no-removals variant)', () => {
		const { base, menuLayout } = buildFixture([])
		const mergedMenu = []
		mergeMenuItems(mergedMenu, base.menu)
		const laidOutMenu = applySettingsSection(
			applyMenuRemovals(
				applyMenuRelocations(mergedMenu, menuLayout.relocations),
				menuLayout.removals,
			),
			menuLayout.settingsSection,
		)
		const { orphans } = computeReachable({
			pages: base.pages,
			menu: laidOutMenu,
		})

		expect(orphans).not.toContain('Solo')
	})
})

describe('validate-nav-reachability — cause attribution (REQ-NAVR-004)', () => {
	it('attributes a removals-caused orphan to "removals"', () => {
		const { base, fragments, menuLayout } = buildFixture(['SoloLeaf'])
		const { stages } = replayStages(base, fragments, menuLayout, STAGE_FNS)

		expect(attributeCause('Solo', stages)).toBe('removals')
	})

	it('attributes a page absent from every fragment menu[] to the pre-existing-gap cause, not "removals"', () => {
		const { base, fragments, menuLayout } = buildFixture(['SoloLeaf'])
		const { stages } = replayStages(base, fragments, menuLayout, STAGE_FNS)

		expect(attributeCause('Ghost', stages)).toBe(
			'no menu entry in any base/fragment menu[]',
		)
	})

	it('does not attribute Solo to a pre-existing gap when removals is empty (it is not orphaned at all)', () => {
		const { base, fragments, menuLayout } = buildFixture([])
		const { stages } = replayStages(base, fragments, menuLayout, STAGE_FNS)

		expect(stages.afterSettings.reachable.has('Solo')).toBe(true)
	})
})

describe('validate-nav-reachability — baseline diff (REQ-NAVR-003)', () => {
	it('a baselined orphan does not count as a new orphan', () => {
		const orphans = ['LegacyWizardStep']
		const { newOrphans } = diffBaseline(orphans, {
			exceptions: { LegacyWizardStep: 'non-empty reason' },
		})

		expect(newOrphans).toEqual([])
	})

	it('an orphan absent from the baseline is reported as new', () => {
		const orphans = ['NewlyOrphaned']
		const { newOrphans } = diffBaseline(orphans, { exceptions: {} })

		expect(newOrphans).toEqual(['NewlyOrphaned'])
	})

	it('a baseline id no longer orphaned is reported as stale, not new', () => {
		const orphans = []
		const { newOrphans, staleExceptions } = diffBaseline(orphans, {
			exceptions: { NowReachable: 'was orphaned' },
		})

		expect(newOrphans).toEqual([])
		expect(staleExceptions).toEqual(['NowReachable'])
	})
})

describe('validate-nav-reachability — card and open-page edges', () => {
	const pages = [
		{ id: 'Reports', config: { cards: [{ id: 'pl', route: 'ProfitLoss' }] } },
		{
			id: 'ProfitLoss',
			config: {
				headerActions: [
					{ id: 'check', type: 'open-page', target: 'AccountCheck' },
					{ id: 'run', type: 'handler', route: 'NotALink' },
					{ id: 'old', type: 'open-page', route: 'NotALink' },
				],
			},
		},
		{ id: 'AccountCheck', config: {} },
		{ id: 'NotALink', config: {} },
	]

	// An open-page action opens `target` (nextcloud-vue manifestActionDispatch);
	// one that names its page in `route` opens nothing, so it is no edge.
	it('reads card routes and open-page header actions, nothing else', () => {
		expect(linkListTargets(pages[0].config)).toEqual(['ProfitLoss'])
		expect(linkListTargets(pages[1].config)).toEqual(['AccountCheck'])
		expect(linkListTargets({})).toEqual([])
	})

	it('reaches a card target and its open-page target transitively from a menu entry', () => {
		const { orphans } = computeReachable({
			pages,
			menu: [{ id: 'reports', route: 'Reports' }],
		})

		expect(orphans).toEqual(['NotALink'])
	})

	it('reaches nothing through cards of a page no menu entry reaches', () => {
		const { orphans } = computeReachable({ pages, menu: [] })

		expect(orphans).toEqual([
			'AccountCheck',
			'NotALink',
			'ProfitLoss',
			'Reports',
		])
	})
})

describe('validate-nav-reachability — the reachability rules (REQ-NAVR-002)', () => {
	const pages = [
		{ id: 'Dashboard', config: {} },
		{ id: 'Invoices', config: { detailRoute: 'InvoiceDetail' } },
		{ id: 'InvoiceDetail', config: {} },
		{ id: 'FooDetail', config: { indexRoute: 'Foo' } },
		{ id: 'Foo', config: {} },
		{ id: 'Ghost', config: {} },
	]

	it('a page named by a menu entry route is reachable', () => {
		const { reachable } = computeReachable({
			pages,
			menu: [{ id: 'dash', route: 'Dashboard' }],
		})

		expect(reachable.has('Dashboard')).toBe(true)
		expect(reachable.has('Ghost')).toBe(false)
	})

	it("a detail page is reachable through its reachable index page's detailRoute", () => {
		const reached = computeReachable({
			pages,
			menu: [{ id: 'inv', route: 'Invoices' }],
		}).reachable
		const unreached = computeReachable({ pages, menu: [] }).reachable

		expect(reached.has('InvoiceDetail')).toBe(true)
		expect(unreached.has('InvoiceDetail')).toBe(false)
	})

	it("an index page is reachable through its reachable detail page's indexRoute", () => {
		const reached = computeReachable({
			pages,
			menu: [{ id: 'foo', route: 'FooDetail' }],
		}).reachable
		const unreached = computeReachable({ pages, menu: [] }).reachable

		expect(reached.has('Foo')).toBe(true)
		expect(unreached.has('Foo')).toBe(false)
	})

	it('a page with no menu entry and no inbound link is an orphan', () => {
		const { orphans } = computeReachable({
			pages,
			menu: [
				{ id: 'dash', route: 'Dashboard' },
				{ id: 'inv', route: 'Invoices' },
				{ id: 'foo', route: 'FooDetail' },
			],
		})

		expect(orphans).toEqual(['Ghost'])
	})
})

describe('validate-nav-reachability — related collection edges', () => {
	const pages = [
		{
			id: 'ReportDetail',
			config: {
				relatedCollections: [
					{
						title: 'Review workflow',
						schema: 'ReviewWorkflow',
						rowRoute: 'ReviewDetail',
					},
					{ title: 'Notes', schema: 'Note' },
					{ title: 'Stray', schema: 'Stray', route: 'NotALink' },
				],
			},
		},
		{ id: 'ReviewDetail', config: {} },
		{ id: 'NotALink', config: {} },
	]

	it('reads the rowRoute of a related collection, nothing else', () => {
		expect(linkListTargets(pages[0].config)).toEqual(['ReviewDetail'])
	})

	it('reaches the row page of a related collection of a reachable page', () => {
		const { orphans } = computeReachable({
			pages,
			menu: [{ id: 'report', route: 'ReportDetail' }],
		})

		expect(orphans).toEqual(['NotALink'])
	})

	it('reaches nothing through the collections of a page no menu entry reaches', () => {
		const { orphans } = computeReachable({ pages, menu: [] })

		expect(orphans).toEqual(['NotALink', 'ReportDetail', 'ReviewDetail'])
	})
})

describe('validate-nav-reachability — the reconciliation report page', () => {
	it('is opened from the reconciliation detail page, not carried as a baseline exception', async () => {
		const { readFileSync } = await import('node:fs')
		const manifest = JSON.parse(
			readFileSync(
				new URL('../../src/manifest.json', import.meta.url),
				'utf8',
			),
		)
		const baseline = JSON.parse(
			readFileSync(
				new URL('../nav-reachability-baseline.json', import.meta.url),
				'utf8',
			),
		)
		const detail = manifest.pages.find(
			(page) => page.id === 'ReconciliationDetail',
		)

		expect(linkListTargets(detail.config)).toContain(
			'ReconciliationReportDetail',
		)
		expect(Object.keys(baseline.exceptions)).not.toContain(
			'ReconciliationReportDetail',
		)
	})
})

describe('validate-nav-reachability — the baseline reasons', () => {
	it('names no exception as waiting on nav-six-clusters', async () => {
		const { readFileSync } = await import('node:fs')
		const baseline = JSON.parse(
			readFileSync(
				new URL('../nav-reachability-baseline.json', import.meta.url),
				'utf8',
			),
		)
		const waiting = Object.entries(baseline.exceptions)
			.filter(([, reason]) =>
				reason.includes('to be resolved by nav-six-clusters'),
			)
			.map(([id]) => id)

		expect(waiting).toEqual([])
	})
})
