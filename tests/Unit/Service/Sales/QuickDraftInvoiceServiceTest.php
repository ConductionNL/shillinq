<?php

/**
 * Tests for the quick draft of a sales invoice.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Sales
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Sales;

use OCA\Shillinq\Service\Sales\InvoiceParties;
use OCA\Shillinq\Service\Sales\QuickDraftInvoiceService;
use OCA\Shillinq\Kernel\Exception\QuickDraftRefusedException;
use OCA\Shillinq\Service\PaymentTerm;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Standards\RuleEngine;
use OCA\Shillinq\Standards\Violation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

/**
 * The server numbers, totals and stamps the draft; the browser only sends
 * the customer, dates and lines.
 */
final class QuickDraftInvoiceServiceTest extends TestCase {

	/**
	 * The object store.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private SchemaRefusingStore $store;

	/**
	 * The random suffixes handed out, in order.
	 *
	 * @var list<string>
	 */
	private array $suffixes = ['a1b2c3d4'];

	/**
	 * The default payment term setting the service reads, empty when unset.
	 *
	 * @var string
	 */
	private string $defaultTerm = '';

	/**
	 * The service over a store with one customer in each of two administrations.
	 *
	 * @param list<array<string,mixed>> $invoices       ARInvoices already present.
	 * @param array<string,mixed>       $administration Fields that replace those of adm-1.
	 *
	 * @return QuickDraftInvoiceService
	 */
	private function service(array $invoices=[], array $administration=[], array $customer=[]): QuickDraftInvoiceService {
		$this->store = new SchemaRefusingStore(
			data: [
				'Administration' => [
					array_merge(
					[
						'id' => 'adm-uuid-1',
						'administrationCode' => 'adm-1',
						'name' => 'Voorbeeld Advies B.V.',
						'kvkNumber' => '12345678',
						'vatNumber' => 'NL123456789B01',
						'jurisdiction' => 'NL',
						'address' => ['street' => 'Stationsplein', 'houseNumber' => '1', 'postcode' => '3311 AA', 'city' => 'Zuiddrecht', 'country' => 'NL'],
					],
					$administration
					),
				],
				'CustomerMaster' => [
					$customer + [
						'id' => 'uuid-a',
						'customerId' => 'cust-a',
						'administrationId' => 'adm-1',
						'paymentTerms' => 'net14',
						'legalName' => 'Gemeente Voorbeeld',
						'vatId' => 'NL001234567B01',
						'address' => ['street' => 'Lindelaan', 'houseNumber' => '14', 'postcode' => '3312 AB', 'city' => 'Zuiddrecht', 'country' => 'NL'],
					],
					['id' => 'uuid-x', 'customerId' => 'cust-x', 'administrationId' => 'adm-2'],
				],
				'ARInvoice' => $invoices,
			]
		);
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(fn (): string => (string)array_shift($this->suffixes));

		return new QuickDraftInvoiceService(objectService: $this->store, registerLocation: $settings, random: $random, parties: new InvoiceParties(), paymentTerm: $this->paymentTerm());
	}//end service()

	/**
	 * The default payment term over an app config holding $this->defaultTerm.
	 *
	 * @return PaymentTerm
	 */
	private function paymentTerm(): PaymentTerm {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($key === PaymentTerm::CONFIG_KEY ? $this->defaultTerm : $default)
		);

		return new PaymentTerm(appConfig: $appConfig);
	}//end paymentTerm()

	/**
	 * A valid request.
	 *
	 * @param array<string,mixed> $overrides Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private static function request(array $overrides=[]): array {
		return array_merge(
			[
				'customerId' => 'cust-a',
				'invoiceDate' => '2026-10-21',
				'reference' => 'PO-7',
				'glAccount' => '8000',
				'lines' => [
					['description' => 'Advies', 'quantity' => 3, 'unitPrice' => 33.33, 'vatRate' => 21],
					['description' => 'Boek', 'quantity' => 1, 'unitPrice' => 10, 'vatRate' => 9, 'glAccount' => '8100'],
					['description' => '', 'quantity' => 1, 'unitPrice' => 0, 'vatRate' => 21],
				],
			],
			$overrides
		);
	}//end request()

	/**
	 * The server computes the totals and ignores totals, number, state and
	 * administration sent by the browser. The reference and each line's GL
	 * account are kept on the draft.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md#scenario-the-reference-and-gl-account-survive-the-save
	 */
	public function testTheServerTotalsNumbersAndStampsTheDraft(): void {
		$invoice = $this->service()->draft(
			administrationId: 'adm-1',
			request: self::request(
				[
					'netAmount' => 1,
					'vatAmount' => 1,
					'grossAmount' => 1,
					'invoiceNumber' => 'MINE-1',
					'lifecycleState' => 'paid',
					'administrationId' => 'adm-2',
				]
			)
		);

		$this->assertSame('adm-1', $invoice['administrationId']);
		$this->assertSame(expected: 'uuid-a', actual: $invoice['customerId'], message: 'the invoice names the customer by its object UUID, not its code');
		$this->assertSame('draft', $invoice['lifecycleState']);
		$this->assertSame('DRAFT-20261021-a1b2c3d4', $invoice['invoiceNumber']);
		$this->assertSame(109.99, $invoice['netAmount']);
		$this->assertSame(21.9, $invoice['vatAmount']);
		$this->assertSame(131.89, $invoice['grossAmount']);
		$this->assertSame('2026-10', $invoice['periodId']);
		$this->assertSame('PO-7', $invoice['customerReference']);
		$this->assertCount(2, $invoice['invoiceLines']);
		$this->assertSame(99.99, $invoice['invoiceLines'][0]['netAmount']);
		$this->assertSame('8000', $invoice['invoiceLines'][0]['glAccount']);
		$this->assertSame('8100', $invoice['invoiceLines'][1]['glAccount']);
		$this->assertSame('obj-1', $invoice['id']);
		$this->assertCount(1, $this->store->saved);
		$this->assertSame('adm-1', $this->store->saved[0]['object']['administrationId']);
	}//end testTheServerTotalsNumbersAndStampsTheDraft()

	/**
	 * The draft carries what EN 16931 asks of an issued invoice: type code,
	 * specification, line total, one VAT breakdown group per rate and both
	 * parties, so the issue guard's mandatory rules hold once it is numbered.
	 *
	 * @return void
	 */
	public function testTheDraftHoldsEveryMandatoryIssueRule(): void {
		$invoice = $this->service()->draft(administrationId: 'adm-1', request: self::request());

		$this->assertSame(expected: '380', actual: $invoice['invoiceTypeCode']);
		$this->assertSame(expected: 'urn:cen.eu:en16931:2017', actual: $invoice['specificationId']);
		$this->assertSame(expected: 109.99, actual: $invoice['lineNetTotal']);
		$this->assertSame(
			expected: [
				['category' => 'S', 'rate' => 21.0, 'taxableAmount' => 99.99, 'taxAmount' => 21.0],
				['category' => 'S', 'rate' => 9.0, 'taxableAmount' => 10.0, 'taxAmount' => 0.9],
			],
			actual: $invoice['vatBreakdown']
		);
		$this->assertSame(expected: 'Voorbeeld Advies B.V.', actual: $invoice['sellerName']);
		$this->assertSame(expected: 'Stationsplein 1, 3311 AA Zuiddrecht', actual: $invoice['sellerAddress']);
		$this->assertSame(expected: 'NL123456789B01', actual: $invoice['sellerVatId']);
		$this->assertSame(expected: 'Gemeente Voorbeeld', actual: $invoice['buyerName']);
		$this->assertSame(expected: 'Lindelaan 14, 3312 AB Zuiddrecht', actual: $invoice['buyerAddress']);
		$this->assertSame(expected: 'NL', actual: $invoice['buyerCountryCode']);

		// RuleComplianceGuard judges the draft, 21 % and 9 % lines both coded S,
		// with the number issue will give it.
		$invoice = $this->service()->draft(administrationId: 'adm-1', request: self::request());
		$invoice['invoiceNumber'] = '2026-000001';
		$mandatory = array_values(
			array_map(
				static fn (Violation $violation): string => $violation->ruleId,
				array_filter(
					RuleEngine::evaluate('ARInvoice', $invoice, ['jurisdiction' => 'NL', 'administrationId' => 'adm-1']),
					static fn (Violation $violation): bool => $violation->severity === 'mandatory'
				)
			)
		);
		$this->assertSame(expected: [], actual: $mandatory);
	}//end testTheDraftHoldsEveryMandatoryIssueRule()

	/**
	 * An administration without an address leaves the seller address out, so
	 * the issue guard refuses the invoice instead of printing an empty one.
	 *
	 * @return void
	 */
	public function testAnAdministrationWithoutAnAddressLeavesTheSellerAddressOut(): void {
		$invoice = $this->service(administration: ['address' => null])->draft(administrationId: 'adm-1', request: self::request());

		$this->assertArrayNotHasKey(key: 'sellerAddress', array: $invoice);
		$this->assertSame(expected: 'Voorbeeld Advies B.V.', actual: $invoice['sellerName']);
	}//end testAnAdministrationWithoutAnAddressLeavesTheSellerAddressOut()

	/**
	 * Without a due date the customer's payment terms set it.
	 *
	 * @return void
	 */
	public function testTheDueDateFollowsTheCustomersTerms(): void {
		$invoice = $this->service()->draft(administrationId: 'adm-1', request: self::request());
		$this->assertSame('2026-11-04', $invoice['dueDate']);

		$given = $this->service()->draft(administrationId: 'adm-1', request: self::request(['dueDate' => '2026-12-01']));
		$this->assertSame('2026-12-01', $given['dueDate']);
	}//end testTheDueDateFollowsTheCustomersTerms()

	/**
	 * The CustomerMaster's own paymentTermDays sets the due date, ahead of a
	 * free-form paymentTerms; a value outside 0 to 365 is not a term and the
	 * free-form terms decide again.
	 *
	 * @return void
	 */
	public function testTheCustomersPaymentTermDaysSetTheDueDate(): void {
		$week = $this->service(customer: ['paymentTermDays' => 7])->draft(administrationId: 'adm-1', request: self::request());
		$this->assertSame('2026-10-28', $week['dueDate']);

		$immediate = $this->service(customer: ['paymentTermDays' => 0])->draft(administrationId: 'adm-1', request: self::request());
		$this->assertSame('2026-10-21', $immediate['dueDate']);

		$outOfRange = $this->service(customer: ['paymentTermDays' => 400])->draft(administrationId: 'adm-1', request: self::request());
		$this->assertSame('2026-11-04', $outOfRange['dueDate']);
	}//end testTheCustomersPaymentTermDaysSetTheDueDate()

	/**
	 * A customer's own paymentTermDays wins over the default payment term setting.
	 *
	 * @return void
	 */
	public function testTheCustomersOwnTermWinsOverTheConfiguredDefault(): void {
		$this->defaultTerm = '14';
		$invoice = $this->service(customer: ['paymentTermDays' => 7])->draft(administrationId: 'adm-1', request: self::request());
		$this->assertSame('2026-10-28', $invoice['dueDate']);
	}//end testTheCustomersOwnTermWinsOverTheConfiguredDefault()

	/**
	 * A number already used in the administration is not reused.
	 *
	 * @return void
	 */
	public function testATakenNumberIsNotReused(): void {
		$this->suffixes = ['a1b2c3d4', 'e5f6a7b8'];
		$invoice = $this->service(
			[['id' => 'inv-1', 'administrationId' => 'adm-1', 'invoiceNumber' => 'DRAFT-20261021-a1b2c3d4']]
		)->draft(administrationId: 'adm-1', request: self::request());

		$this->assertSame('DRAFT-20261021-e5f6a7b8', $invoice['invoiceNumber']);
	}//end testATakenNumberIsNotReused()

	/**
	 * Two hours of consulting become one invoice line in `invoiceLines`, and the
	 * empty line is dropped; the payload has no `lines` key (REQ-IQD-006).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md#scenario-a-consultancy-drafts-two-hours-of-work
	 */
	public function testAConsultancyDraftsTwoHoursOfWork(): void {
		$invoice = $this->service()->draft(
			administrationId: 'adm-1',
			request: self::request(
				['lines' => [
					['description' => ' Consulting ', 'quantity' => 2, 'unitPrice' => 100, 'vatRate' => 21],
					['description' => '', 'quantity' => 1, 'unitPrice' => 0, 'vatRate' => 21],
				]]
			)
		);

		$this->assertCount(1, $invoice['invoiceLines']);
		$line = $invoice['invoiceLines'][0];
		$this->assertSame('1', $line['lineId']);
		$this->assertSame('Consulting', $line['itemName']);
		$this->assertSame(100.0, (float)$line['netPrice']);
		$this->assertSame(200.0, (float)$line['netAmount']);
		$this->assertSame(21.0, (float)$line['vatRate']);
		$this->assertSame('S', $line['vatCategory']);
		$this->assertSame('C62', $line['unitCode']);
		$this->assertArrayNotHasKey('lines', $invoice);
		$this->assertSame(200.0, (float)$invoice['netAmount']);
		$this->assertSame(42.0, (float)$invoice['vatAmount']);
		$this->assertSame(242.0, (float)$invoice['grossAmount']);
	}//end testAConsultancyDraftsTwoHoursOfWork()

	/**
	 * OpenRegister drops an undeclared property, so every key the draft
	 * writes, and every key of its lines, is declared on ARInvoice.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md#scenario-the-reference-and-gl-account-survive-the-save
	 */
	public function testEveryWrittenKeyIsDeclared(): void {
		$root = dirname(__DIR__, 4) . '/lib/Settings';
		$files = glob($root . '/register.d/*.json');
		sort($files);
		$declared = [];
		$lineDeclared = [];
		foreach (array_merge([$root . '/shillinq_register.json'], $files) as $file) {
			$schema = (json_decode((string)file_get_contents($file), true)['components']['schemas']['ARInvoice'] ?? []);
			$declared = array_merge($declared, array_keys($schema['properties'] ?? []));
			$lineDeclared = array_merge($lineDeclared, array_keys($schema['properties']['invoiceLines']['items']['properties'] ?? []));
		}

		$this->service()->draft(administrationId: 'adm-1', request: self::request());
		$written = $this->store->saved[0]['object'];
		unset($written['id']);

		$this->assertSame([], array_values(array_diff(array_keys($written), $declared)));
		$this->assertSame([], array_values(array_diff(array_keys($written['invoiceLines'][0]), $lineDeclared)));
	}//end testEveryWrittenKeyIsDeclared()

	/**
	 * A customer of another administration is refused and nothing is saved.
	 *
	 * @return void
	 */
	public function testACustomerOfAnotherAdministrationIsRefused(): void {
		$service = $this->service();
		try {
			$service->draft(administrationId: 'adm-1', request: self::request(['customerId' => 'cust-x']));
			$this->fail('A foreign customer must be refused.');
		} catch (QuickDraftRefusedException $e) {
			$this->assertSame([], $this->store->saved);
		}
	}//end testACustomerOfAnotherAdministrationIsRefused()

	/**
	 * Refusals: no administration, no line with an amount, a bad VAT rate,
	 * a bad invoice date.
	 *
	 * @return void
	 */
	public function testInvalidRequestsAreRefused(): void {
		$cases = [
			['', self::request()],
			['adm-1', self::request(['lines' => [['description' => '', 'quantity' => 1, 'unitPrice' => 0, 'vatRate' => 21]]])],
			['adm-1', self::request(['lines' => [['description' => 'X', 'quantity' => 1, 'unitPrice' => 5, 'vatRate' => 150]]])],
			['adm-1', self::request(['invoiceDate' => 'tomorrow'])],
		];
		foreach ($cases as $index => [$administrationId, $request]) {
			$service = $this->service();
			try {
				$service->draft(administrationId: $administrationId, request: $request);
				$this->fail('Case ' . $index . ' must be refused.');
			} catch (QuickDraftRefusedException $e) {
				$this->assertSame([], $this->store->saved, 'Case ' . $index . ' saves nothing.');
			}
		}
	}//end testInvalidRequestsAreRefused()

	/**
	 * A draft sent with a client id stores it; the same client id sent again
	 * is answered with that draft and nothing new is saved (REQ-PMP-003).
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-mobile-pwa/specs/shillinq-mobile/spec.md#requirement-work-done-offline-is-queued-and-synced-once-req-pmp-003
	 *
	 * @return void
	 */
	public function testARepeatedClientIdReturnsTheExistingDraft(): void {
		$clientId = '3f1c9a52-7d4e-4b8a-9c21-5e6f7a8b9c0d';
		$this->service()->draft(administrationId: 'adm-1', request: self::request(['clientId' => strtoupper($clientId)]));
		$first = $this->store->saved[0]['object'];
		$this->assertSame($clientId, $first['clientId']);

		$existing = array_merge($first, ['id' => 'inv-1']);
		$again = $this->service(invoices: [$existing])->draft(
			administrationId: 'adm-1',
			request: self::request(['clientId' => $clientId, 'reference' => 'changed'])
		);

		$this->assertSame('inv-1', $again['id']);
		$this->assertSame('PO-7', $again['customerReference']);
		$this->assertSame([], $this->store->saved);
	}//end testARepeatedClientIdReturnsTheExistingDraft()

	/**
	 * The same client id in another administration is a new draft there, and a
	 * value that is not a client id is ignored, as on a desktop draft.
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-mobile-pwa/specs/shillinq-mobile/spec.md#requirement-work-done-offline-is-queued-and-synced-once-req-pmp-003
	 *
	 * @return void
	 */
	public function testOnlyAWellFormedClientIdOfTheSameAdministrationMatches(): void {
		$clientId = '3f1c9a52-7d4e-4b8a-9c21-5e6f7a8b9c0d';
		$elsewhere = ['id' => 'inv-9', 'administrationId' => 'adm-2', 'clientId' => $clientId];
		$drafted = $this->service(invoices: [$elsewhere])->draft(administrationId: 'adm-1', request: self::request(['clientId' => $clientId]));
		$this->assertNotSame('inv-9', $drafted['id']);
		$this->assertSame($clientId, $this->store->saved[0]['object']['clientId']);

		$this->suffixes = ['e5f6a7b8'];
		$this->service()->draft(administrationId: 'adm-1', request: self::request(['clientId' => 'not-a-uuid']));
		$this->assertArrayNotHasKey('clientId', $this->store->saved[0]['object']);
	}//end testOnlyAWellFormedClientIdOfTheSameAdministrationMatches()

	/**
	 * When every candidate number is taken the draft is refused.
	 *
	 * @return void
	 */
	public function testWhenEveryCandidateNumberIsTakenTheDraftIsRefused(): void {
		$this->suffixes = array_fill(0, 5, 'a1b2c3d4');
		$service = $this->service([['id' => 'inv-1', 'administrationId' => 'adm-1', 'invoiceNumber' => 'DRAFT-20261021-a1b2c3d4']]);

		$this->expectException(QuickDraftRefusedException::class);
		$this->expectExceptionMessage('No free draft number was found. Try again.');
		$service->draft(administrationId: 'adm-1', request: self::request());
	}//end testWhenEveryCandidateNumberIsTakenTheDraftIsRefused()

	/**
	 * Terms without a number of days fall back to the default payment term, and a line
	 * without any revenue account books none.
	 *
	 * @return void
	 */
	public function testTermsWithoutDaysFallBackToTheDefaultTermAndNoAccountBooksNone(): void {
		$invoice = $this->service([], [], ['paymentTerms' => 'on receipt'])->draft(
			administrationId: 'adm-1',
			request: self::request(['glAccount' => '', 'lines' => [['description' => 'Advies', 'quantity' => 1, 'unitPrice' => 10, 'vatRate' => 21]]])
		);

		$this->assertSame('2026-11-20', $invoice['dueDate']);
		$this->assertNull($invoice['invoiceLines'][0]['glAccount']);

		$this->defaultTerm = '14';
		$configured = $this->service([], [], ['paymentTerms' => 'on receipt'])->draft(
			administrationId: 'adm-1',
			request: self::request(['glAccount' => '', 'lines' => [['description' => 'Advies', 'quantity' => 1, 'unitPrice' => 10, 'vatRate' => 21]]])
		);
		$this->assertSame('2026-11-04', $configured['dueDate']);
	}//end testTermsWithoutDaysFallBackToTheDefaultTermAndNoAccountBooksNone()

	/**
	 * No customer, or a customer that cannot be read, is refused.
	 *
	 * @return void
	 */
	public function testAMissingOrUnreadableCustomerIsRefused(): void {
		foreach ([['', []], ['cust-a', ['CustomerMaster']]] as [$customerId, $refused]) {
			$service = $this->service();
			$this->store->refusedSchemas = $refused;
			try {
				$service->draft(administrationId: 'adm-1', request: self::request(['customerId' => $customerId]));
				$this->fail('A draft without a readable customer was saved.');
			} catch (QuickDraftRefusedException $e) {
				$this->assertSame('This customer is not part of your administration.', $e->getMessage());
			}
		}
	}//end testAMissingOrUnreadableCustomerIsRefused()

	/**
	 * An administration that cannot be read still lets the draft save,
	 * without the seller's details.
	 *
	 * @return void
	 */
	public function testAnUnreadableAdministrationStillSavesTheDraft(): void {
		$service = $this->service();
		$this->store->refusedSchemas = ['Administration'];

		$invoice = $service->draft(administrationId: 'adm-1', request: self::request());

		$this->assertSame('draft', $invoice['lifecycleState']);
		$this->assertCount(1, $this->store->saved);
		$this->assertNull($invoice['sellerName'] ?? null, 'no seller name without a readable administration');
		$this->assertNull($invoice['sellerVatId'] ?? null);
	}//end testAnUnreadableAdministrationStillSavesTheDraft()
}//end class

/**
 * In-memory store that refuses to scope to the listed schemas.
 */
class SchemaRefusingStore extends InMemoryObjectServiceStub {

	/**
	 * Schemas whose scoping throws.
	 *
	 * @var array<int, string>
	 */
	public array $refusedSchemas = [];

	/**
	 * Scope to a schema, or refuse.
	 *
	 * @param string|int $schema The schema.
	 *
	 * @return static
	 *
	 * @throws \RuntimeException For a refused schema.
	 */
	public function setSchema(string|int $schema): static {
		if (in_array((string)$schema, $this->refusedSchemas, true) === true) {
			throw new \RuntimeException('schema unavailable');
		}

		return parent::setSchema($schema);
	}//end setSchema()
}//end class
