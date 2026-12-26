/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * CnDetailPage does not read `config.fields`: a detail page that declares only
 * fields shows every schema property, the declared ones behind "Show all N
 * fields". The fields belong in a `data` widget the layout places (#3519,
 * #3528, #3534). A base page a fragment overlays is not checked: the
 * fragment's config (or custom page) is what renders.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const fragmentFiles = fs
	.readdirSync(path.join(ROOT, 'src/manifest.d'))
	.filter((file) => file.endsWith('.json'))
const fragments = fragmentFiles.map((file) => ({
	file: `src/manifest.d/${file}`,
	pages: read(`src/manifest.d/${file}`).pages || [],
}))
const overlaid = new Set(
	fragments.flatMap((fragment) => fragment.pages.map((page) => page.id)),
)
const sources = [
	{
		file: 'src/manifest.json',
		pages: read('src/manifest.json').pages.filter(
			(page) => !overlaid.has(page.id),
		),
	},
	...fragments,
]

// Self-retiring: each entry must still declare fields only, or this test
// fails and asks for the entry to go.
const PENDING = {
	ExpenseCategoryDetail:
		'compact fragment with dotted keys (name.nl); convert by hand',
	GroupEntityDetail:
		'tax-cbcr-and-pillar2-returns, owned by the b-shillinq cbcr change',
	CbcrReturnDetail:
		'tax-cbcr-and-pillar2-returns, owned by the b-shillinq cbcr change',
	GlobeInformationReturnDetail:
		'tax-cbcr-and-pillar2-returns, owned by the b-shillinq cbcr change',
}

function fieldsOnly(page) {
	return (
		page.type === 'detail'
		&& Array.isArray(page.config?.fields)
		&& page.config.fields.length > 0
		&& !(page.widgets ?? []).length
		&& !page.config.widgets
		&& !page.config.layout
	)
}

describe('detail pages place the fields they declare', () => {
	it('declares no detail page with fields only', () => {
		const offenders = sources.flatMap((source) =>
			source.pages
				.filter((page) => fieldsOnly(page) && !PENDING[page.id])
				.map((page) => `${source.file}: ${page.id}`),
		)
		expect(offenders).toEqual([])
	})

	it('keeps no stale pending entry', () => {
		const pages = sources.flatMap((source) => source.pages)
		const stale = Object.keys(PENDING).filter(
			(id) => !pages.some((page) => page.id === id && fieldsOnly(page)),
		)
		expect(stale).toEqual([])
	})
})
