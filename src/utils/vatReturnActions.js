// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The BTW return's actions. "Prepare return" is a header action on the
// index (tax-vat-return-from-books 2.3); Submit, Reopen, Record confirmation
// and Finalize are header actions on the detail page (bookkeeping-vat-btw-filing
// REQ-VBTW-005, REQ-TVRB-001, REQ-TDF-001). They are in src/manifestActions.js,
// which feeds both handler maps.

import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import PrepareVatReturnModal from '../modals/PrepareVatReturnModal.vue'

/**
 * Header action: open the Prepare return dialog.
 *
 * @return {Promise<unknown>} The dialog's close payload.
 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-2.3
 */
export function openPrepareVatReturn() {
	return spawnDialog(PrepareVatReturnModal, {})
}

/**
 * The id of the return the action runs on, or '' without one.
 *
 * @param {{item?: object, objectId?: string}|null} scope The page scope.
 * @return {string} The id.
 */
export function vatReturnIdOf(scope) {
	const item = scope?.item
	const id = item?.id ?? item?.['@self']?.id ?? scope?.objectId ?? ''
	return typeof id === 'string' ? id : String(id)
}

/**
 * The words of a refusal: the server's message (a failing check, "SBR filing
 * is not configured: ..."), else its error when that is a sentence, else a
 * fallback. A bare error code such as vat-return-checks-failed is never shown.
 *
 * @param {unknown} error The axios failure.
 * @param {string} fallback The words when the server said nothing readable.
 * @return {string} The text.
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#requirement-checks-run-on-the-vat-return-and-block-filing-when-they-fail-req-tvrb-001
 */
export function vatReturnErrorText(error, fallback) {
	const data = error?.response?.data
	if (data && typeof data.message === 'string' && data.message !== '') {
		return data.message
	}
	if (data && typeof data.error === 'string' && /\s/.test(data.error)) {
		return data.error
	}
	return fallback
}

/**
 * POST one request for the return, toast the outcome and refresh the page.
 *
 * @param {object} scope The page scope.
 * @param {string} url The app-relative address.
 * @param {object|undefined} body The request body.
 * @param {string} done The words on success.
 * @param {string} failed The words when the server gave none.
 * @return {Promise<object|null>} The answer, or null when nothing changed.
 */
async function runOnReturn(scope, url, body, done, failed) {
	if (vatReturnIdOf(scope) === '') {
		return null
	}
	try {
		const response = await axios.post(generateUrl(url), body)
		showSuccess(done)
		emit('cn:page:refresh', {})
		return response?.data ?? {}
	} catch (error) {
		showError(vatReturnErrorText(error, failed))
		return null
	}
}

/**
 * Header action: submit a draft return. The server runs the blocking checks
 * first and names the one that fails; without a filing connection it says so
 * and the return stays in draft.
 *
 * @param {{item: object}} scope The page scope.
 * @return {Promise<object|null>} The answer, or null when it was refused.
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#requirement-a-vat-return-is-filed-through-its-xbrl-instance-req-tdf-001
 */
export function submitVatReturn(scope) {
	const id = encodeURIComponent(vatReturnIdOf(scope))
	return runOnReturn(
		scope,
		'/apps/shillinq/api/vat-returns/' + id + '/submit',
		undefined,
		t('shillinq', 'The return is submitted.'),
		t('shillinq', 'Unable to submit VAT return'),
	)
}

/**
 * Header action: reopen a submitted return as a draft.
 *
 * @param {{item: object}} scope The page scope.
 * @return {Promise<object|null>} The answer, or null when it was refused.
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#requirement-req-vbtw-005-the-vatreturn-lifecycle-shall-be-declarative-per-adr-031
 */
export function reopenVatReturn(scope) {
	const id = encodeURIComponent(vatReturnIdOf(scope))
	return runOnReturn(
		scope,
		'/apps/shillinq/api/vat-returns/' + id + '/rebase',
		undefined,
		t('shillinq', 'The return is a draft again.'),
		t('shillinq', 'Unable to rebase VAT return'),
	)
}

/**
 * Run one of the return's lifecycle transitions through OpenRegister.
 *
 * @param {object} scope The page scope.
 * @param {string} action The transition: verify or file.
 * @param {string} done The words on success.
 * @return {Promise<object|null>} The answer, or null when it was refused.
 */
function transitionVatReturn(scope, action, done) {
	const id = encodeURIComponent(vatReturnIdOf(scope))
	return runOnReturn(
		scope,
		'/apps/openregister/api/objects/' + id + '/transition',
		{ action },
		done,
		t('shillinq', 'The return could not be changed.'),
	)
}

/**
 * Header action: record that the Belastingdienst confirmed receipt.
 *
 * @param {{item: object}} scope The page scope.
 * @return {Promise<object|null>} The answer, or null when it was refused.
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#requirement-req-vbtw-005-the-vatreturn-lifecycle-shall-be-declarative-per-adr-031
 */
export function recordVatReturnConfirmation(scope) {
	return transitionVatReturn(scope, 'verify', t('shillinq', 'The confirmation is recorded.'))
}

/**
 * Header action: make a confirmed return final.
 *
 * @param {{item: object}} scope The page scope.
 * @return {Promise<object|null>} The answer, or null when it was refused.
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#requirement-req-vbtw-005-the-vatreturn-lifecycle-shall-be-declarative-per-adr-031
 */
export function finalizeVatReturn(scope) {
	return transitionVatReturn(scope, 'file', t('shillinq', 'The return is final.'))
}
