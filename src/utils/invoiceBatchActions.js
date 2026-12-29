// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// sales-invoice-sending 3.2: the "Send selected" bulk action on Accounts
// Receivable. The selection goes to POST /api/ar-invoices/send-batch in the
// active administration; a queued job sends each invoice by its customer's
// delivery method and the bookkeeper is notified when the batch is done.

import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import InvoiceBatchCreateModal from '../modals/InvoiceBatchCreateModal.vue'
import { fetchAdministrationContext } from '../api/administrationApi.js'
import { refusalText } from './refusalText.js'

/**
 * The most invoices one batch sends (InvoiceBatchSendService::MAX_INVOICES).
 */
export const MAX_BATCH_INVOICES = 200

/**
 * The send-batch endpoint.
 *
 * @return {string} The app-relative path.
 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-3.2
 */
export function sendBatchEndpoint() {
	return '/apps/shillinq/api/ar-invoices/send-batch'
}

/**
 * Bulk action "Send selected" on Accounts Receivable.
 *
 * @param {{selectedIds: Array<string>}} scope The selection scope.
 * @return {Promise<object|undefined>} The queued batch, or undefined when nothing was queued.
 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-3.2
 */
export async function sendSelectedInvoices(scope) {
	const ids = selectedInvoiceIds(scope)
	if (ids.length === 0) {
		return undefined
	}
	if (ids.length > MAX_BATCH_INVOICES) {
		showError(t('shillinq', 'Select at most 200 invoices to send at once.'))
		return undefined
	}
	return queueSendBatch(ids)
}

/**
 * The selected invoice ids of a list scope: non-empty strings only.
 *
 * @param {object} scope The list's action scope.
 * @return {string[]}
 */
function selectedInvoiceIds(scope) {
	if (!Array.isArray(scope?.selectedIds)) {
		return []
	}
	return scope.selectedIds.filter((id) => typeof id === 'string' && id !== '')
}

/**
 * Queue a send batch for the ids and say so.
 *
 * @param {string[]} ids The invoice ids.
 * @return {Promise<object|undefined>} The queued batch, or undefined when it failed.
 */
async function queueSendBatch(ids) {
	try {
		const context = await fetchAdministrationContext()
		const response = await axios.post(generateUrl(sendBatchEndpoint()), {
			administrationId: context?.activeAdministrationId || '',
			invoiceIds: ids,
		})
		showSuccess(
			n(
				'shillinq',
				'{count} invoice is being sent. You get a notification when the batch is done.',
				'{count} invoices are being sent. You get a notification when the batch is done.',
				ids.length,
				{ count: ids.length },
			),
		)
		return response.data
	} catch (error) {
		showError(
			refusalText(error, t('shillinq', 'The invoices could not be queued for sending.')),
		)
		return undefined
	}
}

/**
 * Header action "New invoice batch" on Sales invoices and Invoice batches:
 * one set of lines billed to every selected customer (REQ-SIS-004).
 *
 * @return {Promise<unknown>} The dialog's close payload: the created batch, or null.
 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-3.3
 */
export function openInvoiceBatchCreate() {
	return spawnDialog(InvoiceBatchCreateModal, {})
}
