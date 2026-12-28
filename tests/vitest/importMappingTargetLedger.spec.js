/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mapping screen lets the bookkeeper pick the target ledger when two
 * ledgers share the target account number, and stores it as `targetLedgerId`
 * on the mapping.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	loadLedgerAccounts,
	saveTargetLedger,
	sharedLedgers,
} from '../../src/utils/importWizard.js'

vi.mock('@nextcloud/axios', () => ({
	default: { post: vi.fn(), patch: vi.fn(), get: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))

const ACCOUNTS = [
	{ id: 'acc-1600-a', accountNumber: '1600', name: 'Creditors' },
	{ id: 'acc-1600-b', accountNumber: '1600', name: 'Creditors, old' },
	{ id: 'acc-1300', accountNumber: '1300', name: 'Debtors' },
]

describe('sharedLedgers', () => {
	it('offers every ledger that carries a number two ledgers share', () => {
		const choices = sharedLedgers(ACCOUNTS, '1600')

		expect(choices.map((choice) => choice.id)).toEqual([
			'acc-1600-a',
			'acc-1600-b',
		])
		expect(choices[0].label).toBe('1600 Creditors (acc-1600-a)')
	})

	it('offers nothing when the number is unique, unknown or empty', () => {
		expect(sharedLedgers(ACCOUNTS, '1300')).toEqual([])
		expect(sharedLedgers(ACCOUNTS, '9999')).toEqual([])
		expect(sharedLedgers(ACCOUNTS, '')).toEqual([])
		expect(sharedLedgers(ACCOUNTS, null)).toEqual([])
		expect(sharedLedgers(undefined, '1600')).toEqual([])
	})

	it('matches the number regardless of surrounding spaces', () => {
		expect(sharedLedgers(ACCOUNTS, ' 1600 ')).toHaveLength(2)
	})
})

describe('saveTargetLedger', () => {
	beforeEach(() => {
		axios.patch.mockReset()
		axios.get.mockReset()
	})

	it('stores the picked ledger as targetLedgerId on the mapping', async () => {
		axios.patch.mockResolvedValue({
			data: { id: 'map 1', targetLedgerId: 'acc-1600-b' },
		})

		const saved = await saveTargetLedger('map 1', 'acc-1600-b')

		expect(axios.patch).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/shillinq/ImportMapping/map%201',
			{ targetLedgerId: 'acc-1600-b' },
		)
		expect(saved.targetLedgerId).toBe('acc-1600-b')
	})

	it('clears the ledger with null when none is picked', async () => {
		axios.patch.mockResolvedValue({ data: {} })

		await saveTargetLedger('map-1', '')

		expect(axios.patch.mock.calls[0][1]).toEqual({ targetLedgerId: null })
	})
})

describe('loadLedgerAccounts', () => {
	beforeEach(() => axios.get.mockReset())

	it('reads the accounts of the administration', async () => {
		axios.get.mockResolvedValue({ data: { results: ACCOUNTS } })

		await expect(loadLedgerAccounts('adm-1')).resolves.toEqual(ACCOUNTS)

		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/shillinq/Account',
			{ params: { administrationId: 'adm-1', _limit: 1000 } },
		)
	})
})

describe('the mapping screen pick', () => {
	it('stores the pick on the mapping and reloads the rows', async () => {
		vi.resetModules()
		vi.doMock('@nextcloud/dialogs', () => ({ getFilePickerBuilder: vi.fn() }))
		vi.doMock('@nextcloud/vue', () => ({
			NcButton: {},
			NcCheckboxRadioSwitch: {},
			NcLoadingIcon: {},
			NcNoteCard: {},
			NcSelect: {},
		}))
		axios.patch.mockReset()
		axios.get.mockReset()
		axios.patch.mockResolvedValue({ data: {} })
		axios.get.mockResolvedValue({
			data: {
				results: [
					{
						id: 'm1',
						sourceCode: '1',
						targetAccount: '1600',
						targetLedgerId: 'acc-1600-b',
					},
				],
			},
		})
		const ImportWizard = (
			await import('../../src/views/import/ImportWizard.vue')
		).default
		const vm = {
			batch: { id: 'b1' },
			mappings: [],
			guarded: async (work) => work(),
			ledgerAccounts: ACCOUNTS,
		}
		vm.ledgerChoices = ImportWizard.methods.ledgerChoices.bind(vm)

		await ImportWizard.methods.pickLedger.call(
			vm,
			{ id: 'm1', targetAccount: '1600' },
			{ id: 'acc-1600-b' },
		)

		expect(axios.patch.mock.calls[0][1]).toEqual({
			targetLedgerId: 'acc-1600-b',
		})
		expect(vm.mappings[0].targetLedgerId).toBe('acc-1600-b')
		const row = vm.mappings[0]
		expect(ImportWizard.methods.pickedLedger.call(vm, row).id).toBe('acc-1600-b')
		expect(
			ImportWizard.methods.ledgerChoices.call(vm, { targetAccount: '1300' }),
		).toEqual([])
	})
})
