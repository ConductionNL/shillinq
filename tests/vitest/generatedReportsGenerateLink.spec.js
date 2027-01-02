/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2027 Conduction B.V.
 *
 * GeneratedReportsIndex opens the Generate dialog for the report a
 * `?generate=<id>` link names (the link each catalogue card of the declared
 * Reporting & Compliance page carries), drops the parameter when the dialog
 * closes, and reloads the list after a report was generated. Methods run
 * bound to a fake `this`.
 *
 * @spec openspec/changes/declarative-pages-g12-reporting-compliance-overview/specs/declarative-pages/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import GeneratedReportsIndex from '../../src/components/reporting/GeneratedReportsIndex.vue'
import { reportToGenerate } from '../../src/utils/reportToGenerate.js'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('../../src/utils/reportToGenerate.js', () => ({ reportToGenerate: vi.fn() }))

const VAT = { id: 'vat-return', label: 'BTW-aangifte', formats: ['xml', 'pdf'] }

/**
 * A `this` with the real data() and methods, on a route with the given query.
 *
 * @param {object} query The route query.
 * @return {object} The context.
 */
function ctx(query) {
	return {
		...GeneratedReportsIndex.data.call({}),
		...GeneratedReportsIndex.methods,
		$route: { query },
		$router: { replace: vi.fn() },
		loadGenerated: vi.fn().mockResolvedValue(undefined),
	}
}

describe('GeneratedReportsIndex and a ?generate link', () => {
	beforeEach(() => {
		reportToGenerate.mockReset()
	})

	it('opens the Generate dialog for the report the link names', async () => {
		reportToGenerate.mockResolvedValue(VAT)
		const view = ctx({ generate: 'vat-return' })

		await view.openGenerateFromLink()

		expect(reportToGenerate).toHaveBeenCalledWith('vat-return')
		expect(view.generateReport).toEqual(VAT)
	})

	it('opens nothing for a link without a known report', async () => {
		reportToGenerate.mockResolvedValue(null)
		const view = ctx({})

		await view.openGenerateFromLink()

		expect(view.generateReport).toBeNull()
	})

	it('drops ?generate from the address when the dialog closes', () => {
		const view = ctx({ generate: 'vat-return', period: '2026' })
		view.generateReport = VAT

		view.closeGenerate()

		expect(view.generateReport).toBeNull()
		expect(view.$router.replace).toHaveBeenCalledWith({
			query: { period: '2026' },
		})
	})

	it('reloads the list after a report was generated', async () => {
		const view = ctx({ generate: 'vat-return' })
		view.generateReport = VAT

		await view.onGenerated()

		expect(view.generateReport).toBeNull()
		expect(view.loadGenerated).toHaveBeenCalled()
	})
})
