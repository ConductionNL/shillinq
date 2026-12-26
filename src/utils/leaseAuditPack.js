// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// lease-audit-pack-export 2.1: the "Export audit pack" header action on the
// lease contract page. The server scopes the export to an administration the
// caller is a member of and records it on the audit trail, so the page only
// names the lease and its administration and lets the browser download it.

import { getRequestToken } from '@nextcloud/auth'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'

/**
 * The URL of a lease's audit-pack export.
 *
 * @param {string} leaseId The lease contract's id or slug.
 * @param {string} administrationId The administration the lease belongs to.
 * @return {string} The export URL.
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */
export function leaseAuditPackUrl(leaseId, administrationId) {
	// A browser navigation sends no request-token header, and the route keeps
	// Nextcloud's CSRF check, so the token travels as a query parameter.
	const query = new URLSearchParams({ lease_id: leaseId, administration_id: administrationId })
	const token = getRequestToken()
	if (token) {
		query.set('requesttoken', token)
	}
	return generateUrl('/apps/shillinq/api/leases/audit-pack') + '?' + query.toString()
}

/**
 * The lease's key (its slug, else its object id) and its administration, as strings.
 * The server finds a lease by slug or object id only, so the lease number,
 * a different value, would never match.
 *
 * @param {object|undefined} lease The lease contract.
 * @return {{leaseId: string, administrationId: string}} The two identifiers, empty when absent.
 */
function identifiersOf(lease) {
	return {
		leaseId: String(lease?.['@self']?.slug || lease?.['@self']?.id || lease?.id || ''),
		administrationId: String(lease?.administrationId ?? ''),
	}
}

/**
 * Header action: download the audit pack of the lease on this page.
 *
 * @param {{item: object}} scope The page scope; `item` is the lease contract.
 * @return {boolean} Whether the download was started.
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */
export function exportLeaseAuditPack(scope) {
	const { leaseId, administrationId } = identifiersOf(scope?.item)
	if (!leaseId || !administrationId) {
		showError(t('shillinq', 'This lease has no administration, so its audit pack cannot be exported.'))
		return false
	}
	window.location.assign(leaseAuditPackUrl(leaseId, administrationId))
	return true
}
