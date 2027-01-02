// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The catalogue report a `?generate=<id>` link asks for, read from the
 * server's own catalogue so the dialog offers the formats the server offers.
 *
 * @param {string} id The report id from the link.
 * @return {Promise<object|null>} The report, or null when the id is empty or unknown.
 * @spec openspec/changes/declarative-pages-g12-reporting-compliance-overview/specs/declarative-pages/spec.md
 */
export async function reportToGenerate(id) {
	if (typeof id !== 'string' || id === '') {
		return null
	}
	const response = await axios.get(
		generateUrl('/apps/shillinq/api/reporting/types'),
	)
	return findReport(response?.data, id)
}

/**
 * The report with the given id in the catalogue the server answers,
 * `{ categories, groups: { <category>: [report, ...] } }`.
 *
 * @param {object|undefined} catalogue The server's answer.
 * @param {string} id The report id.
 * @return {object|null} The report, or null when the catalogue holds none with that id.
 * @spec openspec/changes/declarative-pages-g12-reporting-compliance-overview/specs/declarative-pages/spec.md
 */
function findReport(catalogue, id) {
	const types = Object.values(catalogue?.groups || {}).flat()
	return types.find((report) => report?.id === id) || null
}
