/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Golden record of the card sections each cluster landing page drew when it was
 * a hand-written wrapper over ClusterOverview. The five landing pages are now
 * manifest links pages (declarative-pages-g12); this spec pins every section
 * and card id, route, query and label to
 * tests/vitest/fixtures/clusterOverviewSections.golden.json, so converting them
 * to config changed nothing a reader sees.
 *
 * @spec openspec/specs/nav-clusters/spec.md#req-navc-002
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const golden = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, 'fixtures/clusterOverviewSections.golden.json'), 'utf8'),
)
const fragment = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.d/nav-six-clusters-landing-pages.json'), 'utf8'),
)
const strip = (text) => text.replace('shillinq:', '')

describe('the cluster landing links pages', () => {
	it.each(Object.keys(golden))('%s declares the sections the hand-written page drew', (name) => {
		const page = fragment.pages.find((p) => p.id === name)
		expect(page.type).toBe('links')
		const expected = golden[name].map((section) => ({
			id: section.id,
			title: strip(section.label),
			cards: section.cards.map((card) => ({ ...card, label: strip(card.label) })),
		}))
		expect(page.config.sections).toStrictEqual(expected)
	})
})
