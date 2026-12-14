/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The app's own object sidebar forwards the loaded record and its schema
 * object that CnDetailPage publishes on the shared channel, so sidebar tab
 * widgets (InvoiceLayoutPreview on the invoice layout's Preview tab) draw the
 * record instead of their defaults. Rendered server-side, so no DOM is needed.
 *
 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-4.1
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'

const SidebarStub = vi.hoisted(() => ({
	name: 'CnObjectSidebarStub',
	props: ['objectId', 'objectData', 'objectSchema'],
	render() {
		return this.$options._h('div', {
			'data-id': this.objectId,
			'data-object': JSON.stringify(this.objectData),
			'data-schema': JSON.stringify(this.objectSchema),
		})
	},
}))

vi.mock('../../src/store/store.js', () => ({
	initializeStores: vi.fn(async () => {}),
}))
vi.mock('@conduction/nextcloud-vue', async () => {
	const { h: vh } = await import('vue')
	return {
		CnAppRoot: {
			name: 'CnAppRoot',
			render() {
				return vh(
					'main',
					{},
					this.$slots.sidebar
						? this.$slots.sidebar({ pageSidebarComponent: null })
						: [],
				)
			},
		},
	}
})
vi.mock(
	'@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js',
	() => ({ default: SidebarStub }),
)

const { default: App } = await import('../../src/App.vue')
SidebarStub._h = h

/**
 * Render the app shell with the given sidebar channel state.
 *
 * @param {object} published The fields CnDetailPage publishes.
 * @return {Promise<string>} The rendered HTML.
 */
async function renderWith(published) {
	const Shell = {
		extends: App,
		// The SFC is compiled for SSR here; `extends` does not inherit it.
		ssrRender: App.ssrRender,
		data() {
			const own = App.data.call(this)
			Object.assign(own.objectSidebarState, published)
			return own
		},
	}
	return renderToString(
		createSSRApp({
			render: () => h(Shell, { manifest: { menu: [], pages: [] } }),
		}),
	)
}

describe('App object sidebar data', () => {
	beforeAll(() => {
		vi.stubGlobal('window', { OC: { currentUser: { permissions: [] } } })
	})

	it('passes the published object and schema object to the sidebar', async () => {
		const layout = { id: 'layout-1', variant: 'modern', primaryColor: '#1B4F72' }
		const schema = { properties: { variant: { type: 'string' } } }
		const html = await renderWith({
			active: true,
			objectType: 'shillinq-InvoiceLayout',
			objectId: 'layout-1',
			object: layout,
			schemaObject: schema,
		})

		expect(html).toContain('data-id="layout-1"')
		expect(html).toContain('&quot;variant&quot;:&quot;modern&quot;')
		expect(html).toContain('&quot;properties&quot;')
	})

	it('passes null while no object is published', async () => {
		const html = await renderWith({
			active: true,
			objectType: 'x',
			objectId: 'y',
		})

		expect(html).toContain('data-object="null"')
		expect(html).toContain('data-schema="null"')
	})
})
