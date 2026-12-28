/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The signing audit trail page survives the delegation to docudesk and decidesk
 * as a read-only view: it lists audit-trail entries OpenRegister already holds,
 * offers no write action and no register schema stores a signing trail of its own.
 *
 * @spec openspec/specs/shillinq-delegate-signing/spec.md
 */

import { readdirSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (path) => readFileSync(resolve(root, path), 'utf8')

const page = JSON.parse(read('src/manifest.json')).pages.find(
	(candidate) => candidate.id === 'BookkeepingSigningTrail',
)

describe('the signing audit trail page owns no local trail', () => {
	it('stays a routable page', () => {
		expect(page).toBeDefined()
		expect(page.route).toBe('/bookkeeping/signing-trail')
	})

	it('is a read-only logs page fed by the OpenRegister audit-trail endpoint', () => {
		expect(page.type).toBe('logs')
		expect(page.config.source).toMatch(
			/^\/index\.php\/apps\/openregister\/api\/audit-trails\?/,
		)
	})

	it('declares no write action', () => {
		const writeKeys = [
			'actions',
			'rowActions',
			'headerActions',
			'massActions',
			'create',
			'editable',
			'form',
		]
		for (const key of writeKeys) {
			expect(page.config[key], key).toBeUndefined()
		}
	})

	it('has no register schema that stores a signing trail locally', () => {
		const dir = resolve(root, 'lib/Settings')
		const files = [
			...readdirSync(dir)
				.filter((name) => name.endsWith('.json'))
				.map((name) => `lib/Settings/${name}`),
			...readdirSync(resolve(dir, 'register.d'))
				.filter((name) => name.endsWith('.json'))
				.map((name) => `lib/Settings/register.d/${name}`),
		]
		for (const file of files) {
			expect(read(file), file).not.toMatch(
				/signingTrail|signing_trail|SigningAuditEntry/i,
			)
		}
	})
})
