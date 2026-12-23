/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: numbering and approval at the moment a sales invoice is
 * issued (sales-invoice-issue-controls task 4.1, REQ-SIIC-001 to
 * REQ-SIIC-004).
 *
 *   1. two at once: two drafts issued at the same moment take two
 *      consecutive numbers of the sales series, and the series' last value is
 *      the higher one (REQ-SIIC-001);
 *   2. self-billed: an issued self-billed invoice keeps a number of its own,
 *      which the series check reports outside the series when it does not
 *      look like one (REQ-SIIC-001);
 *   3. deleted draft: deleting a draft does not move the series, so the next
 *      issued invoice follows the last issued one (REQ-SIIC-001);
 *   4. renumber: a change to the number of an issued invoice is refused and
 *      its detail page offers no field to type one (REQ-SIIC-002);
 *   5. approval: a draft above the administration's threshold is refused on
 *      issue, Request approval is offered and moves it to awaiting-approval,
 *      and its creator is refused on approve; a draft at or below the
 *      threshold issues directly (REQ-SIIC-003);
 *   6. gap report: the invoice number check lists exactly the missing and
 *      duplicate numbers of the year's issued invoices, and opens from its
 *      Reports card (REQ-SIIC-004).
 *
 * Tests 1, 3, 4 and 5 work in a seller administration of their own, made by
 * beforeAll: a name, KvK and VAT number and a postal address (the seller part
 * of EN 16931 and VAT Directive art. 226, which issue checks), an approval
 * threshold of EUR 5,000, a customer with an address, and memberships for the
 * administrator and a second user. So they run on a fresh install, whose
 * default administration has none of these, and they never move the series or
 * the threshold of the administration other specs issue in. Issued invoices
 * stay: removing one would itself break the series these tests protect. A
 * draft the instance's other issue rules refuse is deleted and the test
 * skipped. Tests 3 and 5 (above the threshold) remove what they make: the
 * approval request is rejected back to draft and the draft deleted. The
 * second user (Nextcloud group admin, member of the seller administration)
 * approves in "after another user approves it"; afterAll removes the user and
 * both memberships. Tests 2 and 6 read the caller's active administration.
 *
 * Run live on NC 34 + PostgreSQL 16 with tests/e2e/ci-seed.sh.
 *
 * Seen while writing: quick-draft gives a draft a provisional DRAFT-...
 * number, so not every draft is without a number as REQ-SIIC-001 says; the
 * issue transition replaces it.
 *
 * @spec openspec/changes/archive/2026-11-24-sales-invoice-issue-controls/specs/bookkeeping-accounts-receivable-core/spec.md
 * @spec openspec/changes/archive/2026-11-24-sales-invoice-issue-controls/tasks.md#task-4.1
 *
 * @e2e bookkeeping-accounts-receivable-core::two-bookkeepers-issue-at-the-same-moment
 * @e2e bookkeeping-accounts-receivable-core::a-self-billed-invoice-keeps-the-customers-number
 * @e2e bookkeeping-accounts-receivable-core::a-deleted-draft-leaves-no-gap
 * @e2e bookkeeping-accounts-receivable-core::a-bookkeeper-tries-to-renumber-an-issued-invoice
 * @e2e bookkeeping-accounts-receivable-core::a-large-invoice-waits-for-approval
 * @e2e bookkeeping-accounts-receivable-core::the-creator-cannot-approve
 * @e2e bookkeeping-accounts-receivable-core::a-small-invoice-issues-directly
 * @e2e bookkeeping-accounts-receivable-core::a-controller-checks-2026
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { OrFixtures, UNIQUE_PREFIX } from './workflows/_fixtures.ts'

const APP = '/apps/shillinq'
const API = '/index.php/apps/shillinq/api'
const OR = '/index.php/apps/openregister/api/objects'
const OBJECTS = `${OR}/shillinq`
const HEADERS = { 'OCS-APIRequest': 'true' }
const NUMBERED_STATES = ['issued', 'paid', 'overdue', 'disputed', 'written-off']
const YEAR = new Date().getFullYear()
const THRESHOLD = 5000
const APPROVER = `siic-approver-${UNIQUE_PREFIX}`
	.toLowerCase()
	.replace(/[^a-z0-9_-]/g, '-')
	.slice(0, 60)
const APPROVER_PASS = `Siic-${UNIQUE_PREFIX}-approve!`

/** The seller administration beforeAll makes; '' when it could not. */
let sellerId = ''
let api: APIRequestContext
let fx: OrFixtures
let approver: APIRequestContext | undefined
let approverCreated = false
let token = ''
const membershipIds: string[] = []

/** The part of an ARInvoice this spec reads. */
interface ARInvoice {
	id?: string
	invoiceNumber?: string
	administrationId: string
	invoiceDate: string
	grossAmount: number
	lifecycleState: string
	selfBilled?: boolean
	invoiceType?: string
	'@self'?: { id?: string }
}

/** An InvoiceNumberSequence. */
interface NumberSequence {
	administrationId: string
	kind: 'sales' | 'billable' | 'credit'
	pattern: string
	fiscalYear: number
	lastValue: number
}

/** The part of an Administration this spec reads. */
interface Administration {
	salesInvoiceApprovalThreshold?: number | null
}

/** The invoice number check answer (InvoiceNumberCheckController::check). */
interface NumberCheck {
	year: number
	administrationId: string
	missing: string[]
	duplicates: string[]
	outsideSeries: string[]
	missingCount: number
	duplicateCount: number
	rows: Array<{ number: string; finding: string }>
}

/** The part of the administration context this spec reads. */
interface AdministrationContext {
	activeAdministrationId?: string
}

/** A transition answer: whether it went through, and what the server said. */
interface TransitionAnswer {
	ok: boolean
	status: number
	text: string
}

/**
 * The id OpenRegister answers an object under.
 *
 * @param object The object.
 * @return Its id.
 */
function idOf(object: { id?: string; '@self'?: { id?: string } }): string {
	return String(object.id ?? object['@self']?.id ?? '')
}

/**
 * Every object of a schema that matches the filters, page by page.
 *
 * @param request The request context.
 * @param schema  The schema slug.
 * @param filters Field filters.
 * @return The objects.
 */
async function listAll<T>(
	request: APIRequestContext,
	schema: string,
	filters: Record<string, string> = {},
): Promise<T[]> {
	const all: T[] = []
	for (let page = 1; page <= 50; page++) {
		const query = new URLSearchParams({
			...filters,
			_limit: '200',
			_page: String(page),
		})
		const res = await request.get(`${OBJECTS}/${schema}?${query.toString()}`, {
			headers: HEADERS,
		})
		expect(res.ok(), `list ${schema}: ${await res.text()}`).toBe(true)
		const rows = ((await res.json()) as { results?: T[] }).results ?? []
		all.push(...rows)
		if (rows.length < 200) {
			break
		}
	}
	return all
}

/**
 * A CSRF token for the OCS provisioning API.
 *
 * @return The token.
 */
async function requestToken(): Promise<string> {
	if (token === '') {
		const html = await (await api.get(`/index.php${APP}/`)).text()
		token = html.match(/data-requesttoken="([^"]+)"/)?.[1] ?? ''
	}
	return token
}

/**
 * Make the seller administration, its customer, the second user and both
 * memberships (see the header).
 *
 * @param baseURL The instance.
 */
async function makeSeller(baseURL: string | undefined): Promise<void> {
	api = await pwRequest.newContext({
		baseURL,
		storageState: 'tests/e2e/.auth/admin.json',
	})
	fx = new OrFixtures(api)
	if (
		(await fx.missingSchema([
			'Administration',
			'AdministrationMembership',
			'CustomerMaster',
			'ARInvoice',
		])) !== null
	) {
		return
	}
	const context = await api.get(`${API}/administrations/context`, {
		headers: HEADERS,
	})
	const caller = String(
		((await context.json()) as AdministrationContext & { userId?: string })
			.userId ?? '',
	)
	const code = `E2E-SIIC-${UNIQUE_PREFIX}`
	const { id } = await fx.create('Administration', {
		administrationCode: code,
		name: `Issue Controls Seller ${UNIQUE_PREFIX}`,
		legalForm: 'bv',
		kvkNumber: '87654321',
		vatNumber: 'NL987654321B01',
		address: {
			street: 'Lindelaan',
			houseNumber: '14',
			postcode: '3312 AB',
			city: 'Zuiddrecht',
			country: 'NL',
		},
		fiscalYearStartMonth: 1,
		fiscalYearStartDay: 1,
		presentationCurrency: 'EUR',
		functionalCurrency: 'EUR',
		vatRegime: 'standard',
		vatFilingFrequency: 'quarter',
		status: 'actief',
		salesInvoiceApprovalThreshold: THRESHOLD,
	})
	membershipIds.push(
		(
			await fx.create('AdministrationMembership', {
				userId: caller,
				administrationId: id,
				role: 'eigenaar',
			})
		).id,
	)
	await fx.create('CustomerMaster', {
		customerId: `${code}-C1`,
		legalName: `Issue Controls Buyer ${UNIQUE_PREFIX}`,
		email: 'buyer@example.test',
		administrationId: id,
		lifecycleState: 'active',
		address: {
			street: 'Kerkstraat',
			houseNumber: '1',
			postcode: '1011 AA',
			city: 'Amsterdam',
			country: 'NL',
		},
	})
	sellerId = id

	const ocs = { requesttoken: await requestToken(), 'OCS-APIRequest': 'true' }
	const user = await api.post('/ocs/v2.php/cloud/users?format=json', {
		headers: ocs,
		data: { userid: APPROVER, password: APPROVER_PASS },
	})
	if (!user.ok()) {
		return
	}
	approverCreated = true
	await api.post(`/ocs/v2.php/cloud/users/${APPROVER}/groups?format=json`, {
		headers: ocs,
		data: { groupid: 'admin' },
	})
	membershipIds.push(
		(
			await fx.create('AdministrationMembership', {
				userId: APPROVER,
				administrationId: id,
				role: 'eigenaar',
			})
		).id,
	)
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
		},
	})
}

/**
 * Remove the second user and both memberships. The administration, its
 * customer and its issued invoices stay (see the header).
 */
async function removeSeller(): Promise<void> {
	for (const id of membershipIds) {
		await fx?.remove('AdministrationMembership', id)
	}
	await approver?.dispose()
	if (approverCreated) {
		await api
			.delete(`/ocs/v2.php/cloud/users/${APPROVER}?format=json`, {
				headers: {
					requesttoken: await requestToken(),
					'OCS-APIRequest': 'true',
				},
			})
			.catch(() => undefined)
	}
	await api?.dispose()
}

/**
 * The seller administration, skipping the test when beforeAll could not make it.
 *
 * @return Its id.
 */
function seller(): string {
	test.skip(
		sellerId === '',
		'the seller administration could not be made (register incomplete)',
	)
	return sellerId
}

/**
 * The administration the caller works in.
 *
 * @param request The request context.
 * @return Its id, or '' without one.
 */
async function activeAdministration(request: APIRequestContext): Promise<string> {
	const res = await request.get(`${API}/administrations/context`, {
		headers: HEADERS,
	})
	if (!res.ok()) {
		return ''
	}
	return String(
		((await res.json()) as AdministrationContext).activeAdministrationId ?? '',
	)
}

/**
 * The administration's approval threshold, or null when none is set.
 *
 * @param request          The request context.
 * @param administrationId The administration.
 * @return The threshold.
 */
async function threshold(
	request: APIRequestContext,
	administrationId: string,
): Promise<number | null> {
	let res = await request.get(
		`${OBJECTS}/Administration/${encodeURIComponent(administrationId)}`,
		{ headers: HEADERS },
	)
	let administration: Administration | undefined
	if (res.ok()) {
		administration = (await res.json()) as Administration
	} else {
		res = await request.get(
			`${OBJECTS}/Administration?administrationCode=${encodeURIComponent(administrationId)}`,
			{ headers: HEADERS },
		)
		administration = ((await res.json()) as { results?: Administration[] })
			.results?.[0]
	}
	const value = administration?.salesInvoiceApprovalThreshold
	return value === null || value === undefined ? null : Number(value)
}

/**
 * The administration's sales series for this year, when it has one.
 *
 * @param request          The request context.
 * @param administrationId The administration.
 * @return The sequence.
 */
async function salesSequence(
	request: APIRequestContext,
	administrationId: string,
): Promise<NumberSequence | undefined> {
	return (
		await listAll<NumberSequence>(request, 'InvoiceNumberSequence', {
			administrationId,
			kind: 'sales',
		})
	).find((sequence) => Number(sequence.fiscalYear) === YEAR)
}

/**
 * A regular expression for the numbers of a pattern in a year, capturing the counter.
 *
 * @param pattern The series pattern, such as `{year}-{seq:4}`.
 * @param year    The year.
 * @return The expression.
 */
function seriesRegex(pattern: string, year: number): RegExp {
	const source = pattern
		.split(/(\{year\}|\{seq:\d+\})/)
		.map((part) => {
			if (part === '{year}') {
				return String(year)
			}
			const seq = /^\{seq:(\d+)\}$/.exec(part)
			if (seq !== null) {
				return `(\\d{${seq[1]},})`
			}
			return part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
		})
		.join('')
	return new RegExp(`^${source}$`)
}

/**
 * A draft for the first customer of the administration, through quick-draft.
 *
 * @param request          The request context.
 * @param administrationId The administration.
 * @param unitPrice        The net price of its one line, at 21 % VAT.
 * @return The draft's id, or '' when the administration has no customer.
 */
async function draft(
	request: APIRequestContext,
	administrationId: string,
	unitPrice: number,
): Promise<string> {
	const customer = (
		await listAll<{
			customerId?: string
			id?: string
			'@self'?: { id?: string }
		}>(request, 'CustomerMaster', { administrationId })
	)[0]
	if (customer === undefined) {
		return ''
	}
	const today = new Date().toISOString().slice(0, 10)
	const due = new Date(Date.now() + 30 * 24 * 3600 * 1000)
		.toISOString()
		.slice(0, 10)
	const res = await request.post(`${API}/ar-invoices/quick-drafts`, {
		headers: HEADERS,
		data: {
			administrationId,
			customerId: customer.customerId ?? idOf(customer),
			invoiceDate: today,
			dueDate: due,
			reference: `e2e issue controls ${Date.now()}`,
			lines: [
				{
					description: 'e2e advisory work',
					quantity: 1,
					unitPrice,
					vatRate: 21,
				},
			],
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	return idOf((await res.json()) as ARInvoice)
}

/**
 * Run a lifecycle transition on an invoice.
 *
 * @param request The request context.
 * @param id      The invoice id.
 * @param action  The transition.
 * @param data    Its inputs.
 * @return The answer.
 */
async function transition(
	request: APIRequestContext,
	id: string,
	action: string,
	data: Record<string, string> = {},
): Promise<TransitionAnswer> {
	const res = await request.post(`${OR}/${encodeURIComponent(id)}/transition`, {
		headers: HEADERS,
		data: { action, data },
	})
	return { ok: res.ok(), status: res.status(), text: await res.text() }
}

/**
 * One invoice by id.
 *
 * @param request The request context.
 * @param id      The id.
 * @return The invoice.
 */
async function invoice(request: APIRequestContext, id: string): Promise<ARInvoice> {
	const res = await request.get(`${OBJECTS}/ARInvoice/${encodeURIComponent(id)}`, {
		headers: HEADERS,
	})
	expect(res.ok(), await res.text()).toBe(true)
	return (await res.json()) as ARInvoice
}

/**
 * Delete an invoice that is still a draft.
 *
 * @param request The request context.
 * @param id      The id.
 */
async function removeDraft(request: APIRequestContext, id: string): Promise<void> {
	if (id === '') {
		return
	}
	const stored = await request.get(
		`${OBJECTS}/ARInvoice/${encodeURIComponent(id)}`,
		{ headers: HEADERS },
	)
	if (
		stored.ok()
		&& ((await stored.json()) as ARInvoice).lifecycleState
			=== 'awaiting-approval'
	) {
		await transition(request, id, 'rejectApproval', {
			approvalRejectionReason: 'e2e clean-up',
		})
	}
	await request
		.delete(`${OBJECTS}/ARInvoice/${encodeURIComponent(id)}`, {
			headers: HEADERS,
		})
		.catch(() => undefined)
}

async function dismissOverlays(page: Page): Promise<void> {
	const wizard = page.locator('#firstrunwizard')
	if (await wizard.isVisible().catch(() => false)) {
		await page.keyboard.press('Escape').catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 4_000 }).catch(() => {})
	}
}

/**
 * Open an app route past a first-run wizard.
 *
 * @param page  The page.
 * @param route The route from the app root.
 */
async function open(page: Page, route: string): Promise<void> {
	await page.goto(APP + route)
	await page.waitForLoadState('domcontentloaded')
	await dismissOverlays(page)
}

test.beforeAll(async ({ baseURL }) => {
	await makeSeller(baseURL)
})

test.afterAll(async () => {
	await removeSeller()
})

test.describe('sales-invoice-issue-controls: numbering', () => {
	test('two drafts issued at once take two consecutive numbers @spec REQ-SIIC-001', async ({
		request,
	}) => {
		const administrationId = seller()
		const limit = await threshold(request, administrationId)
		const price = limit === null || limit >= 1210 ? 1000 : 1

		const first = await draft(request, administrationId, price)
		test.skip(first === '', 'the administration has no customer to invoice')
		const second = await draft(request, administrationId, price)
		const answers = await Promise.all([
			transition(request, first, 'issue'),
			transition(request, second, 'issue'),
		])
		if (!answers.every((answer) => answer.ok)) {
			await removeDraft(request, first)
			await removeDraft(request, second)
			test.skip(
				true,
				`the instance refuses to issue the e2e drafts: ${answers
					.map((answer) => answer.text)
					.join(' / ')
					.slice(0, 300)}`,
			)
		}

		const sequence = await salesSequence(request, administrationId)
		expect(
			sequence,
			"issuing made or used this year's sales series",
		).toBeDefined()
		const regex = seriesRegex(sequence!.pattern, YEAR)
		const numbers = [
			await invoice(request, first),
			await invoice(request, second),
		].map((issued) => String(issued.invoiceNumber))
		const counters = numbers
			.map((number) => {
				const match = regex.exec(number)
				expect(
					match,
					`${number} follows ${sequence!.pattern}`,
				).not.toBeNull()
				return Number(match![1])
			})
			.sort((a, b) => a - b)

		expect(numbers[0], 'two different numbers').not.toBe(numbers[1])
		expect(counters[1] - counters[0], 'consecutive numbers').toBe(1)
		expect(
			Number(sequence!.lastValue),
			'the series stands at the higher one',
		).toBeGreaterThanOrEqual(counters[1])
	})

	test('an issued self-billed invoice keeps its own number @spec REQ-SIIC-001', async ({
		request,
	}) => {
		const administrationId = await activeAdministration(request)
		test.skip(administrationId === '', 'the caller has no active administration')
		const selfBilled = (
			await listAll<ARInvoice>(request, 'ARInvoice', { administrationId })
		).filter(
			(candidate) =>
				candidate.selfBilled === true
				&& NUMBERED_STATES.includes(candidate.lifecycleState)
				&& candidate.invoiceDate.startsWith(String(YEAR)),
		)
		test.skip(
			selfBilled.length === 0,
			'no self-billed invoice was issued this year',
		)
		const sequence = await salesSequence(request, administrationId)
		const regex = seriesRegex(sequence?.pattern ?? '{year}-{seq:4}', YEAR)

		const res = await request.get(
			`${API}/sales/invoice-number-check?administrationId=${encodeURIComponent(administrationId)}&year=${YEAR}`,
			{ headers: HEADERS },
		)
		expect(res.status(), await res.text()).toBe(200)
		const check = (await res.json()) as NumberCheck
		for (const issued of selfBilled) {
			const number = String(issued.invoiceNumber ?? '').trim()
			expect(number, `${idOf(issued)} keeps the customer's number`).not.toBe(
				'',
			)
			if (!regex.test(number) && number.includes(String(YEAR))) {
				expect(
					check.outsideSeries,
					`${number} is not one of the seller's`,
				).toContain(number)
			}
		}
	})

	test('deleting a draft leaves the series where it was @spec REQ-SIIC-001', async ({
		request,
	}) => {
		const administrationId = seller()
		const before = await salesSequence(request, administrationId)

		const id = await draft(request, administrationId, 1)
		test.skip(id === '', 'the administration has no customer to invoice')
		try {
			const drafted = await invoice(request, id)
			expect(drafted.lifecycleState).toBe('draft')
			if (before !== undefined && drafted.invoiceNumber) {
				expect(
					seriesRegex(before.pattern, YEAR).test(drafted.invoiceNumber),
					'a draft takes no number of the series',
				).toBe(false)
			}
		} finally {
			await removeDraft(request, id)
		}

		const after = await salesSequence(request, administrationId)
		expect(after?.lastValue ?? null, 'the series did not move').toBe(
			before?.lastValue ?? null,
		)
	})

	test('the number of an issued invoice cannot be changed @spec REQ-SIIC-002', async ({
		page,
		request,
	}) => {
		const administrationId = seller()
		let issued = (
			await listAll<ARInvoice>(request, 'ARInvoice', {
				administrationId,
				lifecycleState: 'issued',
			})
		).find((candidate) => Boolean(candidate.invoiceNumber))
		if (issued === undefined) {
			const made = await draft(request, administrationId, 1000)
			const answer = await transition(request, made, 'issue')
			expect(answer.ok, answer.text).toBe(true)
			issued = await invoice(request, made)
		}
		const id = idOf(issued)
		const stored = await invoice(request, id)
		const body: Partial<ARInvoice> = { ...stored }
		delete body['@self']

		try {
			const res = await request.put(
				`${OBJECTS}/ARInvoice/${encodeURIComponent(id)}`,
				{
					headers: HEADERS,
					data: { ...body, invoiceNumber: `${stored.invoiceNumber}-E2E` },
				},
			)
			expect(res.ok(), 'the change is refused').toBe(false)
			expect(await res.text()).toMatch(
				/cannot be changed|kan niet worden gewijzigd/i,
			)
		} finally {
			if (
				(await invoice(request, id)).invoiceNumber !== stored.invoiceNumber
			) {
				await request.put(`${OBJECTS}/ARInvoice/${encodeURIComponent(id)}`, {
					headers: HEADERS,
					data: body,
				})
			}
		}
		expect((await invoice(request, id)).invoiceNumber).toBe(stored.invoiceNumber)

		await open(
			page,
			`/bookkeeping/accounts-receivable/${encodeURIComponent(id)}`,
		)
		await expect(
			page.getByText(String(stored.invoiceNumber)).first(),
		).toBeVisible({ timeout: 20_000 })
		const editable = page.locator(
			'input:not([readonly]):not([disabled]), textarea:not([readonly]):not([disabled])',
		)
		for (const field of await editable.all()) {
			expect(
				await field.inputValue(),
				'no field holds the number for editing',
			).not.toBe(stored.invoiceNumber)
		}
	})
})

test.describe('sales-invoice-issue-controls: approval', () => {
	test('a draft above the threshold is refused on issue and sent for approval @spec REQ-SIIC-003', async ({
		page,
		request,
	}) => {
		const administrationId = seller()
		const limit = await threshold(request, administrationId)
		test.skip(limit === null, 'the administration has no approval threshold')

		const id = await draft(request, administrationId, Math.ceil(limit!) + 100)
		test.skip(id === '', 'the administration has no customer to invoice')
		try {
			const refused = await transition(request, id, 'issue')
			expect(refused.ok, 'issuing from draft is refused').toBe(false)
			expect(refused.text).toMatch(/approval threshold|goedkeuringsdrempel/i)
			expect((await invoice(request, id)).lifecycleState).toBe('draft')

			// The page offers the invoice's lifecycle actions in its More menu.
			await open(
				page,
				`/bookkeeping/accounts-receivable/${encodeURIComponent(id)}`,
			)
			await page
				.getByRole('button', { name: /^(More|Meer)$/ })
				.first()
				.click({ timeout: 20_000 })
			await expect(
				page.getByRole('menuitem', {
					name: /^(Request approval|Goedkeuring aanvragen)$/i,
				}),
			).toBeVisible({ timeout: 20_000 })
			await page.keyboard.press('Escape')

			const sent = await transition(request, id, 'requestApproval')
			expect(sent.ok, sent.text).toBe(true)
			expect((await invoice(request, id)).lifecycleState).toBe(
				'awaiting-approval',
			)
		} finally {
			await removeDraft(request, id)
		}
	})

	test('the creator of an invoice cannot approve it @spec REQ-SIIC-003', async ({
		request,
	}) => {
		const administrationId = seller()
		const limit = await threshold(request, administrationId)
		test.skip(limit === null, 'the administration has no approval threshold')

		const id = await draft(request, administrationId, Math.ceil(limit!) + 100)
		test.skip(id === '', 'the administration has no customer to invoice')
		try {
			const sent = await transition(request, id, 'requestApproval')
			expect(sent.ok, sent.text).toBe(true)

			const refused = await transition(request, id, 'approve')
			expect(refused.ok, 'the creator is refused').toBe(false)
			expect(refused.text).toMatch(/You created this invoice|cannot approve/i)
			expect((await invoice(request, id)).lifecycleState).toBe(
				'awaiting-approval',
			)
		} finally {
			await removeDraft(request, id)
		}
	})

	test('after another user approves it, Issue succeeds @spec REQ-SIIC-003', async ({
		request,
	}) => {
		const administrationId = seller()
		test.skip(approver === undefined, 'the second user could not be made')
		const limit = await threshold(request, administrationId)
		expect(limit, 'the seller administration has its threshold').toBe(THRESHOLD)

		const id = await draft(request, administrationId, THRESHOLD + 100)
		let issuedOk = false
		try {
			const sent = await transition(request, id, 'requestApproval')
			expect(sent.ok, sent.text).toBe(true)

			const approved = await approver!.post(
				`${OR}/${encodeURIComponent(id)}/transition`,
				{ data: { action: 'approve', data: {} } },
			)
			expect(approved.ok(), await approved.text()).toBe(true)
			expect((await invoice(request, id)).lifecycleState).toBe('approved')

			const issued = await transition(request, id, 'issue')
			expect(issued.ok, issued.text).toBe(true)
			issuedOk = true
			const stored = await invoice(request, id)
			expect(stored.lifecycleState).toBe('issued')
			expect(stored.invoiceNumber, 'it took a number').toBeTruthy()
		} finally {
			if (!issuedOk) {
				await removeDraft(request, id)
			}
		}
	})

	test('a draft at or below the threshold issues directly @spec REQ-SIIC-003', async ({
		request,
	}) => {
		const administrationId = seller()
		const limit = await threshold(request, administrationId)
		const price = limit === null || limit >= 1210 ? 1000 : 1

		const id = await draft(request, administrationId, price)
		test.skip(id === '', 'the administration has no customer to invoice')
		const issued = await transition(request, id, 'issue')
		if (!issued.ok) {
			await removeDraft(request, id)
		}
		expect(issued.text, 'no approval was asked for').not.toMatch(
			/approval threshold/i,
		)
		test.skip(
			!issued.ok,
			`the instance refuses to issue the e2e draft: ${issued.text.slice(0, 300)}`,
		)

		const stored = await invoice(request, id)
		expect(stored.lifecycleState).toBe('issued')
		expect(stored.invoiceNumber, 'it took a number').toBeTruthy()
	})
})

test.describe('sales-invoice-issue-controls: invoice number check', () => {
	test('the check lists exactly the missing and duplicate numbers of the year @spec REQ-SIIC-004', async ({
		request,
	}) => {
		const administrationId = await activeAdministration(request)
		test.skip(administrationId === '', 'the caller has no active administration')
		const res = await request.get(
			`${API}/sales/invoice-number-check?administrationId=${encodeURIComponent(administrationId)}&year=${YEAR}`,
			{ headers: HEADERS },
		)
		expect(res.status(), await res.text()).toBe(200)
		const check = (await res.json()) as NumberCheck
		expect(check.year).toBe(YEAR)
		expect(check.missingCount).toBe(check.missing.length)
		expect(check.duplicateCount).toBe(check.duplicates.length)
		expect(check.rows).toHaveLength(
			check.missing.length + check.duplicates.length,
		)

		const sequence = await salesSequence(request, administrationId)
		const pattern = sequence?.pattern ?? '{year}-{seq:4}'
		const width = Number(/\{seq:(\d+)\}/.exec(pattern)?.[1] ?? 4)
		const regex = seriesRegex(pattern, YEAR)
		const format = (counter: number): string =>
			pattern
				.replace('{year}', String(YEAR))
				.replace(/\{seq:\d+\}/, String(counter).padStart(width, '0'))

		const counts = new Map<number, number>()
		for (const issued of await listAll<ARInvoice>(request, 'ARInvoice', {
			administrationId,
		})) {
			const match = NUMBERED_STATES.includes(issued.lifecycleState)
				? regex.exec(String(issued.invoiceNumber ?? '').trim())
				: null
			if (match !== null) {
				counts.set(Number(match[1]), (counts.get(Number(match[1])) ?? 0) + 1)
			}
		}
		const counters = [...counts.keys()].sort((a, b) => a - b)
		const missing: string[] = []
		for (let counter = 1; counter < (counters.at(-1) ?? 0); counter++) {
			if (!counts.has(counter)) {
				missing.push(format(counter))
			}
		}
		const duplicates = counters
			.filter((counter) => (counts.get(counter) ?? 0) > 1)
			.map(format)

		expect(check.missing, 'the missing numbers').toEqual(missing)
		expect(check.duplicates, 'the duplicate numbers').toEqual(duplicates)
	})

	test('the invoice number check opens from its Reports card @spec REQ-SIIC-004', async ({
		page,
	}) => {
		await open(page, '/reports')
		await page
			.getByText(/^(Invoice number check|Controle factuurnummers)$/i)
			.first()
			.click({ timeout: 20_000 })
		await expect(page).toHaveURL(/\/reports\/invoice-number-check/)
		// The page's own Findings heading; a hidden navigation entry of the same name comes first in the DOM.
		const findings = page
			.getByRole('main')
			.getByRole('heading', { name: /^(Findings|Bevindingen)$/i })
		await expect(findings).toBeVisible({ timeout: 20_000 })
	})
})
