<?php

/**
 * Unit tests for PortalContributionProvider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pins shillinq's ADR-046 contribution contract: the dual v2/v1 audience
 * declaration (customer + supplier + accountant), the fail-closed null for
 * non-matching subjects, every declarative manifest's exact shape (verified
 * UUID scopeFields + bare-name scopeClaims, read-only: no actions, no
 * notifications), and the documented exclusions (dunning, goods receipts,
 * cross-audience leakage). The provider is constructed directly — it is a
 * plain dependency-free class by contract (amendment A1), so no mocks and no
 * container are involved.
 *
 * Wave 2 (customer-invoice-portal-wave2) lifts the Wave-1 customer-side
 * exclusion of ARInvoice and PaymentRequest: this suite additionally pins that
 * the customer sees their own AR invoices (scoped by the CustomerMaster object
 * UUID against claims.shillinq.customerMasterId) and their payment requests
 * (reached only through the one-hop reverse `via` join on ARInvoice.customerId)
 * and — the security headline — that neither surface is ever scoped by
 * administrationId or any client-supplied id, so another debtor's invoice is
 * unreachable (IDOR).
 *
 * portal-payment-initiation (REQ-SPPI-006) adds the write leg: this suite
 * additionally pins the exact shape of the `pay` endpoint-forward action (id,
 * type, instance-local relative endpoint, method, minTrust), that both
 * `salesInvoices` and `paymentRequests` reference it as a `rowAction`, that
 * `confirmationSummary` joins the `paymentRequests` field whitelist, and that
 * the `accountant` manifest keeps empty `actions` and the `supplier` manifest carries only the acknowledge action.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-006)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/CatalogueFactory.php';

/**
 * Tests for PortalContributionProvider.
 *
 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
 */
class PortalContributionProviderTest extends TestCase {
	use CatalogueFactory;

	/**
	 * The provider under test.
	 *
	 * @var PortalContributionProvider
	 */
	private PortalContributionProvider $provider;

	/**
	 * A fully server-derived customer subject, as portaliq's auth edge builds it.
	 *
	 * @var array<string, mixed>
	 */
	private const CUSTOMER_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000000',
		'audience' => 'customer',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'low',
	];

	/**
	 * A fully server-derived supplier subject.
	 *
	 * @var array<string, mixed>
	 */
	private const SUPPLIER_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000000',
		'audience' => 'supplier',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'substantial',
	];

	/**
	 * A fully server-derived accountant (external bookkeeper) subject.
	 *
	 * @var array<string, mixed>
	 */
	private const ACCOUNTANT_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000000',
		'audience' => 'accountant',
		'organisation' => '00000000-0000-0000-0000-000000000000',
		'trust' => 'substantial',
	];

	/**
	 * Schemas that must never appear in any manifest (design.md Exclusions).
	 *
	 * ARInvoice and PaymentRequest are NO LONGER excluded from the customer
	 * manifest (Wave 2 surfaces them, UUID-scoped). Dunning-run and
	 * goods-receipt schemas stay excluded (recipient PII / no scalar scope).
	 *
	 * @var array<int, string>
	 */
	private const EXCLUDED_SCHEMAS = [
		'DunningNotice',
		'DunningRecord',
		'DunningRun',
		'GoodsReceipt',
		'GoodsReceiptNote',
	];

	/**
	 * Set up the provider — direct construction, no dependencies by contract.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		// As a Dutch portal reads it: shillinq's nl catalogue translates the words.
		$this->provider = new PortalContributionProvider(l10nFactory: $this->catalogueFactory(language: 'nl'));

	}//end setUp()

	/**
	 * The class is plain: no interfaces, no parent, no required constructor deps.
	 *
	 * @return void
	 */
	public function testClassIsPlainAndDependencyFree(): void {
		$reflection = new \ReflectionClass(PortalContributionProvider::class);

		$this->assertSame([], $reflection->getInterfaceNames());
		$this->assertFalse($reflection->getParentClass());
		foreach (($reflection->getConstructor()?->getParameters() ?? []) as $parameter) {
			$this->assertTrue($parameter->isOptional(), 'no required constructor dependencies');
		}

	}//end testClassIsPlainAndDependencyFree()

	/**
	 * getAudiences() (v2) returns exactly ['customer', 'supplier', 'accountant',
	 * 'parent']; `parent` is how guardians sign in (REQ-SCON-010).
	 *
	 * @return void
	 */
	public function testGetAudiencesReturnsCustomerSupplierAccountantParent(): void {
		$this->assertSame(
			['customer', 'supplier', 'accountant', 'parent', 'employer', 'citizen', 'business', 'client'],
			$this->provider->getAudiences()
		);

	}//end testGetAudiencesReturnsCustomerSupplierAccountantParent()

	/**
	 * A resident and a business get the journey's leges step attached to
	 * dossiq's case collection, forwarded with the proven case id and nothing
	 * the resident types, and one page listing the leges their applications
	 * raised, scoped on the request's portalSubject and paid from its row
	 * (leges-at-intake 2.2).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testApplicantsGetOnlyTheJourneyPaymentStepAttachedToTheCase(): void {
		foreach (['citizen', 'business'] as $audience) {
			$manifest = $this->provider->getContribution(['audience' => $audience]);
			$this->assertIsArray($manifest, $audience);
			$this->assertCount(1, $manifest['collections'], $audience);
			$fees = $manifest['collections'][0];
			$this->assertSame('feePayments', $fees['id']);
			$this->assertSame('PaymentRequest', $fees['schema']);
			$this->assertSame('portalSubject', $fees['scopeField']);
			$this->assertArrayNotHasKey('scopeClaim', $fees, 'scoped on the subject itself');
			$this->assertSame('pay-request', $fees['rowAction']);
			$this->assertSame('Betalingen', $fees['label']);
			$this->assertSame(['feePayments'], array_column($manifest['pages'], 'id'), $audience);
			$this->assertCount(2, $manifest['actions'], $audience);

			$pay = $manifest['actions'][1];
			$this->assertSame('pay-request', $pay['id']);
			$this->assertSame('/apps/shillinq/api/portal/payments/initiate', $pay['endpoint']);
			$this->assertSame('paymentRequestId', $pay['rowField']);
			$this->assertSame(['field' => 'state', 'in' => ['pending']], $pay['rowWhen']);

			$action = $manifest['actions'][0];
			$this->assertSame('journeyPaymentStep', $action['id']);
			$this->assertSame('endpoint-forward', $action['type']);
			$this->assertSame('/apps/shillinq/api/portal/journey/payment-step/dossiq/case', $action['endpoint']);
			$this->assertSame('objectId', $action['rowField']);
			$this->assertSame(['app' => 'dossiq', 'schema' => 'case'], $action['attachTo']);
			$this->assertArrayNotHasKey('fields', $action);
			$this->assertSame('Kosten van deze aanvraag', $action['label']);
		}

	}//end testApplicantsGetOnlyTheJourneyPaymentStepAttachedToTheCase()

	/**
	 * getAudience() (v1 fallback) returns the primary audience, contained in v2.
	 *
	 * @return void
	 */
	public function testGetAudienceReturnsCustomer(): void {
		$this->assertSame('customer', $this->provider->getAudience());
		$this->assertContains($this->provider->getAudience(), $this->provider->getAudiences());

	}//end testGetAudienceReturnsCustomer()

	/**
	 * Non-matching subjects get null — fail-closed audience filtering.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-unknown-audience-still-fails-closed
	 */
	public function testGetContributionReturnsNullForNonMatchingSubjects(): void {
		// `client` is served since portal-client-invoices; `resident` never is.
		$residentSubject = self::CUSTOMER_SUBJECT;
		$residentSubject['audience'] = 'resident';
		$this->assertNull($this->provider->getContribution($residentSubject));

		$emptyAudience = self::CUSTOMER_SUBJECT;
		$emptyAudience['audience'] = '';
		$this->assertNull($this->provider->getContribution($emptyAudience));

		$noAudience = self::CUSTOMER_SUBJECT;
		unset($noAudience['audience']);
		$this->assertNull($this->provider->getContribution($noAudience));

		$this->assertNull($this->provider->getContribution([]));

	}//end testGetContributionReturnsNullForNonMatchingSubjects()

	/**
	 * Every page of every audience names its menu group, and every label is Dutch.
	 *
	 * Portaliq's group contract: pages with the same `group` share one heading
	 * in the site's menu. Without declared pages a menu named them after the
	 * app ("Shillinq") and in English ("My invoices", "Purchase orders").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-portal-page-names-its-menu-group-in-dutch
	 */
	public function testEveryPageHasAGroupAndEveryLabelIsDutch(): void {
		$english = '/\\b(My|Pay|Purchase|Sales|Journal|General|Trial|VAT|Invoice|Date|Due|Amount|For|School|will)\\b/';
		$groups = [
			'customer' => 'Bestellingen en facturen',
			'parent' => 'Schoolbijdragen',
			'employer' => 'Facturen',
			'client' => 'Facturen',
			'supplier' => 'Opdrachten en facturen',
			'accountant' => 'Administratie',
		];
		foreach ($groups as $audience => $group) {
			$manifest = $this->provider->getContribution(['audience' => $audience]);
			$this->assertSame($group, $manifest['label'], $audience);
			// The pages beside the per-collection ones: the customer's invoices on
			// the overview and how she pays on her details page.
			$listPages = array_values(array_filter($manifest['pages'], static fn (array $page): bool => ($page['homeSection'] ?? false) !== true && ($page['detailsSection'] ?? false) !== true));
			$listable = array_values(array_filter($manifest['collections'], static fn (array $collection): bool => $collection['listable'] === true));
			$this->assertSame(array_column($listable, 'id'), array_column($listPages, 'id'), $audience);
			// A collection that is not listable only stands on the details page,
			// or, for a client, is a row the site reads (its payment term).
			$unlisted = ['customer' => ['myCustomerLine', 'myContact', 'myBilling', 'myConsents'], 'client' => ['myBilling', 'myStripCards', 'mySupportHours', 'subscriptions']];
			$this->assertSame($unlisted[$audience] ?? [], array_values(array_diff(array_column($manifest['collections'], 'id'), array_column($listable, 'id'))), $audience);


			$labels = [];
			foreach ($listPages as $page) {
				$this->assertSame($group, $page['group'], $page['id']);
				// A collection with papers lists them under its detail.
				$papers = [];
				if ($page['id'] === 'salesInvoices' && in_array($audience, ['customer', 'parent', 'employer', 'client'], true) === true) {
					// And the papers of the paid invoices in one card (board zuidwaard/PtInvoices).
					$papers = [
						['type' => 'documents', 'collection' => $page['id'], 'label' => 'Documenten'],
						[
							'type' => 'documents',
							'collection' => $page['id'],
							'label' => 'Betaalbewijzen',
							'eachRecord' => true,
							'together' => true,
							'rowWhen' => ['field' => 'lifecycleState', 'in' => ['paid']],
						],
					];
				}

				$this->assertSame(
					array_merge([['type' => 'collection', 'collection' => $page['id']], ['type' => 'detail', 'collection' => $page['id']]], $papers),
					$page['blocks']
				);
				$labels[] = $page['label'];
			}

			$this->assertSame(array_unique($labels), $labels, $audience . ' has two pages with one name');
			foreach ($manifest['collections'] as $collection) {
				$this->assertDoesNotMatchRegularExpression($english, $collection['label'], $collection['id']);
				foreach ((array)($collection['columns'] ?? []) as $column) {
					$this->assertDoesNotMatchRegularExpression($english, $column['label'], $collection['id'] . '.' . $column['field']);
				}
			}

			foreach ($manifest['actions'] as $action) {
				$this->assertDoesNotMatchRegularExpression($english, $action['label'], $action['id']);
			}
		}//end foreach
	}//end testEveryPageHasAGroupAndEveryLabelIsDutch()

	/**
	 * Only the customer reads her latest invoices on the overview: a
	 * homeSection page over salesInvoices, out of the menu, with the amount
	 * and the state in words (board zuidwaard/PtOverview, Facturen).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-reads-her-latest-invoices-on-the-portals-overview-req-spc-024
	 */
	public function testTheCustomerReadsHerInvoicesOnTheOverview(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$sections = array_values(array_filter($manifest['pages'], static fn (array $page): bool => ($page['homeSection'] ?? false) === true));
		$this->assertCount(1, $sections);
		$this->assertFalse($sections[0]['menu']);
		$this->assertArrayNotHasKey('home', $sections[0], 'the planner opens the overview; shillinq only adds to it');

		[$rows, $cta] = $sections[0]['blocks'];
		$this->assertSame(['salesInvoices', 'rows', 'grossAmount', 'lifecycleState', 'Facturen'], [$rows['collection'], $rows['display'], $rows['amountField'], $rows['statusField'], $rows['label']]);
		$this->assertSame(['cta', 'salesInvoices', 'Alle facturen'], [$cta['type'], $cta['page'], $cta['label']]);

		$byId = array_column($manifest['collections'], null, 'id');
		$this->assertContains('grossAmount', $byId['salesInvoices']['fields'], 'the amount is projected');
		$labels = $byId['salesInvoices']['fieldConfigs']['lifecycleState']['valueLabels'];
		$this->assertSame(['Open', 'Betaald', 'Te laat'], [$labels['issued'], $labels['paid'], $labels['overdue']]);

		foreach (['supplier', 'accountant', 'parent', 'employer', 'client'] as $audience) {
			$pages = $this->provider->getContribution(['audience' => $audience])['pages'];
			$this->assertSame([], array_filter($pages, static fn (array $page): bool => ($page['homeSection'] ?? false) === true), $audience);
		}
	}//end testTheCustomerReadsHerInvoicesOnTheOverview()

	/**
	 * The customer manifest carries the five Wave-1 collections plus the two
	 * Wave-2 AR-side surfaces (salesInvoices, paymentRequests).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-reads-betalen-en-facturen-under-mijn-gegevens
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-reads-her-contact-details-under-mijn-gegevens
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-reads-the-line-under-mijn-gegevens
	 */
	public function testCustomerManifestShape(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertNotSame('Shillinq', $manifest['label']);
		// pay for invoices, pay-request for requests without one (REQ-SPPI-006, REQ-SPPI-008).
		$this->assertSame(expected: ['pay', 'pay-request', 'cancel-subscription', 'withdraw', 'contactEdit', 'consentOn', 'consentOff'], actual: array_column($manifest['actions'], 'id'));
		$this->assertSame([], $manifest['notifications']);

		// [schema, scopeField, scopeClaim] per collection id.
		$expected = [
			'invoices' => ['Invoice', 'customerReference', 'customerId'],
			'projectInvoices' => ['BillableInvoice', 'customerId', 'customerId'],
			'quotes' => ['Quote', 'customerReference', 'customerId'],
			'salesOrders' => ['SalesOrder', 'customerReference', 'customerId'],
			'contracts' => ['RevenueContract', 'customerId', 'customerId'],
			'salesInvoices' => ['ARInvoice', 'customerId', 'customerMasterId'],
			'paymentRequests' => ['PaymentRequest', 'invoiceReference', 'customerMasterId'],
			'requestPayments' => ['PaymentRequest', 'customerId', 'customerMasterId'],
			'subscriptions' => ['RecurringInvoiceProfile', 'customerMasterId', 'customerMasterId'],
			'myCustomerLine' => ['CustomerMaster', 'id', 'customerMasterId'],
			'myContact' => ['CustomerMaster', 'id', 'customerMasterId'],
			'myBilling' => ['CustomerMaster', 'id', 'customerMasterId'],
			'myConsents' => ['CustomerConsent', 'customerId', 'customerMasterId'],
		];

		$this->assertSame(array_keys($expected), array_column($manifest['collections'], 'id'));

		foreach ($manifest['collections'] as $collection) {
			[$schema, $scopeField, $scopeClaim] = $expected[$collection['id']];
			$this->assertSame('shillinq', $collection['register'], $collection['id']);
			$this->assertSame($schema, $collection['schema'], $collection['id']);
			$this->assertSame($scopeField, $collection['scopeField'], $collection['id']);
			$this->assertSame($scopeClaim, $collection['scopeClaim'], $collection['id']);
			// The debtor record itself is read on Mijn gegevens, never as a list.
			$this->assertSame(in_array($collection['id'], ['myCustomerLine', 'myContact', 'myBilling', 'myConsents'], true) === false, $collection['listable'], $collection['id']);
			$this->assertNotSame('', $collection['label'], $collection['id']);
		}

		$billing = array_column($manifest['collections'], null, 'id')['myBilling'];
		$this->assertSame(
			expected: ['deliveryMethod', 'iban', 'ibanHolder', 'paymentTermDays'],
			actual: $billing['fields'],
			message: 'only what Betalen en facturen shows'
		);
		// The holder fills the account's line (board zuidwaard/PtAccount), no row of its own.
		$this->assertSame(expected: ['deliveryMethod', 'iban', 'paymentTermDays'], actual: $billing['detail']['fields']);
		$this->assertSame(expected: 'iban', actual: $billing['fieldConfigs']['iban']['format']);
		$this->assertSame(expected: '{value} · {ibanHolder}', actual: $billing['fieldConfigs']['iban']['template']);
		$page = array_column($manifest['pages'], null, 'id')['billingOnDetails'];
		$this->assertTrue($page['detailsSection']);
		$this->assertFalse($page['menu']);
		$this->assertSame(['collection' => 'myBilling'], $page['record']);
		$contact = array_column($manifest['collections'], null, 'id')['myContact'];
		$this->assertSame(['legalName', 'email', 'telephone', 'contactPreference', 'address', 'language'], $contact['fields'], 'only what Contact shows');
		$this->assertSame('address', $contact['fieldConfigs']['address']['format']);
		$page = array_column($manifest['pages'], null, 'id')['contactOnDetails'];
		$this->assertTrue($page['detailsSection']);
		$this->assertSame(['collection' => 'myContact'], $page['record']);
		$line = array_column($manifest['collections'], null, 'id')['myCustomerLine'];
		$this->assertSame(['customerSince', 'customerNumber'], $line['fields'], 'only what the line under Mijn gegevens shows');
		$page = array_column($manifest['pages'], null, 'id')['customerLineOnDetails'];
		$this->assertTrue($page['detailsSection']);
		$this->assertTrue($page['detailsLead'], 'the line opens Mijn gegevens');
		$this->assertSame(['collection' => 'myCustomerLine'], $page['record']);
		$this->assertSame(['customerSince'], $page['blocks'][0]['months']);

	}//end testCustomerManifestShape()

	/**
	 * A customer changes her phone number and how she is best reached from
	 * Contact on Mijn gegevens; name, e-mail address, address and language
	 * are not hers to write there.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-changes-how-she-is-reached-on-her-details-page
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-changes-when-she-is-best-reached
	 */
	public function testCustomerChangesHowSheIsReached(): void {
		$manifest = $this->provider->getContribution(['audience' => 'customer']);
		$contact  = array_column($manifest['collections'], null, 'id')['myContact'];
		$this->assertSame(['contactEdit'], $contact['rowActions']);

		$action = array_column($manifest['actions'], null, 'id')['contactEdit'];
		$this->assertSame('update', $action['type']);
		$this->assertSame(['CustomerMaster', 'id', 'customerMasterId'], [$action['schema'], $action['scopeField'], $action['scopeClaim']]);
		$this->assertSame(['telephone', 'contactPreference'], $action['fields'], 'never the e-mail address her sign-in link goes to');
		$this->assertArrayNotHasKey('set', $action, 'she types the values');

	}//end testCustomerChangesHowSheIsReached()

	/**
	 * A customer reads her consents on Mijn gegevens and switches one herself:
	 * two update actions that write only `state`, the server's value, and only
	 * on a switchable consent in the other state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-switches-her-consents-on-her-details-page
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-turns-on-the-photo-of-her-installation
	 */
	public function testCustomerSwitchesHerConsents(): void {
		$manifest = $this->provider->getContribution(['audience' => 'customer']);
		$consents = array_column($manifest['collections'], null, 'id')['myConsents'];
		$this->assertSame(['title', 'description', 'kind', 'state'], $consents['fields']);
		$this->assertSame(['consentOn', 'consentOff'], $consents['rowActions']);

		$actions = array_column($manifest['actions'], null, 'id');
		foreach (['consentOn' => ['on', 'off'], 'consentOff' => ['off', 'on']] as $id => [$to, $from]) {
			$action = $actions[$id];
			$this->assertSame('update', $action['type'], $id);
			$this->assertSame(['CustomerConsent', 'customerId', 'customerMasterId'], [$action['schema'], $action['scopeField'], $action['scopeClaim']], $id);
			$this->assertSame(['state'], $action['fields'], $id.' writes only the state');
			$this->assertSame(['state' => $to], $action['set'], $id.' the server sets the value');
			// A signed mandate (state signed or withdrawn) offers no switch.
			$this->assertSame(['field' => 'state', 'in' => [$from]], $action['rowWhen'], $id);
		}

		$page = array_column($manifest['pages'], null, 'id')['consentsOnDetails'];
		$this->assertTrue($page['detailsSection']);
		$this->assertFalse($page['menu']);
		$this->assertSame('myConsents', $page['blocks'][0]['collection']);
		$this->assertSame('rows', $page['blocks'][0]['display']);
		$this->assertSame('state', $page['blocks'][0]['statusField']);
		$this->assertSame(['on' => 'on', 'off' => 'off'], $page['blocks'][0]['switchValues'], 'a switch, not a button');

		foreach (['supplier', 'accountant', 'parent', 'employer', 'client'] as $audience) {
			$other = $this->provider->getContribution(['audience' => $audience]);
			$this->assertNotContains('myConsents', array_column($other['collections'], 'id'), $audience);
		}

	}//end testCustomerSwitchesHerConsents()

	/**
	 * Wave 2: the ARInvoice + PaymentRequest surfaces are UUID-scoped.
	 *
	 * salesInvoices scopes ARInvoice by `customerId` (the CustomerMaster object
	 * UUID) against the `customerMasterId` claim, with a customer-safe `fields`
	 * projection that hides internal accounting fields. paymentRequests reaches
	 * PaymentRequest ONLY through a one-hop reverse `via` join on
	 * ARInvoice.customerId, and exposes the computed `paymentLink` (pay-now).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-paymentrequest-is-reachable-only-through-the-invoices-customer-scope
	 */
	public function testCustomerManifestArInvoiceAndPaymentRequestWiring(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$collections = [];
		foreach ($manifest['collections'] as $collection) {
			$collections[$collection['id']] = $collection;
		}

		// AR invoices — CustomerMaster-UUID scoped, projected to safe fields.
		$ar = $collections['salesInvoices'];
		$this->assertSame('ARInvoice', $ar['schema']);
		$this->assertSame('customerId', $ar['scopeField']);
		$this->assertSame('customerMasterId', $ar['scopeClaim']);
		$this->assertContains('invoiceNumber', $ar['fields']);
		$this->assertContains('dunning', $ar['fields'], 'dunning summary is surfaced read-only');
		// Internal accounting fields must never be projected to a debtor.
		foreach (['glTransactionId', 'matchedBankLineId', 'writeOff', 'administrationId', 'settlementReference'] as $internal) {
			$this->assertNotContains($internal, $ar['fields'], $internal);
		}

		// Payment requests — reached ONLY via the reverse join through
		// ARInvoice.customerId; the pay-now link is exposed.
		$pr = $collections['paymentRequests'];
		$this->assertSame('PaymentRequest', $pr['schema']);
		$this->assertSame('invoiceReference', $pr['scopeField']);
		$this->assertSame('customerMasterId', $pr['scopeClaim']);
		$this->assertSame(
			[
				'register' => 'shillinq',
				'schema' => 'ARInvoice',
				'scopeField' => 'customerId',
				'targetField' => 'id',
				'match' => 'scopeField',
			],
			$pr['via'],
			'PaymentRequest must be scoped by a one-hop reverse join through ARInvoice.customerId'
		);
		$this->assertContains('paymentLink', $pr['fields'], 'pay-now link is surfaced');
		$this->assertContains('confirmationSummary', $pr['fields'], 'REQ-SPPI-005 settlement receipt is surfaced');

	}//end testCustomerManifestArInvoiceAndPaymentRequestWiring()

	/**
	 * REQ-SPPI-006: the customer manifest declares exactly one `pay`
	 * endpoint-forward action, referenced as a `rowAction` on the open-invoice
	 * rows of both AR-side collections.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-the-customer-manifest-carries-the-pay-action-and-rowaction
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-006)
	 */
	public function testCustomerManifestPayActionAndRowAction(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$collections = [];
		foreach ($manifest['collections'] as $collection) {
			$collections[$collection['id']] = $collection;
		}

		// pay-request (REQ-SPPI-008) sits next to pay for requests without an invoice;
		// cancel-subscription (REQ-SCX-003) ends a subscription.
		$this->assertSame(expected: ['pay', 'pay-request', 'cancel-subscription', 'withdraw', 'contactEdit', 'consentOn', 'consentOff'], actual: array_column($manifest['actions'], 'id'));
		$action = $manifest['actions'][0];
		$this->assertSame('pay', $action['id']);
		$this->assertSame('endpoint-forward', $action['type']);
		$this->assertSame('POST', $action['method']);
		$this->assertArrayHasKey('minTrust', $action);
		$this->assertNotSame('', $action['label']);

		// Instance-local relative endpoint under the declared path — no
		// scheme, no host, no `..` (SSRF hardening, REQ-SPPI-006).
		$endpoint = $action['endpoint'];
		$this->assertStringStartsWith('/apps/shillinq/api/portal/payments/', $endpoint);
		$this->assertStringStartsWith('/', $endpoint);
		$this->assertStringNotContainsString('://', $endpoint);
		$this->assertStringNotContainsString('..', $endpoint);

		// The invoices reference pay as their row action; a payment request row
		// is not an invoice, so it references none (REQ-SPPI-009).
		$this->assertSame('pay', $collections['salesInvoices']['rowAction']);
		$this->assertArrayNotHasKey('rowAction', $collections['paymentRequests']);

	}//end testCustomerManifestPayActionAndRowAction()

	/**
	 * SECURITY HEADLINE (mandatory, non-negotiable): another debtor's invoice
	 * is unreachable — no customer collection is ever scoped by
	 * administrationId (cross-tenant) or an unscoped/client-supplied id (IDOR).
	 *
	 * The provider is pure data; portaliq's PortalObjectReader enforces the
	 * scope at runtime (per-row verifyScope + reverse-via membership, tested in
	 * portaliq). This test pins the declaration that FEEDS that enforcement:
	 *  - every customer collection carries a bare-name scopeClaim (server-issued
	 *    value, never client input);
	 *  - the AR surfaces scope by the globally-unique CustomerMaster object UUID
	 *    (`customerId` → `customerMasterId`), NOT the per-administration
	 *    customer CODE and NOT `administrationId` (which would leak every
	 *    debtor in the administration);
	 *  - PaymentRequest — which has no customer field — is reachable ONLY
	 *    through the reverse `via` join whose join scopeField is
	 *    ARInvoice.customerId, so a payment request whose invoice belongs to a
	 *    different CustomerMaster can never enter the result set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-no-customer-collection-is-scoped-by-administration-or-a-client-id
	 */
	public function testCustomerInvoiceIdorBoundary(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);

		foreach ($manifest['collections'] as $collection) {
			// No portal collection may scope by the administration tenancy key —
			// that would surface EVERY debtor's rows in the administration.
			$this->assertNotSame('administrationId', $collection['scopeField'], $collection['id']);
			// Server-issued claim on every collection: the scope value can never
			// be supplied by the client (the classic IDOR vector).
			$this->assertArrayHasKey('scopeClaim', $collection, $collection['id']);
			$this->assertNotSame('', $collection['scopeClaim'], $collection['id']);
		}

		$byId = [];
		foreach ($manifest['collections'] as $collection) {
			$byId[$collection['id']] = $collection;
		}

		// AR invoices: UUID scope, not the guessable per-administration code.
		$this->assertSame('customerId', $byId['salesInvoices']['scopeField']);
		$this->assertSame('customerMasterId', $byId['salesInvoices']['scopeClaim']);
		$this->assertArrayNotHasKey('via', $byId['salesInvoices']);

		// PaymentRequest: NOT directly scoped by administrationId or a raw id —
		// only via the join through the subject's own ARInvoices.
		$pr = $byId['paymentRequests'];
		$this->assertArrayHasKey('via', $pr);
		$this->assertSame('ARInvoice', $pr['via']['schema']);
		$this->assertSame('customerId', $pr['via']['scopeField']);
		$this->assertSame('scopeField', $pr['via']['match']);
		$this->assertNotSame('administrationId', $pr['scopeField']);

	}//end testCustomerInvoiceIdorBoundary()

	/**
	 * The supplier manifest carries exactly the two verified collections.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-supplier-subject-receives-the-supplier-manifest
	 */
	public function testSupplierManifestShape(): void {
		$manifest = $this->provider->getContribution(self::SUPPLIER_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertNotSame('Shillinq', $manifest['label']);
		$this->assertSame(['acknowledge-order'], array_column($manifest['actions'], 'id'));
		$this->assertSame([], $manifest['notifications']);

		$acknowledge = $manifest['actions'][0];
		$this->assertSame(
			['endpoint-forward', '/apps/shillinq/api/portal/purchase-orders/acknowledge', 'POST', 'orderId', ['field' => 'statusCode', 'in' => ['sent']]],
			[$acknowledge['type'], $acknowledge['endpoint'], $acknowledge['method'], $acknowledge['rowField'], $acknowledge['rowWhen']]
		);
		$byId = array_column($manifest['collections'], null, 'id');
		$this->assertSame('acknowledge-order', $byId['purchaseOrders']['rowAction']);
		$this->assertArrayNotHasKey('rowAction', $byId['supplierInvoices']);

		$this->assertSame(
			['purchaseOrders', 'supplierInvoices'],
			array_column($manifest['collections'], 'id')
		);
		$this->assertSame(
			['PurchaseOrder', 'SupplierInvoice'],
			array_column($manifest['collections'], 'schema')
		);

		foreach ($manifest['collections'] as $collection) {
			$this->assertSame('shillinq', $collection['register'], $collection['id']);
			$this->assertSame('supplierId', $collection['scopeField'], $collection['id']);
			$this->assertSame('supplierId', $collection['scopeClaim'], $collection['id']);
			$this->assertTrue($collection['listable'], $collection['id']);
			$this->assertNotSame('', $collection['label'], $collection['id']);
		}

	}//end testSupplierManifestShape()

	/**
	 * A supplier's menu lists purchase orders and invoices under one Dutch heading.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-a-suppliers-menu
	 */
	public function testASuppliersMenuHoldsInkooporderAndMijnFacturenUnderOneGroup(): void {
		$manifest = $this->provider->getContribution(self::SUPPLIER_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertSame('Opdrachten en facturen', $manifest['label']);
		$labels = array_column($manifest['pages'], 'label');
		$this->assertContains('Inkooporders', $labels);
		$this->assertContains('Mijn facturen', $labels);
		foreach ($manifest['pages'] as $page) {
			$this->assertSame('Opdrachten en facturen', $page['group'], $page['id']);
		}
	}//end testASuppliersMenuHoldsInkooporderAndMijnFacturenUnderOneGroup()

	/**
	 * Excluded schemas never surface and audiences never cross-leak.
	 *
	 * Dunning-run (AP-side / recipient PII) and goods receipts (no scalar
	 * supplier ref) remain documented exclusions in both audiences; supplier
	 * collections must not appear in the customer manifest and vice versa
	 * (other parties' data stays out). ARInvoice/PaymentRequest are now
	 * customer-legitimate (Wave 2) so they left the exclusion set.
	 *
	 * @return void
	 */
	public function testExclusionsAndNoCrossAudienceLeakage(): void {
		$customer = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$supplier = $this->provider->getContribution(self::SUPPLIER_SUBJECT);

		$customerSchemas = array_column($customer['collections'], 'schema');
		$supplierSchemas = array_column($supplier['collections'], 'schema');

		foreach (self::EXCLUDED_SCHEMAS as $schema) {
			$this->assertNotContains($schema, $customerSchemas, $schema);
			$this->assertNotContains($schema, $supplierSchemas, $schema);
		}

		$this->assertSame([], array_intersect($customerSchemas, $supplierSchemas));
		$this->assertNotContains('PurchaseOrder', $customerSchemas);
		$this->assertNotContains('Invoice', $supplierSchemas);

	}//end testExclusionsAndNoCrossAudienceLeakage()

	/**
	 * Every collection scopes by a claim, never by subjectRef default alone.
	 *
	 * Portal subjects are people, not ledger parties: subjectRef is the
	 * person's own UUID, so each collection must declare a bare-name
	 * scopeClaim resolving in shillinq's claim namespace.
	 *
	 * @return void
	 */
	public function testEveryCollectionDeclaresABareNameScopeClaim(): void {
		foreach ([self::CUSTOMER_SUBJECT, self::SUPPLIER_SUBJECT] as $subject) {
			$manifest = $this->provider->getContribution($subject);
			foreach ($manifest['collections'] as $collection) {
				$this->assertArrayHasKey('scopeClaim', $collection, $collection['id']);
				$this->assertStringNotContainsString('.', $collection['scopeClaim'], $collection['id']);
			}
		}

	}//end testEveryCollectionDeclaresABareNameScopeClaim()

	/**
	 * The accountant manifest carries the administration-scoped review surfaces.
	 *
	 * Every collection scopes by the row's administrationId tenancy key against
	 * the accountantAdministrationId claim, register shillinq, listable. The
	 * spec-listed financialStatements is intentionally omitted because no
	 * FinancialStatement schema declares administrationId (no-dead-scope rule,
	 * REQ-SPC-011 / task 2.3).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-accountant-subject-receives-the-administration-scoped-manifest
	 */
	public function testAccountantManifestShape(): void {
		$manifest = $this->provider->getContribution(self::ACCOUNTANT_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertNotSame('Shillinq', $manifest['label']);
		$this->assertSame([], $manifest['actions']);
		$this->assertSame([], $manifest['notifications']);

		$expected = [
			'salesInvoices' => 'ARInvoice',
			'purchaseInvoices' => 'SupplierInvoice',
			'journalEntries' => 'JournalEntry',
			'generalLedger' => 'GLTransaction',
			'trialBalance' => 'TrialBalance',
			'vatReturns' => 'VatReturn',
		];

		$this->assertSame(array_keys($expected), array_column($manifest['collections'], 'id'));

		foreach ($manifest['collections'] as $collection) {
			$this->assertSame($expected[$collection['id']], $collection['schema'], $collection['id']);
			$this->assertSame('shillinq', $collection['register'], $collection['id']);
			$this->assertSame('administrationId', $collection['scopeField'], $collection['id']);
			$this->assertSame('accountantAdministrationId', $collection['scopeClaim'], $collection['id']);
			$this->assertTrue($collection['listable'], $collection['id']);
			$this->assertNotSame('', $collection['label'], $collection['id']);
		}

	}//end testAccountantManifestShape()

	/**
	 * The accountant surface is read-only and never scopes by a party ref.
	 *
	 * actions/notifications stay empty this wave, and no collection may scope
	 * by customerReference / customerId / supplierId (party scopes), which
	 * would leak across administrations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-accountant-manifest-exposes-no-write-actions
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-accountant-subject-receives-the-administration-scoped-manifest
	 */
	public function testAccountantManifestIsReadOnlyAndAdministrationScoped(): void {
		$manifest = $this->provider->getContribution(self::ACCOUNTANT_SUBJECT);

		$this->assertSame([], $manifest['actions']);
		$this->assertSame([], $manifest['notifications']);

		foreach ($manifest['collections'] as $collection) {
			$this->assertNotContains(
				$collection['scopeField'],
				['customerReference', 'customerId', 'supplierId'],
				$collection['id']
			);
		}

		// FinancialStatement is omitted (no administrationId) — no dead scope.
		$this->assertNotContains(
			'FinancialStatement',
			array_column($manifest['collections'], 'schema')
		);

	}//end testAccountantManifestIsReadOnlyAndAdministrationScoped()

	/**
	 * The Wave-1 collections are untouched; Wave 2 only appends.
	 *
	 * The five original customer collections keep their exact ids/scope wiring
	 * and stay first (Wave 2 appends salesInvoices + paymentRequests after
	 * them); the supplier and accountant manifests are byte-for-byte unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testExistingManifestsAreUnchanged(): void {
		$customer = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$supplier = $this->provider->getContribution(self::SUPPLIER_SUBJECT);

		// Wave-1 customer collections stay first and in order; the two Wave-2
		// AR surfaces are appended after them, then the subscriptions (REQ-SCX-003).
		$this->assertSame(
			['invoices', 'projectInvoices', 'quotes', 'salesOrders', 'contracts', 'salesInvoices', 'paymentRequests', 'requestPayments', 'subscriptions', 'myCustomerLine', 'myContact', 'myBilling', 'myConsents'],
			array_column($customer['collections'], 'id')
		);

		foreach (array_slice($customer['collections'], 0, 5) as $collection) {
			$this->assertSame('customerId', $collection['scopeClaim'], $collection['id']);
		}

		$this->assertSame(
			['purchaseOrders', 'supplierInvoices'],
			array_column($supplier['collections'], 'id')
		);

	}//end testExistingManifestsAreUnchanged()

	/**
	 * The EFFECTIVE register config — monolith + every register.d fragment,
	 * as `SettingsService::loadRegisterConfigData()` assembles it.
	 *
	 * @return array<string,mixed> The merged config.
	 */
	private function effectiveRegister(): array {
		$decode = static function (string $path): array {
			$data = json_decode((string)file_get_contents($path), true);
			return is_array($data) === true ? $data : [];
		};

		$deepMerge = static function (array $base, array $overlay) use (&$deepMerge): array {
			if (array_is_list($base) === true && array_is_list($overlay) === true) {
				return array_merge($base, $overlay);
			}

			foreach ($overlay as $key => $value) {
				if (isset($base[$key]) === true && is_array($base[$key]) === true && is_array($value) === true) {
					$base[$key] = $deepMerge($base[$key], $value);
					continue;
				}

				$base[$key] = $value;
			}

			return $base;
		};

		$merged = $decode(__DIR__ . '/../../../lib/Settings/shillinq_register.json');
		$fragments = glob(__DIR__ . '/../../../lib/Settings/register.d/*.json');
		$this->assertNotEmpty($fragments, 'No register.d fragments — the merge would be a no-op.');
		sort($fragments);

		foreach ($fragments as $fragment) {
			$merged = $deepMerge($merged, $decode($fragment));
		}

		return $merged;
	}//end effectiveRegister()

	/**
	 * THE ISOLATION INVARIANT: every customer-manifest scopeField must resolve
	 * to a schema property that is DECLARED as an object reference — never to
	 * a per-administration natural key.
	 *
	 * This is the link that was missing, and its absence is why a real defect
	 * survived. `testCustomerInvoiceIdorBoundary` asserts the manifest NAMES
	 * `customerId`, and its comment claims "UUID scope, not the guessable
	 * per-administration code" — but a manifest is only a declaration of which
	 * field to scope on. What the field actually IS lives in the register, and
	 * no test read the register. For months `ARInvoice.customerId` carried no
	 * `format`, no `$ref`, and a description pointing at
	 * `CustomerMaster.customerId` (the customer CODE, e.g. "DEB-0001"), while
	 * PortalContributionProvider's cross-administration isolation argument
	 * rested on the value being the globally-unique CustomerMaster OBJECT
	 * UUID. Both halves looked fine in isolation; nothing joined them.
	 *
	 * A code-shaped scope value is not merely weaker — `CustomerMaster.customerId`
	 * is unique only WITHIN an administration, so two administrations can each
	 * hold a "DEB-0001". Scoping a debtor's invoices on that field is a
	 * cross-tenant collision by construction.
	 *
	 * NOT ASSERTED HERE, AND DELIBERATELY NAMED RATHER THAN PASSED OVER:
	 * `PaymentRequest.invoiceReference` — the OUTER field of the
	 * paymentRequests join — is declared `{"type": "string"}` with the
	 * description "FK to the ARInvoice (UUID or slug)" and a slug-shaped
	 * example, carrying no `format` and no `$ref`. The join collects ARInvoice
	 * object IDS (`targetField: 'id'`, asserted below), so a value holding a
	 * slug does not compare equal to an id. Narrowing that field to a
	 * `$ref: ARInvoice` object reference is a data-model decision with seed
	 * impact and is filed separately — asserting it here would make this test
	 * red for a defect it did not find and cannot fix.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testEveryCustomerScopeFieldIsADeclaredObjectReference(): void {
		$schemas = $this->effectiveRegister()['components']['schemas'];
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);

		$checked = 0;
		foreach ($manifest['collections'] as $collection) {
			// The isolation hinge is the field the SUBJECT'S IDENTITY is
			// compared against. For a directly-scoped collection that is its
			// own scopeField; for one reached through a reverse `via` join it
			// is the join's scopeField on the hopped-through schema (the
			// collection's own scopeField is then a join key between two
			// rows, not a subject identity — see the note below).
			if (isset($collection['via']) === true) {
				$targets = [[$collection['via']['schema'], $collection['via']['scopeField']]];
			} else {
				$targets = [[$collection['schema'], $collection['scopeField']]];
			}

			foreach ($targets as [$schemaName, $scopeField]) {
				$this->assertArrayHasKey($schemaName, $schemas, 'Manifest names an undeclared schema: ' . $schemaName);
				if ($scopeField === 'id' && $schemaName === 'CustomerMaster') {
					// The debtor record read by its own id: the claim IS that id.
					$checked++;
					continue;
				}
				$properties = ($schemas[$schemaName]['properties'] ?? []);

				// A scopeField that is not a property at all cannot be
				// filtered on: the scope would silently match nothing, or
				// everything, depending on the consumer.
				$this->assertArrayHasKey(
					$scopeField,
					$properties,
					$schemaName . '.' . $scopeField . ' is the portal scope field but is not a declared property.'
				);

				$property = $properties[$scopeField];

				// Only the customerMasterId-claimed collections carry the
				// object-reference guarantee; the Wave-1 collections scope on
				// a verified contact reference under a different claim.
				$claim = ($collection['scopeClaim'] ?? '');
				if ($claim !== 'customerMasterId') {
					continue;
				}

				$this->assertSame(
					'uuid',
					($property['format'] ?? null),
					$schemaName . '.' . $scopeField . ' scopes a portal collection on the customerMasterId claim, '
					. 'so it must be declared format:uuid — a per-administration code is not globally unique.'
				);
				$this->assertSame(
					'CustomerMaster',
					($property['$ref'] ?? null),
					$schemaName . '.' . $scopeField . ' must $ref CustomerMaster so the scope value is the object UUID, '
					. 'not CustomerMaster.customerId (the per-administration customer code).'
				);

				$checked++;
			}
		}

		// Guard against the assertion silently covering nothing if the
		// manifest is refactored — the failure mode this whole test exists
		// to catch.
		$this->assertGreaterThanOrEqual(
			2,
			$checked,
			'Expected the salesInvoices scope and the paymentRequests via-join scope to be checked.'
		);

	}//end testEveryCustomerScopeFieldIsADeclaredObjectReference()

	/**
	 * Every field a customer or parent collection lists (fields, detail fields
	 * and columns) is a property its schema declares. The customer invoices
	 * listed totalAmount, taxAmount, lines, state and ublXml, none of which
	 * ARInvoice declares, so a customer saw no amount, no lines and no status
	 * (REQ-SPPI-007).
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-customer-sees-the-amount-and-status-of-an-invoice
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-007)
	 */
	public function testEveryListedFieldIsADeclaredProperty(): void {
		$schemas = $this->effectiveRegister()['components']['schemas'];

		$checked = 0;
		foreach ([self::CUSTOMER_SUBJECT, ['audience' => 'parent']] as $subject) {
			foreach ($this->provider->getContribution($subject)['collections'] as $collection) {
				$properties = ($schemas[$collection['schema']]['properties'] ?? []);
				$listed = array_merge(
					($collection['fields'] ?? []),
					($collection['detail']['fields'] ?? []),
					array_column(($collection['columns'] ?? []), 'field')
				);
				foreach (array_unique($listed) as $field) {
					$this->assertArrayHasKey(
						$field,
						$properties,
						$subject['audience'] . ' ' . $collection['id'] . ' lists ' . $field . ', which ' . $collection['schema'] . ' does not declare.'
					);
					$checked++;
				}
			}
		}

		$this->assertGreaterThan(20, $checked, 'The walk covered too few fields to mean anything.');

		$invoices = $this->collectionsById($this->provider->getContribution(self::CUSTOMER_SUBJECT))['salesInvoices'];
		foreach (['grossAmount', 'vatAmount', 'invoiceLines', 'lifecycleState', 'ublRef', 'paidAt'] as $field) {
			$this->assertContains($field, $invoices['fields']);
		}

		$this->assertSame(['invoiceNumber', 'invoiceDate', 'dueDate', 'grossAmount', 'lifecycleState'], array_column($invoices['columns'], 'field'));
	}//end testEveryListedFieldIsADeclaredProperty()

	/**
	 * A client reads when her invoice was paid: the client manifest's
	 * invoices carry the `paidAt` the mark-paid transition stamps, so the
	 * portal can draw "Betaald op {date}" (board conduction/PtDocuments).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-invoice-paid-date/specs/portal-payment-initiation/spec.md (REQ-SPPI-007)
	 */
	public function testAClientReadsWhenHerInvoiceWasPaid(): void {
		$invoices = $this->collectionsById($this->provider->getContribution(['audience' => 'client']))['salesInvoices'];

		$this->assertContains('paidAt', $invoices['fields']);
	}//end testAClientReadsWhenHerInvoiceWasPaid()

	/**
	 * A client reads what each invoice is for: the client manifest lists
	 * `invoiceNote` and shows it as the Description column after the due
	 * date, while the customer manifest keeps its five columns.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-invoice-description/specs/portal-contribution/spec.md
	 */
	public function testAClientReadsWhatHerInvoiceIsFor(): void {
		$invoices = $this->collectionsById($this->provider->getContribution(['audience' => 'client']))['salesInvoices'];

		$this->assertContains('invoiceNote', $invoices['fields']);
		$this->assertSame(
			['invoiceNumber', 'invoiceDate', 'dueDate', 'invoiceNote', 'grossAmount', 'lifecycleState'],
			array_column($invoices['columns'], 'field')
		);
		// The label is translated into the reader's language.
		$this->assertContains($invoices['columns'][3]['label'], ['Description', 'Omschrijving']);

		$customer = $this->collectionsById($this->provider->getContribution(self::CUSTOMER_SUBJECT))['salesInvoices'];
		$this->assertNotContains('invoiceNote', array_column($customer['columns'], 'field'));
	}//end testAClientReadsWhatHerInvoiceIsFor()

	/**
	 * A manifest's collections keyed by id.
	 *
	 * @param array<string, mixed> $manifest The manifest.
	 *
	 * @return array<string, array<string, mixed>> The collections by id.
	 */
	private function collectionsById(array $manifest): array {
		$byId = [];
		foreach ($manifest['collections'] as $collection) {
			$byId[$collection['id']] = $collection;
		}

		return $byId;
	}//end collectionsById()

	/**
	 * The reverse `via` join must land on the object identity, not on a
	 * schema property — otherwise a PaymentRequest could be matched to an
	 * invoice by a value that repeats across administrations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testViaJoinMatchesOnObjectIdentity(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);

		$joins = 0;
		foreach ($manifest['collections'] as $collection) {
			if (isset($collection['via']) === false) {
				continue;
			}

			$this->assertSame(
				'id',
				($collection['via']['targetField'] ?? null),
				$collection['id'] . ': the via join must collect object ids, so the outer scope compares identities.'
			);
			$joins++;
		}

		$this->assertSame(1, $joins, 'Expected exactly the paymentRequests via join.');

	}//end testViaJoinMatchesOnObjectIdentity()

	/**
	 * A parent sees their own contribution invoices and the requests on them,
	 * scoped by the same customerMasterId claim as a customer, named by the
	 * amount fields ARInvoice declares, with the voluntary notice and the pay
	 * action; nothing from the customer's other collections (REQ-SCON-010).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-010)
	 */
	public function testTheParentManifestListsTheContributionInvoicesAndThePayAction(): void {
		$manifest = $this->provider->getContribution(['audience' => 'parent']);

		self::assertIsArray($manifest);
		$ids = array_column($manifest['collections'], 'id');
		self::assertSame(['salesInvoices', 'paymentRequests'], $ids);

		$invoices = $manifest['collections'][0];
		self::assertSame('customerId', $invoices['scopeField']);
		self::assertSame('customerMasterId', $invoices['scopeClaim']);
		self::assertSame('pay', $invoices['rowAction']);
		self::assertContains('grossAmount', $invoices['fields']);
		self::assertContains('invoiceNote', $invoices['fields']);
		self::assertNotContains('totalAmount', $invoices['fields']);
		self::assertContains('invoiceLines', $invoices['fields']);
		self::assertNotContains('lines', $invoices['fields']);
		self::assertContains('grossAmount', array_column($invoices['columns'], 'field'));

		$requests = $manifest['collections'][1];
		self::assertSame('customerMasterId', $requests['scopeClaim']);
		self::assertContains('description', $requests['fields']);

		self::assertSame('pay', $manifest['actions'][0]['id']);
		self::assertSame('/apps/shillinq/api/portal/payments/initiate', $manifest['actions'][0]['endpoint']);
	}//end testTheParentManifestListsTheContributionInvoicesAndThePayAction()

	/**
	 * An employer sees the invoices billed to their organisation and the
	 * requests on them, scoped by the customerMasterId claim, with only the
	 * pay action: no quotes, orders or contracts, no voluntary notice and no
	 * decline (REQ-SPC-023).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md (REQ-SPC-023)
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-nothing-else-of-the-customers-surface
	 */
	public function testTheEmployerManifestListsTheInvoicesAndThePayAction(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'employer']);

		self::assertIsArray(actual: $manifest);
		self::assertSame(expected: 'Facturen', actual: $manifest['label']);
		self::assertSame(expected: ['salesInvoices', 'paymentRequests'], actual: array_column($manifest['collections'], 'id'));
		$join = ['register' => 'shillinq', 'schema' => 'CustomerMaster', 'scopeField' => 'kvkNumber', 'targetField' => 'id', 'match' => 'scopeField'];
		foreach ($manifest['collections'] as $collection) {
			self::assertSame(expected: 'session.kvk', actual: $collection['scopeClaim']);
			self::assertSame(expected: $join, actual: $collection['via']);
			self::assertArrayNotHasKey(key: 'noticeField', array: $collection);
		}

		self::assertSame(expected: ['customerId', 'debtor.customerMasterId'], actual: array_column($manifest['collections'], 'scopeField'));

		$customer = $this->collectionsById(manifest: $this->provider->getContribution(subject: self::CUSTOMER_SUBJECT));
		$invoices = $manifest['collections'][0];
		unset($invoices['via']);
		self::assertSame(expected: ['scopeClaim' => 'session.kvk'] + $customer['salesInvoices'], actual: ['scopeClaim' => 'session.kvk'] + $invoices);
		self::assertSame(expected: ['pay'], actual: array_column($manifest['actions'], 'id'));
		self::assertSame(expected: 'session.kvk', actual: $manifest['actions'][0]['scopeClaim']);
		self::assertSame(expected: 'customerMasterId', actual: $customer['salesInvoices']['scopeClaim']);
		self::assertSame(expected: ['salesInvoices', 'paymentRequests'], actual: array_column($manifest['pages'], 'id'));
	}//end testTheEmployerManifestListsTheInvoicesAndThePayAction()

	/**
	 * A client-portal account sees the invoices billed to the client
	 * organisation it is linked to and the requests on them, found through
	 * the customer whose externalReference is its pipelinq.clientId claim,
	 * read only: no quotes, orders or contracts and no action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-invoices-billed-to-its-organisation
	 */
	public function testTheClientManifestListsTheLinkedClientsInvoicesReadOnly(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);

		self::assertIsArray(actual: $manifest);
		self::assertSame(expected: 'Facturen', actual: $manifest['label']);
		self::assertSame(
			expected: ['salesInvoices', 'paymentRequests', 'myOrders', 'myBilling', 'myStripCards', 'mySupportHours', 'subscriptions'],
			actual: array_column($manifest['collections'], 'id')
		);
		$join = ['register' => 'shillinq', 'schema' => 'CustomerMaster', 'scopeField' => 'externalReference', 'targetField' => 'id', 'match' => 'scopeField'];
		foreach (array_slice($manifest['collections'], 0, 2) as $collection) {
			self::assertSame(expected: 'pipelinq.clientId', actual: $collection['scopeClaim']);
			self::assertSame(expected: $join, actual: $collection['via']);
		}

		self::assertSame(
			expected: ['customerId', 'debtor.customerMasterId', 'customerReference', 'externalReference', 'clientId', 'clientId', 'customerMasterId'],
			actual: array_column($manifest['collections'], 'scopeField')
		);
		self::assertSame(expected: ['create-order'], actual: array_column($manifest['actions'], 'id'));
		self::assertSame(expected: ['salesInvoices', 'paymentRequests', 'myOrders'], actual: array_column($manifest['pages'], 'id'));
	}//end testTheClientManifestListsTheLinkedClientsInvoicesReadOnly()

	/**
	 * Scenario: the order page lists the client's orders, and only its own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md
	 */
	public function testTheClientsOrdersAreScopedByItsLinkedCustomer(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);
		$byId     = array_column($manifest['collections'], null, 'id');

		self::assertSame(expected: 'SalesOrder', actual: $byId['myOrders']['schema']);
		self::assertSame(expected: 'customerReference', actual: $byId['myOrders']['scopeField']);
		self::assertSame(expected: 'pipelinq.clientId', actual: $byId['myOrders']['scopeClaim']);
		self::assertSame(expected: 'externalReference', actual: $byId['myOrders']['via']['scopeField']);
		self::assertSame(expected: ['orderNumber', 'orderDate', 'status', 'purchaseNumber', 'currency'], actual: $byId['myOrders']['fields']);
		self::assertTrue(condition: $byId['myOrders']['listable']);
	}//end testTheClientsOrdersAreScopedByItsLinkedCustomer()

	/**
	 * Scenario: the client places an order through a forward the server prices.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md
	 */
	public function testTheClientMayPlaceAnOrderWithItsLinesAndPurchaseNumber(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);
		$action   = array_column($manifest['actions'], null, 'id')['create-order'];

		self::assertSame(expected: 'endpoint-forward', actual: $action['type']);
		self::assertSame(expected: '/apps/shillinq/api/portal/orders', actual: $action['endpoint']);
		self::assertSame(expected: 'POST', actual: $action['method']);
		self::assertSame(expected: 'pipelinq.clientId', actual: $action['scopeClaim']);
		self::assertSame(expected: ['lines', 'purchaseNumber', 'term'], actual: $action['fields']);
		self::assertArrayNotHasKey(key: 'rowField', array: $action);
	}//end testTheClientMayPlaceAnOrderWithItsLinesAndPurchaseNumber()

	/**
	 * A client-portal account reads its own payment term: the customer whose
	 * externalReference is its pipelinq.clientId claim, read directly by that
	 * field, one non-listable row with only paymentTermDays, so the site shows
	 * the client's term instead of a number written in it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testTheClientManifestReadsItsOwnPaymentTerm(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);
		$billing  = array_values(array_filter($manifest['collections'], static fn (array $collection): bool => $collection['id'] === 'myBilling'));

		self::assertCount(expectedCount: 1, haystack: $billing);
		self::assertSame(expected: 'CustomerMaster', actual: $billing[0]['schema']);
		self::assertSame(expected: 'externalReference', actual: $billing[0]['scopeField']);
		self::assertSame(expected: 'pipelinq.clientId', actual: $billing[0]['scopeClaim']);
		self::assertArrayNotHasKey(key: 'via', array: $billing[0]);
		self::assertFalse(condition: $billing[0]['listable']);
		self::assertSame(expected: ['paymentTermDays', 'deliveryMethod', 'invoiceEmail', 'address'], actual: $billing[0]['fields']);
		self::assertSame(expected: 'Betaaltermijn', actual: $billing[0]['fieldConfigs']['paymentTermDays']['label']);
		self::assertSame(expected: '{value} dagen', actual: $billing[0]['fieldConfigs']['paymentTermDays']['template']);
	}//end testTheClientManifestReadsItsOwnPaymentTerm()

	/**
	 * A client-portal account reads how its invoices reach it: the way, in
	 * Dutch words, and the address (board conduction/PtInvoices 'Factuur'
	 * and 'Naar'), and nothing else of its debtor record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testTheClientManifestReadsHowItsInvoicesReachIt(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);
		$billing  = array_column($manifest['collections'], null, 'id')['myBilling'];

		self::assertSame(expected: 'Factuur', actual: $billing['fieldConfigs']['deliveryMethod']['label']);
		self::assertSame(
			expected: 'in dit portaal en via Peppol',
			actual: $billing['fieldConfigs']['deliveryMethod']['valueLabels']['peppol']
		);
		self::assertSame(expected: 'Factuur-e-mailadres', actual: $billing['fieldConfigs']['invoiceEmail']['label']);
		self::assertNotContains(needle: 'iban', haystack: $billing['fields']);
		self::assertContains(needle: 'address', haystack: $billing['fields']);
		self::assertSame(expected: 'Adres', actual: $billing['fieldConfigs']['address']['label']);
		self::assertSame(expected: $billing['fields'], actual: $billing['detail']['fields']);
	}//end testTheClientManifestReadsHowItsInvoicesReachIt()

	/**
	 * A client-portal account reads its own strip cards: the prepaid pools
	 * whose clientId is the debtor code of the customer whose
	 * externalReference is its pipelinq.clientId claim, read only, as rows the
	 * site reads (no page of their own), in Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-its-own-strip-cards
	 */
	public function testTheClientManifestReadsItsOwnStripCards(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);
		$cards    = array_values(array_filter($manifest['collections'], static fn (array $collection): bool => $collection['id'] === 'myStripCards'));

		self::assertCount(expectedCount: 1, haystack: $cards);
		self::assertSame(expected: 'RetainerPool', actual: $cards[0]['schema']);
		self::assertSame(expected: 'clientId', actual: $cards[0]['scopeField']);
		self::assertSame(expected: 'pipelinq.clientId', actual: $cards[0]['scopeClaim']);
		self::assertSame(
			expected: ['register' => 'shillinq', 'schema' => 'CustomerMaster', 'scopeField' => 'externalReference', 'targetField' => 'customerId', 'match' => 'scopeField'],
			actual: $cards[0]['via']
		);
		self::assertSame(expected: ['poolKind' => ['prepaid']], actual: $cards[0]['filter']);
		self::assertFalse(condition: $cards[0]['listable']);
		self::assertContains(needle: 'purchasedHours', haystack: $cards[0]['fields']);
		// Hours left is the live balance, not the migration's opening balance (REQ-RETN-014).
		self::assertContains(needle: 'remainingHours', haystack: $cards[0]['fields']);
		self::assertContains(needle: 'lowBalance', haystack: $cards[0]['fields']);
		self::assertNotContains(needle: 'openingBalanceHours', haystack: $cards[0]['fields']);
		self::assertContains(needle: 'periodEnd', haystack: $cards[0]['fields']);
		self::assertSame(expected: 'Strippenkaarten', actual: $cards[0]['label']);
		self::assertSame(expected: 'Uren gekocht', actual: $cards[0]['fieldConfigs']['purchasedHours']['label']);
		self::assertSame(expected: 'Uren over', actual: $cards[0]['fieldConfigs']['remainingHours']['label']);
		self::assertSame(expected: 'Laag saldo', actual: $cards[0]['fieldConfigs']['lowBalance']['label']);
		self::assertSame(expected: 'Geldig tot', actual: $cards[0]['fieldConfigs']['periodEnd']['label']);

		// No other audience reads them.
		foreach (['customer', 'supplier', 'accountant', 'parent', 'employer'] as $audience) {
			$other = $this->provider->getContribution(subject: ['audience' => $audience]);
			self::assertNotContains(needle: 'myStripCards', haystack: array_column($other['collections'], 'id'), message: $audience);
		}
	}//end testTheClientManifestReadsItsOwnStripCards()

	/**
	 * The customer's own subscriptions carry the contracted seats and storage too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-the-portal-reads-the-contracted-seats-and-storage
	 */
	public function testTheCustomerSubscriptionsExposeTheContractedSeatsAndStorage(): void {
		$manifest = $this->provider->getContribution(subject: self::CUSTOMER_SUBJECT);
		$subscriptions = array_column($manifest['collections'], null, 'id')['subscriptions'];

		self::assertSame(expected: 'RecurringInvoiceProfile', actual: $subscriptions['schema']);
		self::assertContains(needle: 'contractedSeats', haystack: $subscriptions['fields']);
		self::assertContains(needle: 'contractedStorageBytes', haystack: $subscriptions['fields']);
	}//end testTheCustomerSubscriptionsExposeTheContractedSeatsAndStorage()

	/**
	 * A client reads its own support bundles: periodic hour pools under the
	 * strip cards' scope, read only, as rows the overview reads, in Dutch. A
	 * strip card is not a support bundle and a support bundle is no strip card.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-support-hours/specs/portal-contribution/spec.md
	 */
	public function testTheClientManifestReadsItsOwnSupportBundles(): void {
		$manifest = $this->provider->getContribution(subject: ['audience' => 'client']);
		$byId     = array_column($manifest['collections'], null, 'id');
		$hours    = $byId['mySupportHours'];

		self::assertSame(expected: 'RetainerPool', actual: $hours['schema']);
		self::assertSame(expected: 'pipelinq.clientId', actual: $hours['scopeClaim']);
		// The same scope as the strip cards: through the customer's debtor code.
		self::assertSame(expected: $byId['myStripCards']['scopeField'], actual: $hours['scopeField']);
		self::assertSame(expected: $byId['myStripCards']['via'], actual: $hours['via']);
		// Only periodic pools that count in hours; the strip cards keep only prepaid ones.
		self::assertSame(expected: ['poolKind' => ['periodic'], 'retainerRateUnit' => ['hour']], actual: $hours['filter']);
		self::assertSame(expected: ['prepaid'], actual: $byId['myStripCards']['filter']['poolKind']);
		self::assertFalse(condition: $hours['listable']);
		foreach (['includedHours', 'usedHours', 'hoursLeft', 'periodEnd', 'rolloverPolicy'] as $field) {
			self::assertContains(needle: $field, haystack: $hours['fields']);
		}

		self::assertSame(expected: 'Supporturen', actual: $hours['label']);
		self::assertSame(expected: 'Uren in de bundel', actual: $hours['fieldConfigs']['includedHours']['label']);
		self::assertSame(expected: 'Uren gebruikt', actual: $hours['fieldConfigs']['usedHours']['label']);
		self::assertSame(expected: 'Uren over', actual: $hours['fieldConfigs']['hoursLeft']['label']);
		self::assertSame(expected: 'Laatste dag', actual: $hours['fieldConfigs']['periodEnd']['label']);

		foreach (['customer', 'supplier', 'accountant', 'parent', 'employer'] as $audience) {
			$other = $this->provider->getContribution(subject: ['audience' => $audience]);
			self::assertNotContains(needle: 'mySupportHours', haystack: array_column($other['collections'], 'id'), message: $audience);
		}
	}//end testTheClientManifestReadsItsOwnSupportBundles()

	/**
	 * A client reads its own subscriptions for the limits on its environment
	 * page: the RecurringInvoiceProfile rows of the customer whose
	 * externalReference is its pipelinq.clientId claim, with the contracted
	 * seats and storage, read only and not listable. A customer keeps its own
	 * listable subscriptions, scoped on its customerMasterId claim.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-subscription-limits/specs/portal-contribution/spec.md
	 */
	public function testTheClientManifestReadsItsOwnSubscriptionLimits(): void {
		$manifest      = $this->provider->getContribution(subject: ['audience' => 'client']);
		$subscriptions = array_values(array_filter($manifest['collections'], static fn (array $collection): bool => $collection['id'] === 'subscriptions'));

		self::assertCount(expectedCount: 1, haystack: $subscriptions);
		self::assertSame(expected: 'RecurringInvoiceProfile', actual: $subscriptions[0]['schema']);
		self::assertSame(expected: 'customerMasterId', actual: $subscriptions[0]['scopeField']);
		self::assertSame(expected: 'pipelinq.clientId', actual: $subscriptions[0]['scopeClaim']);
		$join = [
			'register'    => 'shillinq',
			'schema'      => 'CustomerMaster',
			'scopeField'  => 'externalReference',
			'targetField' => 'id',
			'match'       => 'scopeField',
		];
		self::assertSame(expected: $join, actual: $subscriptions[0]['via']);
		self::assertFalse(condition: $subscriptions[0]['listable']);
		self::assertContains(needle: 'contractedSeats', haystack: $subscriptions[0]['fields']);
		self::assertContains(needle: 'contractedStorageBytes', haystack: $subscriptions[0]['fields']);
		self::assertArrayNotHasKey(key: 'rowAction', array: $subscriptions[0]);
		self::assertSame(expected: 'Mijn abonnementen', actual: $subscriptions[0]['label']);
		self::assertNotContains(needle: 'cancel-subscription', haystack: array_column($manifest['actions'], 'id'));

		// A customer's own subscriptions stay as they were: listable, on its own claim.
		$customerManifest = $this->provider->getContribution(subject: ['audience' => 'customer']);
		$customer         = array_column($customerManifest['collections'], null, 'id')['subscriptions'];
		self::assertSame(expected: 'customerMasterId', actual: $customer['scopeClaim']);
		self::assertArrayNotHasKey(key: 'via', array: $customer);
		self::assertTrue(condition: $customer['listable']);
	}//end testTheClientManifestReadsItsOwnSubscriptionLimits()

	/**
	 * A client's contract block reads its subscription's purchase number and data
	 * location on the same scoped, read-only collection, never the lines with
	 * their revenue account and cost centre. The customer's own subscriptions keep
	 * their fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-subscription-contract-facts/specs/portal-contribution/spec.md
	 */
	public function testTheClientSubscriptionCarriesItsContractFacts(): void {
		$client   = array_column($this->provider->getContribution(subject: ['audience' => 'client'])['collections'], null, 'id')['subscriptions'];
		$customer = array_column($this->provider->getContribution(subject: ['audience' => 'customer'])['collections'], null, 'id')['subscriptions'];

		foreach (['purchaseOrderNumber', 'dataLocation', 'perPeriodNetAmount', 'contractedSeats', 'startDate'] as $field) {
			self::assertContains(needle: $field, haystack: $client['fields'], message: $field);
		}

		// The lines carry revenueAccount and costCenter, internal bookkeeping a client must not read.
		self::assertNotContains(needle: 'lines', haystack: $client['fields']);

		self::assertSame(expected: 'pipelinq.clientId', actual: $client['scopeClaim']);
		self::assertFalse(condition: $client['listable']);
		self::assertSame(expected: [], actual: array_values(array_intersect(['purchaseOrderNumber', 'dataLocation', 'perPeriodNetAmount'], $customer['fields'])));
	}//end testTheClientSubscriptionCarriesItsContractFacts()

	/**
	 * A parent can answer the voluntary reminder with "I will not pay": the
	 * parent manifest declares the decline action next to pay, forwarding only
	 * the invoice id to an instance-local path; a customer never sees it
	 * (REQ-SCON-013).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-013)
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-a-parent-declines-a-voluntary-contribution
	 */
	public function testOnlyTheParentManifestCarriesTheDeclineAction(): void {
		$parent = $this->provider->getContribution(['audience' => 'parent']);
		$actions = [];
		foreach ($parent['actions'] as $action) {
			$actions[$action['id']] = $action;
		}

		self::assertSame(['pay', 'decline'], array_keys($actions));
		$decline = $actions['decline'];
		// The name the Dutch reminder tells the parent to choose (docudesk-templates.json).
		self::assertSame('Ik betaal niet', $decline['label']);
		self::assertSame('endpoint-forward', $decline['type']);
		self::assertSame('/apps/shillinq/api/portal/contributions/decline', $decline['endpoint']);
		self::assertSame('POST', $decline['method']);
		self::assertSame(['invoiceId'], $decline['fields']);
		self::assertSame('low', $decline['minTrust']);

		$customer = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		self::assertSame(expected: ['pay', 'pay-request', 'cancel-subscription', 'withdraw', 'contactEdit', 'consentOn', 'consentOff'], actual: array_column($customer['actions'], 'id'));
	}//end testOnlyTheParentManifestCarriesTheDeclineAction()

	/**
	 * A customer sees their payment requests that stand without an invoice,
	 * scoped by the request's own customer reference, and pays one from its
	 * row: the pay-request action forwards the proven row id as
	 * paymentRequestId, only for a pending request. A parent sees neither
	 * (REQ-SPPI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	public function testARequestWithoutAnInvoiceIsListedAndPayable(): void {
		$customer = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$requests = $this->collectionsById($customer)['requestPayments'];

		self::assertSame('PaymentRequest', $requests['schema']);
		self::assertSame('customerId', $requests['scopeField']);
		self::assertSame('customerMasterId', $requests['scopeClaim']);
		self::assertArrayNotHasKey('via', $requests);
		self::assertSame('pay-request', $requests['rowAction']);
		foreach (['description', 'amount', 'state', 'paymentLink', 'confirmationSummary'] as $field) {
			self::assertContains($field, $requests['fields']);
		}

		$actions = array_column($customer['actions'], null, 'id');
		self::assertSame(
			[
				'id' => 'pay-request',
				'label' => 'Nu betalen',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/payments/initiate',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'paymentRequestId',
				'rowWhen' => ['field' => 'state', 'in' => ['pending']],
			],
			$actions['pay-request']
		);

		$parent = $this->provider->getContribution(['audience' => 'parent']);
		self::assertNotContains('requestPayments', array_column($parent['collections'], 'id'));
		self::assertNotContains('pay-request', array_column($parent['actions'], 'id'));
	}//end testARequestWithoutAnInvoiceIsListedAndPayable()

	/**
	 * Portaliq offers a per-row Pay now button only for an action that names
	 * the body key for the row id and the rows it applies to (portaliq #805).
	 * The pay action names invoiceId and gates on lifecycleState, the field an
	 * ARInvoice row carries, with exactly the receiver's payable states; the
	 * parent's invoice cards show the voluntary notice; payment request rows
	 * offer nothing (REQ-SPPI-009).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-009)
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-guardian-gets-a-pay-now-button-on-an-open-contribution-only
	 */
	public function testThePayActionNamesItsRowKeyAndItsPayableRows(): void {
		$payable = (new \ReflectionClassConstant(\OCA\Shillinq\Service\Payment\PaymentRecords::class, 'PAYABLE_STATES'))->getValue();
		$invoiceProperties = $this->effectiveRegister()['components']['schemas']['ARInvoice']['properties'];
		self::assertSame(['issued', 'partially-paid', 'overdue'], $payable, 'the payable states are the ones the spec names');

		foreach ([self::CUSTOMER_SUBJECT, ['audience' => 'parent']] as $subject) {
			$manifest = $this->provider->getContribution($subject);
			$pay = array_column($manifest['actions'], null, 'id')['pay'];
			self::assertSame('invoiceId', $pay['rowField'], $subject['audience']);
			self::assertSame(['field' => 'lifecycleState', 'in' => $payable], $pay['rowWhen'], $subject['audience']);
			self::assertArrayHasKey($pay['rowWhen']['field'], $invoiceProperties, 'rowWhen names a field ARInvoice does not declare');

			$collections = $this->collectionsById($manifest);
			self::assertContains($pay['rowWhen']['field'], $collections['salesInvoices']['fields'], 'the portal cannot evaluate rowWhen on a field the list does not carry');
			self::assertArrayNotHasKey('rowAction', $collections['paymentRequests'], $subject['audience']);
		}

		$parentInvoices = $this->collectionsById($this->provider->getContribution(['audience' => 'parent']))['salesInvoices'];
		self::assertSame('invoiceNote', $parentInvoices['noticeField']);
		self::assertArrayHasKey('invoiceNote', $invoiceProperties);
		self::assertContains('invoiceNote', $parentInvoices['fields']);

		$customerInvoices = $this->collectionsById($this->provider->getContribution(self::CUSTOMER_SUBJECT))['salesInvoices'];
		self::assertArrayNotHasKey('noticeField', $customerInvoices);
	}//end testThePayActionNamesItsRowKeyAndItsPayableRows()
	/**
	 * A draft invoice, or one waiting for approval, never reaches the customer, the parent or the employer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-does-not-see-a-draft-invoice
	 */
	public function testOnlySentInvoicesReachThePortal(): void {
		foreach (['customer', 'parent', 'employer'] as $audience) {
			$manifest = (new PortalContributionProvider())->getContribution(['audience' => $audience]);
			$sales    = array_values(array_filter($manifest['collections'], static fn (array $c): bool => $c['id'] === 'salesInvoices'))[0];
			$states   = $sales['filter']['lifecycleState'];
			foreach (['draft', 'awaiting-approval', 'approved'] as $inside) {
				$this->assertNotContains(needle: $inside, haystack: $states, message: $audience.': '.$inside);
			}

			$this->assertContains(needle: 'issued', haystack: $states);
			$this->assertContains(needle: 'paid', haystack: $states);
		}
	}//end testOnlySentInvoicesReachThePortal()

	/**
	 * The invoice card on the overview reads in the language of the request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-brands-reads-her-invoices-in-english
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-the-same-card-in-dutch
	 */
	public function testTheInvoiceCardReadsInTheLanguageOfTheRequest(): void {
		$expected = [
			'en' => ['Invoices', 'All invoices', 'Unpaid'],
			'nl' => ['Facturen', 'Alle facturen', 'Open'],
		];
		foreach ($expected as $language => [$card, $cta, $unpaid]) {
			$provider = new PortalContributionProvider(l10nFactory: $this->catalogueFactory(language: $language));
			$manifest = $provider->getContribution(self::CUSTOMER_SUBJECT);
			$pages = array_column($manifest['pages'], null, 'id');
			$blocks = $pages['invoicesOnOverview']['blocks'];

			self::assertSame(expected: $card, actual: $blocks[0]['label'], message: $language);
			self::assertSame(expected: $cta, actual: $blocks[1]['label'], message: $language);
			$labels = array_column($manifest['collections'], null, 'id')['salesInvoices']['fieldConfigs']['lifecycleState']['valueLabels'];
			self::assertSame(expected: $unpaid, actual: $labels['issued'], message: $language);
		}
	}//end testTheInvoiceCardReadsInTheLanguageOfTheRequest()
}//end class
