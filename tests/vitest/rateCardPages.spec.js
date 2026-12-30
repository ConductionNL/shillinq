/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The rate-card pages are manifest configuration over the register: the index
 * lists the templates with their status, the audit trail lists the resolved
 * rate records by lookup date and tier, and a record carries what the
 * historical audit needs (rate-card-management).
 *
 * @spec openspec/specs/rate-card-management/spec.md
 */

import { describe, expect, it } from 'vitest'
import { expandPageTemplates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'

const manifest = (await import('../../src/manifest.json')).default
const register = (await import('../../lib/Settings/shillinq_register.json')).default
// Detail pages written as template instances count as pages, as they do at boot.
const pages = expandPageTemplates(manifest, { throwOnError: true }).pages
const page = (id) => pages.find((p) => p.id === id)
const properties = (schema) => register.components.schemas[schema].properties
const keys = (columns) => columns.map((c) => c.key)

describe('RateCards index', () => {
	/** @spec openspec/specs/rate-card-management/spec.md#scenario-rate-cards-index-page-lists-all-templates */
	it('lists the rate card templates with their status and administration', () => {
		const config = page('RateCards').config
		expect(page('RateCards').type).toBe('index')
		expect(config.schema).toBe('RateCardTemplate')
		expect(keys(config.columns)).toEqual(
			expect.arrayContaining(['name', 'lifecycleState', 'administrationId']),
		)
		expect(properties('RateCardTemplate').lifecycleState).toBeDefined()
		expect(properties('RateCardTemplate').administrationId).toBeDefined()
	})
})

describe('RateAuditTrail index', () => {
	/** @spec openspec/specs/rate-card-management/spec.md#scenario-rate-audit-trail-is-queryable */
	it('lists rate records by lookup date, tier and resolved rate, both declared on the schema', () => {
		const config = page('RateAuditTrail').config
		expect(config.schema).toBe('RateRecord')
		expect(keys(config.columns)).toEqual(
			expect.arrayContaining(['lookupDate', 'resolvedTier', 'resolvedRate']),
		)
		expect(properties('RateRecord').lookupDate.format).toBe('date')
		expect(properties('RateRecord').resolvedTier).toBeDefined()
	})
})

describe('RateRecord detail', () => {
	/** @spec openspec/specs/rate-card-management/spec.md#scenario-historical-rate-audit-is-available */
	it('shows the resolved tier, the effective window and the resolved rate of a lookup', () => {
		const detail = page('RateRecordDetail').config
		expect(detail.schema).toBe('RateRecord')
		const shown = detail.widgets.flatMap((w) => w.content?.include ?? [])
		for (const field of [
			'resolvedTier',
			'resolvedRate',
			'effectiveWindowStart',
			'effectiveWindowEnd',
		]) {
			expect(shown).toContain(field)
			expect(properties('RateRecord')[field]).toBeDefined()
		}
	})
})
