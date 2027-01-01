/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2027 Conduction B.V.
 *
 * The WBSO transactions page is manifest config: an endpoint index over
 * GET /api/v1/transactions that keeps every filter the hand-written view had.
 *
 * @spec openspec/changes/declarative-pages-g1-transactions/specs/declarative-pages/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(
		new URL(
			'../../src/manifest.d/bookkeeping-wbso-sno-administratie.json',
			import.meta.url,
		),
		'utf8',
	),
)
const page = manifest.pages.find((entry) => entry.id === 'WbsoTransactions')
const registry = readFileSync(
	new URL('../../src/registry.js', import.meta.url),
	'utf8',
)

describe('WbsoTransactions page', () => {
	it('is an endpoint index on the same route, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.route).toBe('/bookkeeping/transactions')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe(
			'/apps/shillinq/api/v1/transactions',
		)
		expect(page.config.sourceConfig.rowsPath).toBe('transactions')
		expect(registry).not.toContain('WbsoTransactionsView')
	})

	it('offers the status filter as quick filters the endpoint reads as status', () => {
		expect(page.config.quickFilters.map((tab) => tab.filter)).toEqual([
			{},
			{ status: 'draft' },
			{ status: 'posted' },
			{ status: 'reversed' },
		])
	})

	it('offers the type filter as a strip sent as the type parameter', () => {
		expect(page.config.filterStrip.field).toBe('transactionType')
		expect(
			page.config.filterStrip.options.map((option) => option.value),
		).toEqual([
			'invoice',
			'receipt',
			'journal-entry',
			'credit-note',
			'debit-note',
		])
		expect(page.config.sourceConfig.searchFields.transactionType).toEqual({
			param: 'type',
			single: true,
		})
	})

	it('offers the From and To dates as a date range sent as dateFrom and dateTo', () => {
		expect(page.config.sourceConfig.searchFields.transactionDate).toEqual({
			from: { param: 'dateFrom' },
			to: { param: 'dateTo' },
		})
		expect(page.config.sidebar.fields.transactionDate.inputControl).toBe(
			'date-range',
		)
	})

	it('shows the same columns, the amount as euros', () => {
		expect(page.config.columns.map((column) => column.key)).toEqual([
			'transactionDate',
			'transactionNumber',
			'transactionType',
			'description',
			'amount',
			'status',
		])
		const amount = page.config.columns.find((column) => column.key === 'amount')
		expect(amount.formatter).toBe('currency')
		expect(amount.formatterOptions.currency).toBe('EUR')
	})

	it('has no add button, as the endpoint never allows create', () => {
		expect(page.config.showAdd).toBe(false)
	})
})
