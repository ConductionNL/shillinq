/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * nav-clusters REQ-NAVC-005: the effective menu built the way src/main.js
 * builds it (base manifest + fragment shell + menu layout) has at most two
 * levels below a top-level cluster, and the main section shows the cluster
 * entries only.
 *
 * @spec openspec/specs/nav-clusters/spec.md#scenario-no-menu-node-exceeds-depth-2
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { describe, expect, it } from 'vitest'
import manifestShell from '../../src/manifest.d.shell.json'
import bundledManifest from '../../src/manifest.json'
import menuLayout from '../../src/menu-layout.json'

/**
 * Ids of every node that has children whose own children are non-empty
 * (a third level below the top-level entry).
 *
 * @param {Array<object>} menu The effective menu.
 * @return {Array<string>} The offending node ids.
 */
function nodesDeeperThanTwo(menu) {
	const offenders = []
	for (const top of menu) {
		for (const child of top.children ?? []) {
			for (const leaf of child.children ?? []) {
				if ((leaf.children ?? []).length > 0) {
					offenders.push(leaf.id)
				}
			}
		}
	}
	return offenders
}

describe('nav-clusters depth', () => {
	const effective = buildManifest(
		bundledManifest,
		manifestShell.fragments,
		menuLayout,
	)

	it('has no menu node that carries children at the third level', () => {
		expect(nodesDeeperThanTwo(effective.menu)).toEqual([])
	})

	it('walks a real tree: the clusters carry entries below them', () => {
		const groups = effective.menu.flatMap((top) => top.children ?? [])
		expect(groups.length).toBeGreaterThan(7)
	})

	it('the check sees a third level when one exists', () => {
		const menu = [
			{
				id: 'Top',
				children: [
					{
						id: 'Group',
						children: [{ id: 'Leaf', children: [{ id: 'Deep' }] }],
					},
				],
			},
		]
		expect(nodesDeeperThanTwo(menu)).toEqual(['Leaf'])
	})
})
