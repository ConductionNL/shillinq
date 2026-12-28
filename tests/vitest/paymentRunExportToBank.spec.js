/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * An operator on an approved payment run's page chooses "Export to bank": the
 * page calls the export route of the run and then shows the exported state and
 * the stored file reference (payment-run-sepa-export, scenario "Operator
 * exports from the detail page").
 *
 * @spec openspec/specs/payment-run-sepa-export/spec.md#scenario-operator-exports-from-the-detail-page
 */

import { describe, expect, it } from 'vitest'

const fs = await import('node:fs')
const manifest = (
	await import('../../src/manifest.d/bookkeeping-accounts-payable-core.json')
).default
const routes = fs.readFileSync(
	new URL('../../appinfo/routes.php', import.meta.url),
	'utf8',
)
const page = manifest.pages.find((p) => p.id === 'PaymentRunDetail')
const exportAction = page.config.headerActions.find((a) => a.id === 'export-to-bank')

describe('PaymentRunDetail: Export to bank', () => {
	it('posts to the export route of this run, which the server declares', () => {
		expect(exportAction.type).toBe('api-call')
		expect(exportAction.method).toBe('POST')
		expect(exportAction.url).toBe(
			'/apps/shillinq/api/v1/payment-runs/@objectId/export',
		)
		expect(routes).toContain(
			"'url' => '/api/v1/payment-runs/{id}/export', 'verb' => 'POST'",
		)
	})

	it('is offered only while the run is approved', () => {
		expect(exportAction.visibleWhen).toEqual({
			field: 'lifecycleState',
			op: 'eq',
			value: 'approved',
		})
	})

	it('shows the exported state and the stored file reference afterwards', () => {
		const shown = page.config.widgets.flatMap((w) => w.content?.include ?? [])
		expect(shown).toContain('lifecycleState')
		expect(shown).toContain('exportedFileRef')
		expect(shown).toContain('exportedAt')
	})
})
