/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2027 Conduction B.V.
 *
 * The period close detail page is a declared detail page (shillinq#5021):
 * the lifecycle transitions, the close checklist and the reopen with its
 * required reason are manifest config, on the same endpoints the old
 * PeriodCloseDetail.vue called.
 *
 * @spec openspec/specs/bookkeeping-period-close/spec.md#req-pc-006-reopening-a-closed-period-shall-require-elevated-role--audit-trailed-reason
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/bookkeeping-period-close.json'
import manifest from '../../src/manifest.json'

const ROOT = path.resolve(__dirname, '../..')
const registry = fs.readFileSync(path.join(ROOT, 'src/registry.js'), 'utf8')

const page = fragment.pages.find((entry) => entry.id === 'PeriodCloseDetail')
const config = page.config
const action = (id) => config.headerActions.find((entry) => entry.id === id)
const widget = (id) => config.widgets.find((entry) => entry.id === id)
const BASE = '/apps/shillinq/api/period-close/@objectId'
// The controller refuses every call without the administration it acts in (REQ-PC-008).
const ADMINISTRATION = '?administration_id=@object.administrationId'

describe('period close detail page', () => {
	it('is a detail page on the FiscalPeriod schema, not a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.route).toBe('/bookkeeping/period-close/:id')
		expect(page.component).toBeUndefined()
		expect(config.register).toBe('shillinq')
		expect(config.schema).toBe('FiscalPeriod')
		expect(registry).not.toContain('period-close/PeriodCloseDetail.vue')
		expect(fs.existsSync(path.join(ROOT, 'src/components/period-close/PeriodCloseDetail.vue'))).toBe(false)
		expect(fs.existsSync(path.join(ROOT, 'src/modals/ReopenPeriodDialog.vue'))).toBe(false)
	})

	it.each([
		['start-close', 'start-close', 'open'],
		['close-period', 'close', 'closing'],
		['reopen-period', 'reopen', 'closed'],
		['lock-audit', 'lock-audit', 'closed'],
	])('offers %s as a confirmed header action in its own state', (id, verb, state) => {
		const entry = action(id)
		expect(entry.type).toBe('api-call')
		expect(entry.method).toBe('POST')
		expect(entry).not.toHaveProperty('ribbon')
		expect(entry.confirm).toBe(true)
		expect(entry.refresh).toBe(true)
		expect(entry.url).toBe(`${BASE}/${verb}${ADMINISTRATION}`)
		expect(entry.visibleWhen).toEqual({ field: 'state', value: state })
	})

	it('asks for a close reason before it reopens a period', () => {
		expect(action('reopen-period').reason).toMatchObject({ required: true, field: 'closeReason' })
		for (const id of ['start-close', 'close-period', 'lock-audit']) {
			expect(action(id).reason).toBeUndefined()
		}
	})

	it('lets people tick, untick and add checklist items only while the period is open or closing', () => {
		const editable = widget('checklist-editable')
		expect(editable.type).toBe('checklist')
		expect(editable.visibleWhen).toEqual({ field: 'state', op: 'in', value: ['open', 'closing'] })
		expect(editable.content.path).toBe('taskChecklistItems')
		expect(editable.content.checkAction.url).toBe(`${BASE}/checklist/@item.id/resolve${ADMINISTRATION}`)
		expect(editable.content.uncheckAction.url).toBe(`${BASE}/checklist/@item.id/reopen${ADMINISTRATION}`)
		expect(editable.content.addAction.url).toBe(`${BASE}/checklist${ADMINISTRATION}`)
		expect(editable.content.addFields.map((field) => field.key)).toEqual(['category', 'description'])

		const closed = widget('checklist-closed')
		expect(closed.visibleWhen).toEqual({ field: 'state', op: 'in', value: ['closed', 'audit-locked'] })
		expect(closed.content.checkAction).toBeUndefined()
		expect(closed.content.uncheckAction).toBeUndefined()
		expect(closed.content.addAction).toBeUndefined()
	})

	it('shows the assistant flags and the reopen history', () => {
		expect(widget('assistant-flags').content.include).toEqual(['aiFlags'])
		expect(widget('reopen-history').content.include).toEqual(['reopenedHistory'])
	})

	it('links to the trial balance page the app actually routes', () => {
		const trialBalance = manifest.pages.find((entry) => entry.id === 'TrialBalance')
		expect(action('trial-balance').href).toBe(`/index.php/apps/shillinq${trialBalance.route}?periodId=@object.periodId`)
	})
})
