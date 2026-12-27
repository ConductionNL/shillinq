<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<CnAdminSettingsShell
		appId="shillinq"
		appName="Shillinq"
		look="board"
		title="Shillinq"
		:tabs="tabs"
		tabsVariant="underline"
		lazyTabs
		tabInFragment
		:breadcrumbs="breadcrumbs"
		:breadcrumbNote="
			t('shillinq', 'only for administrators, each section saves on its own')
		"
		docUrl="https://shillinq.conduction.nl/docs/intro"
		@tabChange="activeTab = $event"
		@reimported="onReimported">
		<CnSettingsFieldsSection
			appId="shillinq"
			:name="t('shillinq', 'Configuration')"
			:description="
				t(
					'shillinq',
					'The register Shillinq keeps its data in, and where a payment sends a person back to.',
				)
			"
			:url="settingsUrl"
			:fields="configurationFields"
			data-testid="admin-section-configuration" />

		<CnSettingsFieldsSection
			appId="shillinq"
			:name="t('shillinq', 'Revenue accounts for payment requests')"
			:description="
				t(
					'shillinq',
					'The ledger account a paid request books against, per kind of request. A paid request whose kind has no account waits until one is set.',
				)
			"
			:url="revenueAccountsUrl"
			:fields="revenueAccountFields"
			data-testid="admin-section-revenue-accounts" />

		<CnSettingsFieldsSection
			appId="shillinq"
			:name="t('shillinq', 'Pipelinq integration')"
			:description="
				t(
					'shillinq',
					'The connection to Pipelinq, which adds customer details to bookings.',
				)
			"
			:url="pipelinqSettingsUrl"
			saveMethod="POST"
			:saveAll="true"
			:fields="pipelinqFields"
			data-testid="admin-section-pipelinq" />

		<template #tab-exchange-rates>
			<CnSettingsFieldsSection
				appId="shillinq"
				:name="t('shillinq', 'Exchange rates')"
				:description="
					t(
						'shillinq',
						'Whether the daily exchange-rate import runs. Rates themselves are kept on the exchange rates page.',
					)
				"
				:url="fxImportStatusUrl"
				:fields="fxImportStatusFields"
				data-testid="admin-section-exchange-rates" />
		</template>

		<!-- Corporate tax (ADR-079: no settings page inside the app; the former
		     in-app Vpb settings page lives here). -->
		<template #tab-vpb>
			<CnSettingsFieldsSection
				appId="shillinq"
				:name="t('shillinq', 'Deadline reminders')"
				:description="
					t(
						'shillinq',
						'On which days before a tax deadline the people who follow it get a reminder.',
					)
				"
				:url="settingsUrl"
				:fields="vpbFields"
				data-testid="admin-section-vpb" />
		</template>

		<template
			v-for="section in pageSections"
			:key="section.id"
			#[`tab-${section.id}`]>
			<CnSettingsSection
				wide
				:name="section.name"
				:description="section.description"
				:data-testid="`admin-section-${section.id}`">
				<CnToggleTableWidget
					v-if="section.widget"
					:content="section.widget.content" />
				<NcButton :href="section.href">
					{{ section.linkLabel }}
				</NcButton>
			</CnSettingsSection>
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import {
	CnAdminSettingsShell,
	CnSettingsFieldsSection,
	CnSettingsSection,
	CnToggleTableWidget,
} from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import customRecordTypesFragment from '../../manifest.d/platform-custom-record-types.json'
import requiredFieldsFragment from '../../manifest.d/platform-required-fields.json'
import { initializeStores } from '../../store/store.js'

export default {
	name: 'AdminRoot',
	components: {
		CnAdminSettingsShell,
		CnSettingsFieldsSection,
		CnSettingsSection,
		CnToggleTableWidget,
		NcButton,
	},

	/**
	 * Library widgets on this page translate their manifest labels through
	 * the app's catalogue.
	 *
	 * @return {{cnTranslate: Function}}
	 * @spec openspec/specs/app-administration/spec.md
	 */
	provide() {
		return {
			cnTranslate: (text) => this.t('shillinq', text),
		}
	},

	data() {
		return {
			storesReady: false,
			// The open tab is the address fragment the shell writes (ADR-004 Settings).
			activeTab: (window.location.hash || '').replace(/^#/, '') || 'general',

			requiredFieldCount: null,
		}
	},

	computed: {
		/**
		 * Where the app's own settings are read and saved.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-1
		 */
		settingsUrl() {
			return generateUrl('/apps/shillinq/api/settings')
		},

		/**
		 * The app's own settings: the register (chosen from the registers
		 * OpenRegister has, not typed), the portal return address and the
		 * folder the OECD XML schemas are read from.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-1
		 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
		 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-010)
		 * @spec openspec/changes/archive/2026-11-29-sandbox-payments-switch/tasks.md#task-1
		 */
		configurationFields() {
			return [
				{
					key: 'register',
					label: 'Register',
					type: 'select',
					optionsUrl: generateUrl('/apps/openregister/api/registers'),
					optionsPath: 'results',
					optionLabel: 'title',
					optionValue: 'slug',
					required: true,
				},
				{
					key: 'portal_payment_redirect_url',
					label: 'Portal return address',
					type: 'text',
					pattern: '^https://.+',
					patternMessage: 'Use an address that starts with https://',
					hint: 'Where the checkout sends a person back after paying. Use the address of your portal, starting with https://. Leave it empty to send them to Nextcloud.',
				},
				{
					key: 'oecd_xsd_folder',
					label: 'OECD schema folder',
					type: 'text',
					pattern: '^/.*',
					patternMessage:
						'Use an absolute path on the server, starting with /',

					hint: 'The folder on the server holding the OECD XML schemas you downloaded (oecd-cbc-v2.0 and oecd-gir-2025-01). Country-by-country and minimum tax files are refused until it holds them.',
				},
				...this.generalFields,
			]
		},

		/**
		 * The reporting year, the default payment term and the sandbox switch.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
		 */
		generalFields() {
			return [this.reportingYearField, this.paymentTermField, this.sandboxPaymentsField]
		},

		/**
		 * The year the app reports on; the Iv3 dashboard's "this year" figures count it.
		 *
		 * @return {object}
		 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
		 */
		reportingYearField() {
			return {
				key: 'fiscalYear',
				label: 'Reporting year',
				type: 'text',
				pattern: '^[0-9]{4}$',
				patternMessage: 'Use four digits, such as 2026',
				hint: 'The year the Iv3 dashboard counts as this year. In January set it to the year you are still closing. Leave it empty to use the current calendar year.',
			}
		},

		/**
		 * The default payment term, in days, an invoice is due after its date
		 * when the customer has no term of its own.
		 *
		 * @return {object}
		 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
		 */
		paymentTermField() {
			return {
				key: 'default_payment_term_days',
				label: 'Default payment term (days)',
				type: 'number',
				min: 0,
				max: 365,
				hint: 'How many days after the invoice date an invoice is due when the customer has no term of its own. Leave it empty for 30 days.',
			}
		},

		/**
		 * The switch that hands out sandbox checkouts on test instances.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-29-sandbox-payments-switch/tasks.md#task-1
		 */
		sandboxPaymentsField() {
			return {
				key: 'sandbox_payments',
				label: 'Sandbox payments',
				type: 'switch',
				trueValue: 'true',
				falseValue: 'false',
				hint: "For test instances only. When on, a payment through Integriq's log provider gets its sandbox checkout, which marks the payment paid without charging anyone. Leave it off on a live instance.",
			}
		},

		/**
		 * Where the request-type to revenue-account mapping is read and saved.
		 *
		 * @return {string}
		 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-002)
		 */
		revenueAccountsUrl() {
			return generateUrl(
				'/apps/shillinq/api/settings/payment-revenue-accounts',
			)
		},

		/**
		 * One account field per kind of payment request, plus the clearing
		 * account the money arrives through. Empty means unmapped: the paid
		 * request then waits in captured_unapplied instead of booking to a
		 * guessed account.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-002)
		 */
		revenueAccountFields() {
			const accountPattern = '^[A-Za-z0-9._-]{1,32}$'
			const accountMessage =
				'Use an account number of letters, digits, dots or dashes'
			return [
				{
					key: 'leges',
					label: 'Fees (leges)',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
				},
				{
					key: 'dwangsom',
					label: 'Penalty payments (dwangsom)',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
				},
				{
					key: 'deposit',
					label: 'Deposits',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
				},
				{
					key: 'contribution',
					label: 'Contributions',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
				},
				{
					key: 'event-fee',
					label: 'Event fees',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
				},
				{
					key: 'other',
					label: 'Other requests',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
				},
				{
					key: 'clearing',
					label: 'Clearing account',
					type: 'text',
					pattern: accountPattern,
					patternMessage: accountMessage,
					hint: 'The account the money arrives through before it is booked to revenue.',
				},
			]
		},

		/**
		 * Where the Pipelinq connection is read and saved.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-01-config-contact-link/tasks.md
		 */
		pipelinqSettingsUrl() {
			return generateUrl('/apps/shillinq/api/pipelinq/settings')
		},

		/**
		 * The Pipelinq connection: its address, its token (never shown, only
		 * replaced) and a connection test.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-01-config-contact-link/tasks.md
		 */
		pipelinqFields() {
			return [
				{
					key: 'endpoint',
					label: 'API endpoint',
					type: 'text',
					placeholder: 'https://pipelinq.example.com/api',
					pattern: '^https?://.+',
					patternMessage: 'Enter an address that starts with https://',
				},
				{
					key: 'token',
					label: 'API token',
					type: 'secret',
					setKey: 'hasToken',
					hint: 'Stored in the Nextcloud secrets store and never shown again. Paste a new token to replace it.',
				},
				{
					key: 'test',
					label: 'Test connection',
					type: 'action',
					url: generateUrl('/apps/shillinq/api/pipelinq/settings/test'),
					okPath: 'success',
					resultPath: 'message',
				},
			]
		},

		/**
		 * The Corporate tax tab: the reminder days before a tax deadline,
		 * stored largest first by the server (default 7 and 1).
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		vpbFields() {
			return [
				{
					key: 'vpb_reminder_days',
					label: 'Reminder days before a deadline',
					type: 'text',
					pattern: '^\\s*\\d{1,3}(\\s*,\\s*\\d{1,3})*\\s*$',
					patternMessage:
						'Use whole numbers of days separated by commas, such as 7,1',

					hint: 'Whole days before the deadline, separated by commas. Leave it empty for 7 and 1 days before.',
				},
			]
		},

		/**
		 * The daily exchange-rate import's state, read by the Exchange rates tab.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-06-14-add-shillinq-multi-currency/tasks.md#task-14
		 */
		fxImportStatusUrl() {
			return generateUrl('/apps/shillinq/api/admin/fx-rate-import-status')
		},

		/**
		 * The Exchange rates tab: two read-only notes over the import state.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-06-14-add-shillinq-multi-currency/tasks.md#task-14
		 */
		fxImportStatusFields() {
			return [
				{
					key: 'status',
					type: 'status',
					textMap: {
						ok: 'The daily import runs.',
						'never-ran': 'The daily import has not run yet.',
						dormant:
							'No rate source is connected, so only rates entered by hand are used.',
					},

					toneMap: {
						ok: 'success',
						'never-ran': 'warning',
						dormant: 'warning',
					},
				},
				{
					key: 'lastRunAt',
					type: 'status',
					textMap: { '': '', '*': 'Last successful run: {value}' },
				},
			]
		},

		/**
		 * Board ShSettings's sections whose settings live on their own
		 * app page: each is a tab that names what it holds and opens that page.
		 * A section whose manifest fragment declares an `adminTab` widget draws
		 * that widget above the link.
		 *
		 * @return {Array<{id: string, name: string, description: string, linkLabel: string, href: string, widget?: object}>}
		 * @spec openspec/specs/app-administration/spec.md
		 */
		pageSections() {
			return [
				{
					id: 'required-fields',
					name: this.t('shillinq', 'Required fields'),
					description: this.t(
						'shillinq',
						'Choose which fields must be filled in before a record is saved.',
					),

					linkLabel: this.t('shillinq', 'Manage required fields'),
					href: generateUrl('/apps/shillinq/settings/required-fields'),
					widget: requiredFieldsFragment.adminTab.widget,
				},
				{
					id: 'custom-record-types',
					name: this.t('shillinq', 'Own records'),
					description: this.t(
						'shillinq',
						'Show record types you added to the shillinq register in Open Register, each with its own list in shillinq.',
					),

					linkLabel: this.t('shillinq', 'Open own records'),
					href: generateUrl('/apps/shillinq/records'),
					widget: customRecordTypesFragment.adminTab.widget,
				},
				{
					id: 'connections',
					name: this.t('shillinq', 'Connections'),
					description: this.t(
						'shillinq',
						'See which connections work before you rely on them.',
					),

					linkLabel: this.t('shillinq', 'Open the connections'),
					href: generateUrl('/apps/shillinq/external-adapters'),
				},
				{
					id: 'appointments',
					name: this.t('shillinq', 'Appointments'),
					description: this.t(
						'shillinq',
						'Online booking: the key the booking widget on your website uses.',
					),

					linkLabel: this.t('shillinq', 'Manage widget keys'),
					href: generateUrl('/apps/shillinq/settings/booking-widget-keys'),
				},
			]
		},

		/**
		 * Board ShSettings's tab strip: General holds the app's own
		 * settings and the version card, each other tab one section.
		 *
		 * @return {Array<{id: string, label: string, count?: number}>}
		 * @spec exclude board tab strip, display only
		 */
		tabs() {
			return [
				{ id: 'general', label: this.t('shillinq', 'General') },
				...this.pageSections.map((section) => ({
					id: section.id,
					label: section.name,
					...(section.id === 'required-fields'
					&& this.requiredFieldCount !== null
						? { count: this.requiredFieldCount }
						: {}),
				})),
				{
					id: 'exchange-rates',
					label: this.t('shillinq', 'Exchange rates'),
				},
				{ id: 'vpb', label: this.t('shillinq', 'Corporate tax') },
			]
		},

		/**
		 * Board ShSettings: the path under the title, "Beheerinstellingen /
		 * Shillinq / Algemeen". The first crumb goes back to the server's
		 * administration settings.
		 *
		 * @return {Array<{label: string, href?: string}>}
		 * @spec exclude board header path, display only
		 */
		breadcrumbs() {
			return [
				{
					label: this.t('shillinq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Shillinq' },
				{
					label: (
						this.tabs.find((tab) => tab.id === this.activeTab)
						|| this.tabs[0]
					).label,
				},
			]
		},
	},

	/**
	 * Bring up the Pinia stores (settings) so the embedded Settings form can
	 * read register data, then reveal it.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-5
	 */
	async created() {
		this.loadRequiredFieldCount()
		await initializeStores()
		this.storesReady = true
	},

	methods: {
		/**
		 * Count the FieldRequirement records for the Required fields tab. A
		 * failed read leaves the tab without a count.
		 *
		 * @spec exclude board tab count, display only
		 */
		async loadRequiredFieldCount() {
			try {
				const response = await axios.get(
					generateUrl(
						'/apps/openregister/api/objects/shillinq/FieldRequirement',
					),
					{ params: { _limit: 1 } },
				)
				const total = Number(response?.data?.total)
				this.requiredFieldCount = Number.isFinite(total) ? total : null
			} catch {
				this.requiredFieldCount = null
			}
		},

		/** Reload register-backed config after a successful re-import. */
		onReimported() {
			initializeStores()
		},
	},
}
</script>
