// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// sales-usage-billing: the named handlers of the meter readings page, the
// "Import readings" header action and the "Rate" bulk action. CnIndexPage
// resolves them through `customComponents` in src/main.js.

import { dispatchObjectsChanged } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import MeterReadingImportModal from '../modals/MeterReadingImportModal.vue'
import { rateReadings } from './usageBilling.js'

/**
 * Bulk action "Rate" on the meter readings page.
 *
 * The page reloads its rows afterwards, so a rated reading shows its status
 * and amount at once.
 *
 * @param {object} scope The bulk scope, with `selectedIds`.
 * @return {Promise<{rated: number, failed: number}>|undefined} The counts.
 * @spec openspec/changes/archive/2026-11-24-sales-usage-billing/tasks.md#task-2.1
 */
export async function rateMeterReadings(scope) {
	const ids = Array.isArray(scope?.selectedIds) ? scope.selectedIds : []
	if (ids.length === 0) {
		return undefined
	}
	const outcome = await rateReadings(ids)
	if (outcome.rated > 0) {
		dispatchObjectsChanged({ register: 'shillinq', schema: 'MeterReading' })
		showSuccess(
			n(
				'shillinq',
				'{count} reading rated.',
				'{count} readings rated.',
				outcome.rated,
				{ count: outcome.rated },
			),
		)
	}
	if (outcome.failed > 0) {
		showError(
			t(
				'shillinq',
				'{count} readings were not rated: they are already rated, or have no rate plan.',
				{ count: outcome.failed },
			),
		)
	}
	return outcome
}

/**
 * Header action "Import readings" on the meter readings page.
 *
 * @return {Promise<unknown>} The dialog's close payload.
 * @spec openspec/changes/archive/2026-11-24-sales-usage-billing/tasks.md#task-2.1
 */
export function openMeterReadingImport() {
	return spawnDialog(MeterReadingImportModal, {})
}
