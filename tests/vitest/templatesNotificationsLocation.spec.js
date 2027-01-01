/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Where the seven template and notification leaves live in the navigation, and
 * that each opens by its own route (templates-notifications-settings).
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const shell = read('src/manifest.d.shell.json')
const layout = read('src/menu-layout.json')

const COMMUNICATION = [
	'ConfirmationTemplates',
	'ReminderTemplates',
	'CancellationTemplates',
	'NotificationTriggers',
	'NotificationMonitor',
	'SmsReminderChannels',
]
const SEVEN = [...COMMUNICATION, 'CountTemplates']

/** The child ids of a top-level menu group, across all fragments. */
function childrenOf(groupId) {
	return shell.fragments
	.flatMap((fragment) => fragment.menu ?? [])
	.filter((group) => group.id === groupId)
	.flatMap((group) => (group.children ?? []).map((child) => child.id))
}

const pages = shell.fragments.flatMap((fragment) => fragment.pages ?? [])

describe('templates-notifications-settings', () => {
	/**
	 * @spec openspec/specs/templates-notifications-settings/spec.md#scenario-the-six-communication-leaves-sit-in-communication-and-the-count-templates-in-inventory
	 */
	it('keeps the six communication leaves in Communication and the count templates in Inventory', () => {
		expect(childrenOf('Communicatie')).toEqual(expect.arrayContaining(COMMUNICATION))
		expect(childrenOf('Inventory')).toContain('CountTemplates')
		expect(JSON.stringify(layout.removals ?? [])).not.toMatch(
			new RegExp(SEVEN.join('|')),
		)
	})

	/**
	 * @spec openspec/specs/templates-notifications-settings/spec.md#scenario-every-one-of-the-seven-opens-by-its-own-route
	 */
	it('gives every one of the seven an index page with its own route, and no Settings section', () => {
		for (const id of SEVEN) {
			const page = pages.find((candidate) => candidate.id === id)
			expect(page, id).toBeDefined()
			expect(page.type, id).toBe('index')
			expect(page.route, id).toMatch(/^\/(communication|inventory)\//)
		}

		const settings = pages.find((candidate) => candidate.type === 'settings')
		const sections = JSON.stringify(settings?.config?.sections ?? [])
		expect(sections).not.toContain('templates-notifications')
	})

	/**
	 * @spec openspec/specs/templates-notifications-settings/spec.md#scenario-the-shell-leaves-are-the-ones-the-fragments-declare
	 */
	it('has every leaf and page in the fragment that declares it', () => {
		const sources = {
			ConfirmationTemplates: 'bookings-email-templates',
			ReminderTemplates: 'bookings-email-templates',
			CancellationTemplates: 'bookings-email-templates',
			NotificationTriggers: 'bookings-notification-triggers',
			NotificationMonitor: 'bookings-notification-triggers',
			SmsReminderChannels: 'bookings-sms-reminder-channel',
			CountTemplates: 'inventory-cycle-count',
		}
		for (const [id, fragment] of Object.entries(sources)) {
			const source = read(`src/manifest.d/${fragment}.json`)
			expect(source.pages.map((page) => page.id), id).toContain(id)
			const shellPage = pages.find((page) => page.id === id)
			expect(shellPage.route, id).toBe(source.pages.find((page) => page.id === id).route)
		}
	})
})
