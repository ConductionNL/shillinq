/*!
 * SPDX-FileCopyrightText: 2026 Shillinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where OpenRegister lists its integrations and leaves, for the specs that
 * check shillinq's leaves reached it.
 *
 * Two lists, because OpenRegister keeps two:
 * - `GET /api/integrations` answers `{integrations: [...]}`, one row per
 *   registered PROVIDER. A data-provider leaf is on it; a render-surface panel
 *   registered without a provider is not.
 * - The OCS capabilities carry `openregister.integrations.leaves`, one row per
 *   registered LEAF descriptor, panels included. That is the list a host app
 *   discovers a panel from.
 *
 * A leaf is read for one object at
 * `/api/objects/{register}/{schema}/{id}/integrations/{leaf}`, which loads the
 * object first, so the object has to exist.
 */

import type { APIRequestContext } from '@playwright/test'

export const CATALOGUE = '/index.php/apps/openregister/api/integrations'
export const CAPABILITIES = '/ocs/v2.php/cloud/capabilities?format=json'
export const OCS_HEADERS = { 'OCS-APIRequest': 'true' }

/**
 * The ids in an answer of `GET /api/integrations`.
 *
 * @param body The decoded answer.
 * @return The provider ids.
 */
export function catalogueIds(body: Record<string, unknown>): string[] {
	const rows = (body.integrations ?? []) as Array<Record<string, unknown>>

	return rows.map((row) => String(row.id ?? ''))
}

/**
 * The ids of every leaf OpenRegister announces in the OCS capabilities.
 *
 * @param request An authenticated request context.
 * @return The leaf ids, panels included.
 */
export async function capabilityLeafIds(
	request: APIRequestContext,
): Promise<string[]> {
	const response = await request.get(CAPABILITIES, { headers: OCS_HEADERS })
	if (response.ok() === false) {
		throw new Error(`capabilities answered ${response.status()}`)
	}

	const body = await response.json()
	const leaves = (body?.ocs?.data?.capabilities?.openregister?.integrations?.leaves
		?? []) as Array<Record<string, unknown>>

	return leaves.map((leaf) => String(leaf.id ?? ''))
}

/**
 * The URL a leaf is read or appended to for one object.
 *
 * @param host The object: register slug, schema slug and id.
 * @param host.register The register slug.
 * @param host.schema The schema slug.
 * @param host.objectId The object's id.
 * @param leafId The leaf.
 * @return The path.
 */
export function leafRoute(
	host: { register: string; schema: string; objectId: string },
	leafId: string,
): string {
	return `/index.php/apps/openregister/api/objects/${host.register}/${host.schema}/${host.objectId}/integrations/${leafId}`
}
