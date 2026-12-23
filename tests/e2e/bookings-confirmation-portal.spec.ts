/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Appointment confirmation portal: a customer opens the link from the email. A valid link shows the appointment and confirms it; an
 * expired or wrong link is refused with a reason and
 * leaves the appointment pending.
 *
 * Each test creates its own pending appointment and confirmation token through
 * the OpenRegister API (set-up only; the stored token is a bcrypt hash of the
 * raw token in the link, as the app stores it) and removes them afterwards.
 *
 * @e2e bookings-confirm-flow::customer-confirms-appointment-via-web-link
 * @e2e bookings-confirm-flow::token-validation-fails-for-expired-token
 * @e2e bookings-confirm-flow::token-validation-fails-for-wrong-token-string
 * @e2e bookings-confirm-flow::customer-confirms-appointment-from-portal
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolveBaseURL } from './base-url.ts'

const APP = '/index.php/apps/shillinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/shillinq'
const RUN = Date.now()

const RAW_TOKEN = 'e2e-confirm-token-valid'
// password_hash(RAW_TOKEN, PASSWORD_BCRYPT): the form the app stores.
const TOKEN_HASH = '$2y$04$2oeMJ.6pRDOdHSITpoRuGOzjuHYC93N6pLkhxK.ndvxHN9yR2UDsm'

test.describe('Appointment confirmation portal', () => {
	let api: APIRequestContext
	let administrationId = ''
	const created: Array<{ schema: string; id: string }> = []
	let seq = 0

	test.beforeAll(async () => {
		api = await playwrightRequest.newContext({
			baseURL: resolveBaseURL(),
			httpCredentials: {
				username: process.env.NC_ADMIN_USER ?? 'admin',
				password: process.env.NC_ADMIN_PASS ?? 'admin',
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		const ctx = await api.get(`${APP}/api/administrations/context`)
		expect(ctx.ok(), 'the administration context answers').toBe(true)
		administrationId = String(
			((await ctx.json()) as { activeAdministrationId?: string })
				.activeAdministrationId ?? '',
		)
		expect(
			administrationId,
			'the suite user has an active administration',
		).not.toBe('')
	})

	test.afterAll(async () => {
		for (const { schema, id } of created.reverse()) {
			await api.delete(`${OBJECTS}/${schema}/${id}`)
		}
		await api.dispose()
	})

	async function create(
		schema: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const res = await api.post(`${OBJECTS}/${schema}`, { data })
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = (await res.json()) as {
			id?: string
			'@self'?: { id?: string }
		}
		const id = String(body.id ?? body['@self']?.id ?? '')
		expect(id).not.toBe('')
		created.push({ schema, id })
		return id
	}

	/** A pending appointment plus one token in the given state. */
	async function pendingAppointment(tokenState: {
		status: string
		expiresAt: string
	}): Promise<{ appointmentId: string; objectId: string }> {
		seq += 1
		const appointmentId = `E2E-CONFIRM-${RUN}-${seq}`
		const objectId = await create('Appointment', {
			administrationId,
			appointmentId,
			startTime: '2031-05-22T14:30:00Z',
			endTime: '2031-05-22T15:30:00Z',
			serviceId: 'e2e-service',
			resourceId: 'e2e-resource',
			customerId: 'e2e-customer',
			status: 'pending_confirmation',
			notes: `Bring a mat ${RUN}-${seq}`,
		})
		await create('ConfirmationToken', {
			tokenId: `tok-e2e-${RUN}-${seq}`,
			appointmentId,
			tokenString: TOKEN_HASH,
			expiresAt: tokenState.expiresAt,
			status: tokenState.status,
			administrationId,
			createdBy: 'admin',
		})
		return { appointmentId, objectId }
	}

	async function appointmentStatus(objectId: string): Promise<string> {
		const res = await api.get(`${OBJECTS}/Appointment/${objectId}`)
		expect(res.ok()).toBe(true)
		return String(((await res.json()) as { status?: string }).status ?? '')
	}

	const FUTURE = '2099-01-01T00:00:00Z'
	const PAST = '2020-01-01T00:00:00Z'

	test('a customer confirms the appointment from the emailed link', async ({
		page,
	}) => {
		const { appointmentId, objectId } = await pendingAppointment({
			status: 'active',
			expiresAt: FUTURE,
		})
		await page.goto(`${APP}/confirm/${appointmentId}?token=${RAW_TOKEN}`)

		await expect(page.getByTestId('bk-confirm-form')).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByTestId('bk-confirm-form')).toContainText(
			`Bring a mat ${RUN}-${seq}`,
		)
		expect(
			await appointmentStatus(objectId),
			'merely opening the link does not confirm',
		).toBe('pending_confirmation')

		await page.getByTestId('bk-confirm-button').click()
		await expect(page.getByTestId('bk-confirm-success')).toContainText(
			'Appointment confirmed!',
		)
		await expect.poll(() => appointmentStatus(objectId)).toBe('confirmed')
	})

	const refused: Array<{
		title: string
		state: { status: string; expiresAt: string }
		rawToken: string
		message: string
	}> = [
		{
			title: 'an expired link is refused and the appointment stays pending',
			state: { status: 'active', expiresAt: PAST },
			rawToken: RAW_TOKEN,
			message: 'This confirmation link has expired.',
		},
		{
			title: 'a link with the wrong token is refused and the appointment stays pending',
			state: { status: 'active', expiresAt: FUTURE },
			rawToken: 'e2e-confirm-token-wrong',
			message: 'This confirmation link is not valid.',
		},
	]

	for (const scenario of refused) {
		test(scenario.title, async ({ page }) => {
			const { appointmentId, objectId } = await pendingAppointment(
				scenario.state,
			)
			await page.goto(
				`${APP}/confirm/${appointmentId}?token=${scenario.rawToken}`,
			)

			await expect(page.getByTestId('bk-confirm-error')).toContainText(
				scenario.message,
				{ timeout: 30_000 },
			)
			await expect(page.getByTestId('bk-confirm-button')).toHaveCount(0)
			expect(await appointmentStatus(objectId)).toBe('pending_confirmation')
		})
	}
})
