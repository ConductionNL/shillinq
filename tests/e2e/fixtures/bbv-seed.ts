/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Seeding helpers for the BBV e2e specs: rows go in through OpenRegister's
 * object API under the administration the pickers read.
 *
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect } from '@playwright/test'

const OR = '/index.php/apps/openregister/api/objects/shillinq'
export const AUTH = {
	Authorization: 'Basic ' + Buffer.from('admin:admin').toString('base64'),
	'OCS-APIRequest': 'true',
	'Content-Type': 'application/json',
}

export interface Row {
	schema: string
	id: string
}

/** Create one object and return its id. */
export async function post(
	request: APIRequestContext,
	schema: string,
	data: object,
): Promise<Row> {
	const r = await request.post(`${OR}/${schema}`, { headers: AUTH, data })
	expect(r.status(), await r.text()).toBeLessThan(300)
	return { schema, id: (await r.json()).id }
}

/** Delete the rows again, newest first. */
export async function remove(
	request: APIRequestContext,
	rows: Row[],
): Promise<void> {
	for (const row of [...rows].reverse()) {
		await request.delete(`${OR}/${row.schema}/${row.id}`, { headers: AUTH })
	}
}

/** The administration id the pickers read. */
export async function activeAdministration(
	request: APIRequestContext,
): Promise<string> {
	const context = await (
		await request.get('/index.php/apps/shillinq/api/administrations/context', {
			headers: AUTH,
		})
	).json()
	expect(context.activeAdministrationId).toBeTruthy()
	return context.activeAdministrationId
}

/** An expense account in the active administration. */
export async function seedAccount(
	request: APIRequestContext,
	administrationId: string,
	number: string,
): Promise<Row> {
	return post(request, 'Account', {
		administrationId,
		accountNumber: number,
		name: 'BBV ' + number,
		accountType: 'expenses',
		currency: 'EUR',
	})
}

/** An active programme of the given year. */
export async function seedProgramme(
	request: APIRequestContext,
	administrationId: string,
	code: string,
	year: number,
): Promise<Row> {
	return post(request, 'BBVProgramme', {
		administrationId,
		programmeCode: code,
		programmeName: 'BBV ' + code,
		fiscalYear: year,
		status: 'active',
	})
}

/** A mapping of an account to a programme. */
export async function seedMapping(
	request: APIRequestContext,
	where: { administrationId: string; account: string; code: string; year: number },
	pct: number,
): Promise<Row> {
	return post(request, 'BudgetBBVMapping', {
		administrationId: where.administrationId,
		glAccountNumber: where.account,
		programmeCode: where.code,
		fiscalYear: where.year,
		allocationPercentage: pct,
		effectiveFrom: `${where.year}-01-01`,
		status: 'active',
	})
}
