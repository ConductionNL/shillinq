/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * platform-custom-record-types: the shown own record types become cards, and
 * the generic /records/:schema pages open only a shown type.
 *
 * @spec openspec/changes/archive/2026-11-24-platform-custom-record-types/specs/app-administration/spec.md
 */

import axios from '@nextcloud/axios'
import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import ClusterOverview from '../../src/components/cluster-overview/ClusterOverview.vue'
import fragment from '../../src/manifest.d/platform-custom-record-types.json'
import {
	customRecordGuard,
	fetchShownTypes,
	isShown,
} from '../../src/utils/customRecordTypes.js'

const root = resolve(__dirname, '../..')

const PARKING = {
	slug: 'parkeerplaats',
	title: 'Parkeerplaats',
	description: 'Rented parking spaces',
	icon: null,
}

describe('own record type cards', () => {
	it('links a card with its route params', () => {
		expect(
			ClusterOverview.methods.cardTo({
				route: 'CustomRecords',
				params: { schema: 'parkeerplaats' },
			}),
		).toEqual({ name: 'CustomRecords', params: { schema: 'parkeerplaats' } })
		expect(
			ClusterOverview.methods.cardTo({
				route: 'Journals',
				query: { tab: 'open' },
			}),
		).toEqual({ name: 'Journals', query: { tab: 'open' } })
		expect(ClusterOverview.methods.cardTo({ route: 'Journals' })).toEqual({
			name: 'Journals',
		})
	})
})

describe('reading the shown types', () => {
	it('returns the types the endpoint answers', async () => {
		const get = vi
			.spyOn(axios, 'get')
			.mockResolvedValueOnce({ data: { types: [PARKING] } })
		await expect(fetchShownTypes()).resolves.toEqual([PARKING])
		expect(get.mock.calls[0][0]).toContain(
			'/apps/shillinq/api/custom-record-types',
		)
		get.mockRestore()
	})

	it('counts a failed read as nothing shown', async () => {
		const get = vi.spyOn(axios, 'get').mockRejectedValueOnce(new Error('403'))
		await expect(fetchShownTypes()).resolves.toEqual([])
		get.mockRestore()
	})

	it('matches a slug ignoring case, never an empty one', () => {
		expect(isShown([PARKING], 'Parkeerplaats')).toBe(true)
		expect(isShown([PARKING], 'Invoice')).toBe(false)
		expect(isShown([PARKING], '')).toBe(false)
		expect(isShown([PARKING], undefined)).toBe(false)
	})
})

describe('the own records guard', () => {
	it('lets a shown type through', async () => {
		const guard = customRecordGuard(async () => [PARKING])
		await expect(
			guard({ name: 'CustomRecords', params: { schema: 'parkeerplaats' } }),
		).resolves.toBe(true)
		await expect(
			guard({
				name: 'CustomRecordDetail',
				params: { schema: 'parkeerplaats', id: '1' },
			}),
		).resolves.toBe(true)
	})

	it('sends a shipped or unknown type to the own records page', async () => {
		const guard = customRecordGuard(async () => [PARKING])
		await expect(
			guard({ name: 'CustomRecords', params: { schema: 'Invoice' } }),
		).resolves.toEqual({
			name: 'CustomRecordTypes',
			query: { unavailable: 'Invoice' },
		})
		await expect(
			guard({
				name: 'CustomRecordDetail',
				params: { schema: 'Invoice', id: '7' },
			}),
		).resolves.toEqual({
			name: 'CustomRecordTypes',
			query: { unavailable: 'Invoice' },
		})
	})

	it('leaves every other route alone without asking the server', async () => {
		const fetchTypes = vi.fn()
		await expect(
			customRecordGuard(fetchTypes)({ name: 'Journals', params: {} }),
		).resolves.toBe(true)
		expect(fetchTypes).not.toHaveBeenCalled()
	})
})

describe('the own records page', () => {
	const page = fragment.pages.find((p) => p.id === 'CustomRecordTypes')

	it('is a links page, declared without a component of its own', () => {
		expect(page.type).toBe('links')
		expect(page.component).toBeUndefined()
		expect(existsSync(resolve(root, 'src/components/custom-records/CustomRecordTypes.vue'))).toBe(false)
		expect(readFileSync(resolve(root, 'src/registry.js'), 'utf8')).not.toMatch(/CustomRecordTypes/)
	})

	it('draws one card per shown type from the endpoint, each opening its list page', () => {
		expect(page.config.sections).toHaveLength(1)
		expect(page.config.sections[0].cardsFrom).toEqual({
			url: '/apps/shillinq/api/custom-record-types',
			responsePath: 'types',
			route: 'CustomRecords',
			param: 'schema',
			idField: 'slug',
			labelField: 'title',
			descriptionField: 'description',
		})
	})

	it('says so when no type is shown, and when a typed URL named one that is not', () => {
		expect(page.config.sections[0].emptyText).toMatch(/administrator can show record types/)
		expect(page.config.emptyLabel).toBe('No own records yet')
		expect(page.config.notice).toEqual({
			fromQuery: 'unavailable',
			text: 'The record type "{value}" is not available in shillinq.',
		})
	})

	it('is the page the guard sends a refused URL to, with the slug in the query', async () => {
		const guard = customRecordGuard(async () => [])
		await expect(
			guard({ name: 'CustomRecords', params: { schema: 'Invoice' } }),
		).resolves.toEqual({ name: page.id, query: { unavailable: 'Invoice' } })
	})
})

describe('the own records fragment', () => {
	it('routes the list and detail pages by the schema in the address', () => {
		const pages = Object.fromEntries(
			fragment.pages.map((page) => [page.id, page]),
		)
		expect(pages.CustomRecordTypes).toMatchObject({
			route: '/records',
			type: 'links',
		})
		expect(pages.CustomRecordTypes.component).toBeUndefined()
		expect(pages.CustomRecords).toMatchObject({
			route: '/records/:schema',
			type: 'index',
			config: {
				register: 'shillinq',
				schema: '@route.schema',
				rowRoute: 'CustomRecordDetail',
			},
		})
		expect(pages.CustomRecordDetail).toMatchObject({
			route: '/records/:schema/:id',
			type: 'detail',
			config: { register: 'shillinq', schema: '@route.schema' },
		})
	})

	it('switches each own record type through the admin endpoint', () => {
		const content = fragment.adminTab.widget.content
		expect(fragment.adminTab.widget.type).toBe('toggle-table')
		expect(content.source).toMatchObject({
			url: '/apps/shillinq/api/custom-record-types/available',
			path: 'types',
			key: 'slug',
			label: 'title',
		})
		expect(content.bind).toEqual({
			mode: 'map',
			url: '/apps/shillinq/api/custom-record-types/available',
			path: 'shown',
		})
		expect(content.save).toEqual({
			url: '/apps/shillinq/api/custom-record-types',
			method: 'PATCH',
			payload: { slug: '{field}', shown: '{value}' },
		})
	})
})
