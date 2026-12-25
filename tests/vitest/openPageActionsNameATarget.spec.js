/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * An `open-page` action opens the page its `target` names (nextcloud-vue
 * manifestActionDispatch reads `action.target`). One that names its page in
 * `route` does nothing when clicked: the cash flow page's account check
 * (#3529), the statement pages' way back and the invoice batch and reminder
 * run buttons did exactly that.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const files = [
	'src/manifest.json',
	...fs
		.readdirSync(path.join(ROOT, 'src/manifest.d'))
		.filter((file) => file.endsWith('.json'))
		.map((file) => `src/manifest.d/${file}`),
]
const pages = files.flatMap((file) =>
	(read(file).pages || []).map((page) => ({ file, page })),
)
const pageIds = new Set(pages.map(({ page }) => page.id))

function openPageActions(value, found = []) {
	if (Array.isArray(value)) {
		value.forEach((item) => openPageActions(item, found))
	} else if (value && typeof value === 'object') {
		if (value.type === 'open-page') {
			found.push(value)
		}
		Object.values(value).forEach((item) => openPageActions(item, found))
	}
	return found
}

describe('open-page actions', () => {
	it('name a page that exists in target', () => {
		const broken = pages.flatMap(({ file, page }) =>
			openPageActions(page.config)
				.filter(
					(action) =>
						typeof action.target !== 'string'
						|| !pageIds.has(action.target),
				)
				.map((action) => `${file}: ${page.id} ${action.id}`),
		)
		expect(broken).toEqual([])
	})
})
