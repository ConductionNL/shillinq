/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the annual IB47 batch and its statement (people-ib47-statement
 * task 2.2, REQ-DPA-021).
 *
 * The live pass of the change, driven through the routes the page's
 * "Prepare last year's batch" action and the report catalogue call:
 *
 *   1. a payee marked as an IB47 recipient, with EUR 1,200 and EUR 800 paid in
 *      2026 and EUR 500 paid in 2025, is prepared into the 2026 batch with
 *      EUR 2,000, and the downloaded `ib47` statement names that amount;
 *   2. after a further EUR 300 in December, a second prepare of 2026 keeps one
 *      record for the payee, now with EUR 2,300.
 *
 * "Paid" is a payment run in `reconciled` (Ib47BatchService). A run reaches
 * that state only the way the app allows it: it is created as a draft over an
 * open AP invoice of the payee, approved by a second controller (the four-eyes
 * guard refuses the preparer), exported to the bank file, and reconciled by a
 * CAMT.053 statement that books its line (EndToEndId `<runNumber>-1`). The
 * second controller is a throwaway user created and removed by this suite.
 *
 * The administration defaults to the seed's `ADM-001`; `E2E_ADMINISTRATION_ID`
 * names another. The caller is the suite's administrator, whom the prepare
 * route lets through like a payroll officer. The prepared records, the
 * generated report and the throwaway approver are removed afterwards; the
 * reconciled runs stay, as the payment-run lock keeps a paid run.
 *
 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/specs/bookkeeping-detachering-payroll-administratie/spec.md
 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/tasks.md
 *
 * @e2e bookkeeping-detachering-payroll-administratie::a-freelancers-payments-land-in-the-2026-batch
 * @e2e bookkeeping-detachering-payroll-administratie::a-second-prepare-writes-no-duplicate
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP_API = '/index.php/apps/shillinq/api'
const ADMINISTRATION_ID = process.env.E2E_ADMINISTRATION_ID ?? 'ADM-001'
const TAX_YEAR = 2026
const OR_API = '/index.php/apps/openregister/api'
/** The second controller who approves the runs the administrator prepared. */
const APPROVER = `ib47-approver-${UNIQUE_PREFIX}`
	.toLowerCase()
	.replace(/[^a-z0-9_-]/g, '-')
	.slice(0, 60)
const APPROVER_PASS = `Ib47-${UNIQUE_PREFIX}-approve!`
const CONTROLLER_GROUP = 'shillinq_controller'

/** A prepared entry as the prepare route answers it. */
interface PreparedEntry {
	payeeId: string
	recipientName: string
	paymentsTotal: number
	recordId: string
	created: boolean
}

test.describe('people-ib47-statement: the annual IB47 batch and statement', () => {
	let api: APIRequestContext
	let fx: OrFixtures
	let approver: APIRequestContext
	let approverCreated = false
	let token = ''
	const recordIds = new Set<string>()
	const reportIds = new Set<string>()

	/**
	 * The CSRF token shillinq's own write routes need beside the session cookie.
	 *
	 * @return The request token of an authenticated app page.
	 */
	async function requestToken(): Promise<string> {
		if (token === '') {
			const html = await (await api.get('/index.php/apps/shillinq/')).text()
			token = html.match(/data-requesttoken="([^"]+)"/)?.[1] ?? ''
		}
		return token
	}

	/**
	 * POST a JSON body to a shillinq route as the administrator.
	 *
	 * @param path The route below the app's API.
	 * @param data The body.
	 * @return The response.
	 */
	async function post(path: string, data: Record<string, unknown>) {
		return api.post(APP_API + path, {
			headers: {
				requesttoken: await requestToken(),
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data,
		})
	}

	/**
	 * A CAMT.053 statement booking one debit: the line the run exported.
	 *
	 * @param endToEndId The line's EndToEndId (`<runNumber>-1`).
	 * @param amount     The amount in EUR.
	 * @param day        The booking date (YYYY-MM-DD).
	 * @return The statement XML.
	 */
	function camtFor(endToEndId: string, amount: number, day: string): string {
		return (
			'<?xml version="1.0" encoding="UTF-8"?>'
			+ '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02"><BkToCstmrStmt><Stmt>'
			+ `<Id>${endToEndId}</Id>`
			+ `<Ntry><Amt Ccy="EUR">${amount.toFixed(2)}</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts>BOOK</Sts>`
			+ `<BookgDt><Dt>${day}</Dt></BookgDt><ValDt><Dt>${day}</Dt></ValDt>`
			+ `<NtryDtls><TxDtls><Refs><EndToEndId>${endToEndId}</EndToEndId></Refs>`
			+ `<AmtDtls><TxAmt><Amt Ccy="EUR">${amount.toFixed(2)}</Amt></TxAmt></AmtDtls>`
			+ '<RltdPties><CdtrAcct><Id><IBAN>NL91ABNA0417164300</IBAN></Id></CdtrAcct></RltdPties>'
			+ '</TxDtls></NtryDtls></Ntry>'
			+ '</Stmt></BkToCstmrStmt></Document>'
		)
	}

	/**
	 * A payment run that paid the payee, walked draft -> approved -> exported
	 * -> reconciled the way the app allows it.
	 *
	 * @param suffix   Makes the run and invoice numbers unique within this run.
	 * @param payeeId  The payee paid.
	 * @param amount   The line amount in EUR.
	 * @param day      The execution date (YYYY-MM-DD).
	 * @return The run's id and the state the instance stored.
	 */
	async function reconciledRun(
		suffix: string,
		payeeId: string,
		amount: number,
		day: string,
	): Promise<{ id: string; state: string }> {
		const invoiceNumber = `${UNIQUE_PREFIX}-AP-${suffix}`
		await fx.create('APTransaction', {
			invoiceNumber,
			vendorId: payeeId,
			invoiceDate: day,
			dueDate: day,
			currency: 'EUR',
			totalAmount: amount,
			taxAmount: 0,
			administrationId: ADMINISTRATION_ID,
			state: 'draft',
			lines: [
				{ accountNumber: '4000', amount, description: 'Freelance work' },
			],
		})
		const runNumber = `${UNIQUE_PREFIX}-IB47-${suffix}`
		const { id } = await fx.create('PaymentRun', {
			runNumber,
			administrationId: ADMINISTRATION_ID,
			executionDate: day,
			totalAmount: amount,
			currency: 'EUR',
			paymentLines: [
				{
					payeeId,
					creditorIban: 'NL91ABNA0417164300',
					amount,
					apTransactionRef: invoiceNumber,
					requestedExecutionDate: day,
				},
			],
		})

		const approved = await approver.post(
			`${OR_API}/objects/${encodeURIComponent(id)}/transition`,
			{ data: { action: 'approve' } },
		)
		expect(
			approved.status(),
			`approve by the second controller: ${await approved.text()}`,
		).toBe(200)
		const exported = await post(
			`/v1/payment-runs/${encodeURIComponent(id)}/export`,
			{},
		)
		expect(exported.status(), `export: ${await exported.text()}`).toBe(200)
		const reconciled = await post(
			`/v1/payment-runs/${encodeURIComponent(id)}/reconcile`,
			{ contents: camtFor(`${runNumber}-1`, amount, day) },
		)
		expect(reconciled.status(), `reconcile: ${await reconciled.text()}`).toBe(
			200,
		)

		const stored = await fx.get('PaymentRun', id)
		return { id, state: String(stored.lifecycleState ?? '') }
	}

	/**
	 * Prepare the batch of the tax year and return this test's payee entry.
	 *
	 * @param payeeId The payee to pick out.
	 * @return Every prepared entry for the payee (one, when the batch is idempotent).
	 */
	async function prepare(payeeId: string): Promise<PreparedEntry[]> {
		const res = await post('/ib47/batches/prepare', {
			taxYear: String(TAX_YEAR),
			administration_id: ADMINISTRATION_ID,
		})
		test.skip(
			res.status() === 404,
			`the administrator holds no membership of ${ADMINISTRATION_ID}; set E2E_ADMINISTRATION_ID`,
		)
		expect(res.status(), await res.text()).toBe(200)
		const batch = await res.json()
		expect(batch.taxYear).toBe(TAX_YEAR)
		const mine = (batch.prepared ?? []).filter(
			(entry: PreparedEntry) => entry.payeeId === payeeId,
		)
		for (const entry of mine) {
			recordIds.add(String(entry.recordId))
		}
		return mine
	}

	/**
	 * OCS provisioning headers for the administrator's session.
	 *
	 * @return The headers.
	 */
	async function ocsHeaders(): Promise<Record<string, string>> {
		return { requesttoken: await requestToken(), 'OCS-APIRequest': 'true' }
	}

	test.beforeAll(async ({ baseURL }) => {
		api = await pwRequest.newContext({
			baseURL,
			storageState: 'tests/e2e/.auth/admin.json',
		})
		fx = new OrFixtures(api)

		// The four-eyes guard refuses the preparer: a second controller approves.
		const user = await api.post('/ocs/v2.php/cloud/users?format=json', {
			headers: await ocsHeaders(),
			data: { userid: APPROVER, password: APPROVER_PASS },
		})
		expect(
			user.ok(),
			`create the approving controller: ${user.status()} ${await user.text()}`,
		).toBe(true)
		approverCreated = true
		const group = await api.post(
			`/ocs/v2.php/cloud/users/${APPROVER}/groups?format=json`,
			{
				headers: await ocsHeaders(),
				data: { groupid: CONTROLLER_GROUP },
			},
		)
		expect(
			group.ok(),
			`add the approver to ${CONTROLLER_GROUP}: ${group.status()}`,
		).toBe(true)
		// An empty storage state: inside the runner a new context inherits the
		// project's admin session, whose cookie would win over the Basic header.
		approver = await pwRequest.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization:
					'Basic '
					+ Buffer.from(`${APPROVER}:${APPROVER_PASS}`).toString('base64'),
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const id of reportIds) {
			await fx?.remove('GeneratedReport', id)
		}
		for (const id of recordIds) {
			await fx?.remove('IB47Record', id)
		}
		await fx?.cleanup()
		await approver?.dispose()
		if (approverCreated) {
			await api
				.delete(`/ocs/v2.php/cloud/users/${APPROVER}?format=json`, {
					headers: await ocsHeaders(),
				})
				.catch(() => undefined)
		}
		await api?.dispose()
	})

	test("a freelancer's payments land in the 2026 batch, and a second prepare writes no duplicate @spec REQ-DPA-021", async () => {
		const missing = await fx.missingSchema(['Payee', 'PaymentRun', 'IB47Record'])
		test.skip(missing !== null, `the shillinq register lacks ${missing}`)

		const name = `J. de Boer ${UNIQUE_PREFIX}`
		const { id: payeeId } = await fx.create('Payee', {
			vendorNumber: `${UNIQUE_PREFIX}-IB47`,
			name,
			payeeType: 'freelancer',
			paymentTermDays: 30,
			administrationId: ADMINISTRATION_ID,
			lifecycleState: 'active',
			ib47Recipient: true,
			bsn: '123456782',
			ib47PaymentTypeCode: '1',
			address: {
				street: 'Keizersgracht',
				houseNumber: '1',
				postcode: '1015CJ',
				city: 'Amsterdam',
				country: 'NL',
			},
		})

		const runs = [
			await reconciledRun('A', payeeId, 1200, `${TAX_YEAR}-03-15`),
			await reconciledRun('B', payeeId, 800, `${TAX_YEAR}-06-30`),
			await reconciledRun('C', payeeId, 500, `${TAX_YEAR - 1}-11-01`),
		]
		for (const run of runs) {
			expect(run.state, 'the run is paid (reconciled)').toBe('reconciled')
		}

		// Scenario 1: one record with EUR 2,000; the 2025 payment stays out.
		const first = await prepare(payeeId)
		expect(first, 'one record for the payee').toHaveLength(1)
		expect(first[0].paymentsTotal).toBe(2000)
		expect(first[0].recipientName).toBe(name)

		// The statement file names the amount.
		const generated = await post('/reporting/generate', {
			reportType: 'ib47',
			period: String(TAX_YEAR),
			administrationId: ADMINISTRATION_ID,
			format: 'csv',
		})
		expect(generated.status(), await generated.text()).toBe(201)
		const report = await generated.json()
		reportIds.add(String(report.id ?? ''))
		const download = await api.get(String(report.downloadPath), {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(download.status()).toBe(200)
		const csv = await download.text()
		const line = csv.split(/\r?\n/).find((row) => row.includes(name)) ?? ''
		expect(line, 'the statement has a line for the payee').not.toBe('')
		expect(line).toContain('2000.00')
		expect(line.startsWith(String(TAX_YEAR))).toBe(true)

		// Scenario 2: a further EUR 300 in December, then prepare again.
		const december = await reconciledRun('D', payeeId, 300, `${TAX_YEAR}-12-01`)
		expect(december.state).toBe('reconciled')
		const second = await prepare(payeeId)
		expect(second, 'still one record for the payee').toHaveLength(1)
		expect(second[0].paymentsTotal).toBe(2300)
		expect(second[0].created, 'the record is updated in place').toBe(false)
		expect(second[0].recordId).toBe(first[0].recordId)
	})
})
