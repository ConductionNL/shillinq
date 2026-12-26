/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Board ShReceivables: Receivables management. The page keeps its id and
 * route, the five age tiles split the open invoices without overlap, the board
 * tabs are a tabs widget with a count on the lists that have one, and the
 * list and the cards read fields the schemas carry.
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { bodyWidgets, contentOf } from './helpers/widgetDialect.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const actions = fs.readFileSync(path.join(ROOT, 'src/manifestActions.js'), 'utf8')
const page = manifest.pages.find((p) => p.id === 'ARAging')
const widgets = Object.fromEntries(bodyWidgets(page).map((w) => [w.id, w]))
const OPEN = ['issued', 'overdue', 'disputed']

describe('Receivables management board', () => {
	it('keeps its id and route, now as a dashboard', () => {
		expect(page.route).toBe('/bookkeeping/ar-aging')
		expect(page.type).toBe('dashboard')
	})

	it('splits the open invoices into five age buckets by due date', () => {
		const dues = page.config.kpiRow.map((id) => {
			const source = contentOf(widgets[id]).source
			expect(source.schema).toBe('ARInvoice')
			expect(source.metric).toBe('sum')
			expect(source.field).toBe('grossAmount')
			expect(source.filter.lifecycleState).toEqual(OPEN)
			expect(contentOf(widgets[id]).caption).toBe('{ratio}% of open')
			expect(contentOf(widgets[id]).captionSource).toEqual({
				kind: 'ratio',
				denominator: {
					metric: 'sum',
					field: 'grossAmount',
					filter: { lifecycleState: OPEN },
				},
			})
			return source.filter.dueDate
		})
		expect(dues).toEqual([
			{ gte: '@today' },
			{ gte: '@today-30d', lt: '@today' },
			{ gte: '@today-60d', lt: '@today-30d' },
			{ gte: '@today-90d', lt: '@today-60d' },
			{ lt: '@today-90d' },
		])
	})

	it('lists the open invoices with their reminder step', () => {
		const table = contentOf(widgets['open-invoices'])
		expect(table.source.filter.lifecycleState).toEqual(OPEN)
		expect(table.columns.map((c) => c.key)).toContain('dunning.currentStage')
		expect(table.rowRoute).toBe('ARInvoiceDetail')
		expect(table.columns[0]).toMatchObject({
			key: 'customerId',
			resolve: { register: 'shillinq', schema: 'CustomerMaster' },
		})
	})

	it('starts a round through a handler shillinq provides', () => {
		const start = page.config.headerActions.find(
			(a) => a.id === 'dunning-next-run',
		)
		expect(start.handler).toBe('openDunningNextRun')
		expect(actions).toContain('openDunningNextRun,')
	})

	it('draws the board tabs as a tabs widget over the four lists', () => {
		const tabs = widgets['receivables-tabs']
		expect(tabs.widgetKey).toBe('tabs')
		expect(contentOf(tabs).tabs.map((t) => [t.widgetId, t.label])).toEqual([
			['open-invoices', 'Open balance'],
			['reminder-runs', 'Reminder runs'],
			['payment-request-table', 'Payment requests'],
			['provider-payouts', 'Provider payouts'],
		])
		for (const tab of contentOf(tabs).tabs) {
			expect(widgets[tab.widgetId].widgetKey).toBe('object-table')
		}
		expect(contentOf(tabs).showActions).toBe(false)
		expect(widgets['open-invoices'].headerLink.route).toBe('AccountsReceivable')
		expect(contentOf(tabs).tabs[0].countFrom).toBeUndefined()
		expect(contentOf(tabs).tabs.slice(1).map((t) => t.countFrom)).toEqual([
			'widget',
			'widget',
			'widget',
		])
	})

	it('lists the provider payouts from fields ProviderPayout carries', () => {
		const fragment = JSON.parse(
			fs.readFileSync(
				path.join(
					ROOT,
					'lib/Settings/register.d/receivables-provider-payouts.json',
				),
				'utf8',
			),
		)
		const schema = fragment.components.schemas.ProviderPayout
		const table = contentOf(widgets['provider-payouts'])
		expect(table.source).toMatchObject({
			register: 'shillinq',
			schema: 'ProviderPayout',
			order: { settledAt: 'desc' },
		})
		for (const column of table.columns) {
			expect(Object.keys(schema.properties)).toContain(column.key)
		}
		expect(table.columns.map((c) => c.key)).toEqual([
			'provider',
			'settledAt',
			'amountNet',
			'amountFees',
			'matchedLineCount',
			'unmatchedLineCount',
			'state',
		])
	})

	it('counts the reminder runs and the payment requests from their schemas', () => {
		expect(contentOf(widgets['reminder-runs']).source).toMatchObject({
			register: 'shillinq',
			schema: 'DunningRun',
		})
		expect(contentOf(widgets['reminder-runs']).rowRoute).toBe('DunningRunDetail')
		expect(contentOf(widgets['payment-request-table']).source).toMatchObject({
			register: 'shillinq',
			schema: 'PaymentRequest',
		})
		expect(contentOf(widgets['payment-request-table']).rowRoute).toBe(
			'PaymentRequestDetail',
		)
	})

	it('keeps the payment requests card below the tabs', () => {
		const tabs = widgets['receivables-tabs']
		const requests = widgets['payment-requests']
		expect(requests.gridY).toBeGreaterThanOrEqual(tabs.gridY + tabs.gridHeight)
		expect(requests.widgetKey).toBe('record-list')
	})

	it('places every grid widget once, inside 12 columns', () => {
		for (const l of Object.values(widgets)) {
			expect(l.gridX + l.gridWidth).toBeLessThanOrEqual(12)
		}
	})
})
