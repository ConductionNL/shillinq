// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Old page paths that now open a renamed page.
 *
 * A page whose route path was renamed (Dutch to English) keeps its old path
 * working here, so a bookmark or a link in a document still resolves. Each
 * entry names the old path and the id (route name) of the page it opens; the
 * `:` parameters of the old path carry over unchanged.
 *
 * @type {Array<{path: string, name: string}>}
 */
export const LEGACY_PATH_REDIRECTS = [
	{
		path: '/bookkeeping/r-d-subsidies/:subsidieId/kostenposten/:id',
		name: 'CostItemDetail',
	},
	{
		path: '/bookkeeping/dimensions/kostendragers/:id',
		name: 'CostObjectDetail',
	},
]

/**
 * Router records that send each legacy path to the page that replaced it,
 * keeping the route parameters, the query and the hash.
 *
 * @return {Array<object>} vue-router 4 routes config.
 *
 * @spec openspec/specs/nav-clusters/spec.md
 */
export function legacyRedirectRoutes() {
	return LEGACY_PATH_REDIRECTS.map(({ path, name }) => ({
		path,
		redirect: (to) => ({
			name,
			params: to.params,
			query: to.query,
			hash: to.hash,
		}),
	}))
}
