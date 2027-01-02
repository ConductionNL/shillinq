/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The profit and loss and balance sheet pages (reporting-financial-statements
 * tasks 2.1 and 2.2, REQ-RFS-001, REQ-RFS-002).
 *
 * The profit and loss page is manifest configuration over the statements
 * endpoints; the balance sheet is the report engine page BalanceSheet
 * (balance-sheet-on-the-engine). This
 * test holds the fragment, the Reports cards, the route table, the
 * calculator's response keys and the Dutch catalogue to one contract, so a
 * renamed page, endpoint, response key or untranslated label fails here
 * instead of on a live instance.
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.1
 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.2
 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const root = path.resolve(__dirname, '..', '..')
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8')
const fragment = JSON.parse(
	read('src/manifest.d/reporting-financial-statements.json'),
)
const manifest = JSON.parse(read('src/manifest.json'))
const routes = read('appinfo/routes.php')
const calculator = read('lib/Reporting/StatementCalculator.php')
const comparison = read('lib/Reporting/ProfitLossComparison.php')
const nl = JSON.parse(read('l10n/source/nl.json')).translations
const page = (id) => fragment.pages.find((candidate) => candidate.id === id)
function widget(pageId, id) {
	return page(pageId).config.widgets.find((candidate) => candidate.id === id)
}

/**
 * Every user-visible string of a page config.
 *
 * @param {object} node A config node.
 * @param {Set<string>} found The strings so far.
 * @return {Set<string>} The strings.
 */
function labels(node, found = new Set()) {
	if (Array.isArray(node)) {
		node.forEach((child) => labels(child, found))
	} else if (node && typeof node === 'object') {
		for (const [key, value] of Object.entries(node)) {
			if (
				['label', 'title', 'description', 'emptyText'].includes(key)
				&& typeof value === 'string'
			) {
				found.add(value)
			} else {
				labels(value, found)
			}
		}
	}
	return found
}

describe('profit and loss page (REQ-RFS-001)', () => {
	const id = 'FinancialStatementProfitLoss'

	it('reads the range and both comparisons from the profit and loss endpoint', () => {
		expect(page(id).route).toBe('/reports/profit-and-loss')
		expect(page(id).config.dateRange.enabled).toBe(true)
		for (const entry of page(id).config.widgets) {
			expect(entry.content.endpointSource.url).toBe(
				'/apps/shillinq/api/statements/profit-and-loss',
			)
			expect(entry.content.endpointSource.params).toEqual({
				from: '@workspace.dateFrom?',
				to: '@workspace.dateTo?',
				compare: 'previous-period,previous-year',
			})
		}
		expect(routes).toMatch(
			/'financialStatement#profitAndLoss', 'url' => '\/api\/statements\/profit-and-loss', 'verb' => 'GET'/,
		)
	})

	it('shows each account with the amount, both comparisons and their differences', () => {
		for (const section of ['revenue', 'expense']) {
			const table = widget(id, `profit-loss-${section}-accounts`)
			expect(table.content.endpointSource.responsePath).toBe(section)
			expect(table.content.columns.map((column) => column.key)).toEqual([
				'label',
				'amounts.current',
				'amounts.previous-period',
				'differences.previous-period',
				'amounts.previous-year',
				'differences.previous-year',
			])
		}
		expect(comparison).toMatch(/'revenue' => \$this->section\(/)
		expect(comparison).toMatch(/'expense' => \$this->section\(/)
		expect(comparison).toMatch(/'differences'\] = \$this->differences\(/)
	})

	it("shows the totals the comparison returns, with last year's result", () => {
		expect(widget(id, 'profit-loss-revenue').content.valueField).toBe(
			'totals.revenue.amounts.current',
		)
		expect(widget(id, 'profit-loss-expense').content.valueField).toBe(
			'totals.expense.amounts.current',
		)
		expect(widget(id, 'profit-loss-result').content.valueField).toBe(
			'totals.result.amounts.current',
		)
		expect(widget(id, 'profit-loss-result-last-year').content.valueField).toBe(
			'totals.result.amounts.previous-year',
		)
		expect(comparison).toMatch(
			/return \['amounts' => \$amounts, 'differences' =>/,
		)
	})
})

describe('balance sheet page (REQ-RFS-002, REQ-RFS-003)', () => {
	const engine = manifest.pages.find(
		(candidate) => candidate.id === 'BalanceSheet',
	)
	const accountTables = [
		'balance-assets',
		'balance-liabilities',
		'balance-equity',
		'balance-unclassified',
	]

	it('is the engine page, and the old statements page is gone', () => {
		expect(page('FinancialStatementBalanceSheet')).toBeUndefined()
		for (const id of accountTables) {
			const table = engine.config.widgets.find(
				(candidate) => candidate.id === id,
			)
			expect(table.content.endpointSource.params.templateId).toBe(
				'statement-balance-sheet',
			)
		}
	})

	it('opens the ledger lines of the account behind every account row', () => {
		for (const id of accountTables) {
			const table = engine.config.widgets.find(
				(candidate) => candidate.id === id,
			)
			expect([id, table.content.rowRoute, table.content.rowIdField]).toEqual([
				id,
				'AccountLedgerLines',
				'key',
			])
		}
		const lines = manifest.pages.find(
			(candidate) => candidate.id === 'AccountLedgerLines',
		)
		expect(lines.route).toBe('/ledger/account/:id')
		const table = lines.config.widgets.find(
			(candidate) => candidate.id === 'account-ledger-lines',
		)
		expect(table.content.source).toEqual({
			register: 'shillinq',
			schema: 'GLLine',
			filter: { accountNumber: '@route.id', countsInResult: true },
		})
		expect([table.content.rowRoute, table.content.rowIdField]).toEqual([
			'GeneralLedgerDetail',
			'transactionId',
		])
		expect(lines.config.layout.map((cell) => cell.widgetId)).toEqual([
			'account-ledger-lines',
		])
	})
})

describe('every figure opens the lines behind it (REQ-RFS-003)', () => {
	const tables = [
		['FinancialStatementProfitLoss', 'profit-loss-revenue-accounts'],
		['FinancialStatementProfitLoss', 'profit-loss-expense-accounts'],
	]

	it('routes every profit and loss account row to the lines page by its lines key', () => {
		for (const [pageId, id] of tables) {
			const table = widget(pageId, id)
			expect([id, table.content.rowRoute, table.content.rowIdField]).toEqual([
				id,
				'LedgerLinesForAccount',
				'linesKey',
			])
		}
		expect(calculator).toMatch(
			/'linesKey' => self::accountLinesKey\(account: \$account/,
		)
		expect(comparison).toMatch(
			/\['linesKey'\] = StatementCalculator::accountLinesKey\(/,
		)
	})

	it("has the lines page read the key from its own route and open each line's transaction", () => {
		const lines = page('LedgerLinesForAccount')
		expect(lines.route).toBe('/ledger/lines/:id')
		const table = lines.config.widgets.find(
			(candidate) => candidate.id === 'ledger-lines',
		)
		expect(table.content.endpointSource).toEqual({
			url: '/apps/shillinq/api/statements/lines',
			params: { key: '@route.id' },
			responsePath: 'lines',
		})
		expect([table.content.rowRoute, table.content.rowIdField]).toEqual([
			'GeneralLedgerDetail',
			'transactionId',
		])
		const total = lines.config.widgets.find(
			(candidate) => candidate.id === 'ledger-lines-total',
		)
		expect([
			total.content.endpointSource.params.key,
			total.content.valueField,
		]).toEqual(['@route.id', 'total'])
		expect(routes).toMatch(
			/'financialStatement#accountLines', 'url' => '\/api\/statements\/lines', 'verb' => 'GET'/,
		)
	})

	it('routes the trial balance lines to the same page', () => {
		const trialBalance = manifest.pages.find(
			(candidate) => candidate.id === 'TrialBalanceLines',
		)
		expect(trialBalance.config.rowRoute).toBe('LedgerLinesForAccount')
		expect(calculator).toMatch(/schema: 'TrialBalanceLine'/)
	})
})

describe('both pages', () => {
	it('lay out every widget once, the lines page too', () => {
		for (const entry of fragment.pages) {
			expect(entry.config.layout.map((cell) => cell.widgetId).sort()).toEqual(
				entry.config.widgets.map((candidate) => candidate.id).sort(),
			)
		}
	})

	it('are opened from a card on the Reports page', () => {
		const cards = manifest.pages.find((candidate) => candidate.id === 'Reports')
			.config.cards
		for (const id of ['FinancialStatementProfitLoss', 'BalanceSheet']) {
			const card = cards.find((candidate) => candidate.id === id)
			expect([card.route, card.category]).toEqual([id, 'financial'])
			expect(nl[card.label]).toBeTruthy()
			expect(nl[card.description]).toBeTruthy()
		}
	})

	it('have a Dutch translation for every label', () => {
		const missing = [...labels(fragment.pages)].filter((label) => !nl[label])
		expect(missing).toEqual([])
	})
})
