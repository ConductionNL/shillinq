/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2027 Conduction B.V.
 *
 * The WBSO transactions and documents pages are manifest config: endpoint
 * indexes over GET /api/v1/transactions and /api/v1/documents that keep every
 * filter the hand-written views had.
 *
 * @spec openspec/changes/declarative-pages-g1-wbso-lists/specs/declarative-pages/spec.md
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
const documents = manifest.pages.find((entry) => entry.id === 'WbsoDocuments')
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
		const status = page.config.columns.find((column) => column.key === 'status')
		expect(status.enumLabels).toEqual({
			draft: 'Draft',
			posted: 'Posted',
			reversed: 'Reversed',
		})
	})

	it('has no add button, as the endpoint never allows create', () => {
		expect(page.config.showAdd).toBe(false)
	})
})

describe('WbsoDocuments page', () => {
	it('is an endpoint index on the same route, not a custom page', () => {
		expect(documents.type).toBe('index')
		expect(documents.route).toBe('/bookkeeping/documents')
		expect(documents.component).toBeUndefined()
		expect(documents.config.entitySource).toBe('endpoint')
		expect(documents.config.sourceConfig.url).toBe(
			'/apps/shillinq/api/v1/documents',
		)
		expect(documents.config.sourceConfig.rowsPath).toBe('documents')
		expect(registry).not.toContain('WbsoDocumentsView')
	})

	it('offers the status filter as quick filters the endpoint reads as status', () => {
		expect(documents.config.quickFilters.map((tab) => tab.filter)).toEqual([
			{},
			{ status: 'draft' },
			{ status: 'filed' },
			{ status: 'archived' },
		])
	})

	it('offers the type filter as a strip sent as the type parameter', () => {
		expect(
			documents.config.filterStrip.options.map((option) => option.value),
		).toEqual([
			'invoice',
			'receipt',
			'contract',
			'tax-form',
			'bank-statement',
			'memo',
		])
		expect(documents.config.sourceConfig.searchFields.documentType).toEqual({
			param: 'type',
			single: true,
		})
	})

	it('offers the Filed date range as filedFrom and filedTo', () => {
		expect(documents.config.sourceConfig.searchFields.filedDate).toEqual({
			from: { param: 'filedFrom' },
			to: { param: 'filedTo' },
		})
		expect(documents.config.sidebar.fields.filedDate.inputControl).toBe(
			'date-range',
		)
	})

	it('shows the same columns, type and status by label and the file as a link', () => {
		const byKey = Object.fromEntries(
			documents.config.columns.map((column) => [column.key, column]),
		)
		expect(Object.keys(byKey)).toEqual([
			'documentNumber',
			'documentType',
			'documentDate',
			'status',
			'fileReference',
		])
		expect(byKey.documentType.enumLabels['tax-form']).toBe('Tax Form')
		expect(byKey.status.enumLabels.filed).toBe('Filed')
		expect(byKey.fileReference.format).toBe('uri')
		expect(documents.config.showAdd).toBe(false)
	})
})
