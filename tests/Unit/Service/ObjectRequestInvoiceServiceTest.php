<?php

/**
 * Tests for ObjectRequestInvoiceService through the payment-request leaf.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Integration\PaymentRequestLeafProvider;
use OCA\Shillinq\Service\ContributionDebtorResolver;
use OCA\Shillinq\Service\FeeScheduleService;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Service\ObjectRequestInvoiceService;
use OCA\Shillinq\Service\PaymentActionAppGrant;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Service\PaymentSettlementService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * An invoice asked for at create stands behind the request (REQ-ORS-006).
 */
final class ObjectRequestInvoiceServiceTest extends TestCase {

	/**
	 * A customer uuid as OpenRegister answers one.
	 *
	 * @var string
	 */
	private const UUID = '5b0e6f8c-2d4a-4c1e-9a7b-3f2d1c0e9b8a';

	/**
	 * The store the leaf and the invoice service write to.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * The leaf with the real invoice service and debtor resolver over one store.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $data Schema => rows.
	 * @param array<string, float> $vatRates Request type => VAT rate.
	 *
	 * @return PaymentRequestLeafProvider The provider.
	 */
	private function leaf(array $data = [], array $vatRates = []): PaymentRequestLeafProvider {
		$this->store = new InMemoryObjectServiceStub(data: $data);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($vatRates): string {
				if ($key === ObjectRequestInvoiceService::VAT_CONFIG_KEY && $vatRates !== []) {
					return json_encode($vatRates, JSON_THROW_ON_ERROR);
				}

				return ($key === 'register' ? 'shillinq' : $default);
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$invoices = new ObjectRequestInvoiceService(
			objectService: $this->store,
			debtors: new ContributionDebtorResolver(
				objectService: $this->store,
				dispatcher: $this->createMock(IEventDispatcher::class),
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
			),
			appConfig: $appConfig,
		);

		return new PaymentRequestLeafProvider(
			objectService: $this->store,
			validator: new ObjectPaymentRequestValidator(),
			appConfig: $appConfig,
			authorizer: new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups),
			feeSchedules: new FeeScheduleService(
				objectService: $this->store,
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
			),
			settlements: new PaymentSettlementService(),
			appGrant: new PaymentActionAppGrant(appConfig: $appConfig, appManager: $this->createMock(IAppManager::class)),
			invoices: $invoices,
		);
	}//end leaf()

	/**
	 * Sanne's registration fee, as larpinq sends it.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed> The leaf payload.
	 */
	private function payload(array $overrides = []): array {
		return array_merge(
			[
				'requestType' => 'event-fee',
				'amount' => 85.0,
				'subjectType' => 'registration',
				'description' => 'Winter Camp 2026',
				'paymentReference' => 'WC26-0042',
				'invoiceRequested' => true,
				'administrationId' => 'adm-larp-1',
				'debtor' => ['name' => 'Sanne de Boer', 'email' => 'sanne@example.nl'],
			],
			$overrides
		);
	}//end payload()

	/**
	 * The saves the store recorded for one schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<int, array<string, mixed>> The saved objects.
	 */
	private function savedIn(string $schema): array {
		return array_values(
			array_map(
				static fn (array $save): array => $save['object'],
				array_filter($this->store->saved, static fn (array $save): bool => $save['schema'] === $schema)
			)
		);
	}//end savedIn()

	/**
	 * A player who asked for an invoice gets one issued invoice for 85.00,
	 * billed to her customer, and the request names it (REQ-ORS-006).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-006)
	 */
	public function testInvoiceStandsBehindTheRequest(): void {
		$created = $this->leaf()->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $this->payload());

		$customers = $this->savedIn(schema: 'CustomerMaster');
		self::assertCount(1, $customers);
		self::assertSame('sanne@example.nl', $customers[0]['email']);

		$invoices = $this->savedIn(schema: 'ARInvoice');
		self::assertCount(1, $invoices);
		self::assertSame('issued', $invoices[0]['lifecycleState']);
		self::assertSame(85.0, $invoices[0]['grossAmount']);
		self::assertSame($customers[0]['id'], $invoices[0]['customerId']);
		self::assertSame('Winter Camp 2026', $invoices[0]['invoiceLines'][0]['itemName']);

		self::assertSame($created['linkedObjects'], $invoices[0]['linkedObjects'], 'the invoice is about what the request is about (REQ-FDO-001)');
		self::assertSame($invoices[0]['id'], $created['invoiceReference']);
		self::assertSame('adm-larp-1', $created['administrationId']);

		// The in-memory store numbers its objects (`obj-1`); OpenRegister
		// answers a uuid, which is what `customerId` declares.
		$invoice = array_merge($invoices[0], ['customerId' => self::UUID]);
		foreach (['CustomerMaster' => $customers[0], 'ARInvoice' => $invoice, 'PaymentRequest' => $created] as $schema => $object) {
			self::assertSame([], RegisterSchema::errors(slug: $schema, object: $object), $schema . ' payload refused by the merged register');
		}
	}//end testInvoiceStandsBehindTheRequest()

	/**
	 * A known customer is billed as named; no second customer is made.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-006)
	 */
	public function testANamedCustomerIsBilledAsIs(): void {
		$seed = ['CustomerMaster' => [['id' => 'cm-7', 'customerId' => 'G-7', 'email' => 'sanne@example.nl', 'administrationId' => 'adm-larp-1']]];
		$created = $this->leaf(data: $seed)->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $this->payload(['debtor' => ['customerMasterId' => 'cm-7']]));

		self::assertSame([], $this->savedIn(schema: 'CustomerMaster'));
		self::assertSame('cm-7', $this->savedIn(schema: 'ARInvoice')[0]['customerId']);
		self::assertNotSame('', (string)$created['invoiceReference']);
	}//end testANamedCustomerIsBilledAsIs()

	/**
	 * A VAT rate mapped to the type splits the gross the payer was asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-006)
	 */
	public function testAMappedVatRateSplitsTheGross(): void {
		$this->leaf(vatRates: ['event-fee' => 21])->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $this->payload());

		$invoice = $this->savedIn(schema: 'ARInvoice')[0];
		self::assertSame(85.0, $invoice['grossAmount']);
		self::assertSame(70.25, $invoice['netAmount']);
		self::assertSame(14.75, $invoice['vatAmount']);
		self::assertSame('S', $invoice['invoiceLines'][0]['vatCategory']);
		self::assertSame([], RegisterSchema::errors(slug: 'ARInvoice', object: array_merge($invoice, ['customerId' => self::UUID])));
	}//end testAMappedVatRateSplitsTheGross()

	/**
	 * Without the flag no invoice is issued and the request carries none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-006)
	 */
	public function testNoFlagNoInvoice(): void {
		$created = $this->leaf()->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $this->payload(['invoiceRequested' => false]));

		self::assertSame([], $this->savedIn(schema: 'ARInvoice'));
		self::assertArrayNotHasKey('invoiceReference', $created);
	}//end testNoFlagNoInvoice()

	/**
	 * An invoice without an administration is refused and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-006)
	 */
	public function testAnInvoiceWithoutAnAdministrationWritesNothing(): void {
		$leaf = $this->leaf();
		try {
			$leaf->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $this->payload(['administrationId' => '']));
			self::fail('An invoice without an administration was issued');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('administrationId', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testAnInvoiceWithoutAnAdministrationWritesNothing()

	/**
	 * The invoice service on its own over the in-memory store.
	 *
	 * @param array<string, string>          $settings App config values by key.
	 * @param InMemoryObjectServiceStub|null $store    The store; a fresh one when null.
	 *
	 * @return ObjectRequestInvoiceService
	 */
	private function invoices(array $settings = [], ?InMemoryObjectServiceStub $store = null): ObjectRequestInvoiceService {
		$this->store = ($store ?? new InMemoryObjectServiceStub(data: []));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($settings[$key] ?? $default)
		);

		return new ObjectRequestInvoiceService(
			objectService: $this->store,
			debtors: new ContributionDebtorResolver(
				objectService: $this->store,
				dispatcher: $this->createMock(IEventDispatcher::class),
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
			),
			appConfig: $appConfig,
		);
	}//end invoices()

	/**
	 * issue() refuses a malformed administration id and a missing debtor before writing anything.
	 *
	 * @return void
	 */
	public function testIssueRefusesABadAdministrationOrDebtor(): void {
		$service = $this->invoices();
		$cases = [
			'An invoice on request needs the administrationId of the administration that bills it.' => [$this->payload(), 'adm 1/../x'],
			'An invoice on request needs a debtor: a customerMasterId, or a name and an email.' => [$this->payload(['debtor' => []]), 'adm-larp-1'],
			'An invoice on request needs an amount above zero.' => [$this->payload(['amount' => 0.004]), 'adm-larp-1'],
		];
		foreach ($cases as $message => [$request, $administrationId]) {
			try {
				$service->issue($request, $administrationId, '2026-12-01');
				self::fail('accepted: ' . $message);
			} catch (InvalidArgumentException $e) {
				self::assertSame($message, $e->getMessage());
			}
		}

		self::assertSame([], $this->store->saved);
	}//end testIssueRefusesABadAdministrationOrDebtor()

	/**
	 * An empty register setting writes to the shillinq register, and a save
	 * OpenRegister answers without an id is refused.
	 *
	 * @return void
	 */
	public function testIssueWithAnIdlessSaveIsRefused(): void {
		$store = new class([]) extends InMemoryObjectServiceStub {
			/**
			 * Registers the invoice save named.
			 *
			 * @var array<int, string|null>
			 */
			public array $invoiceRegisters = [];

			/**
			 * Answer an ARInvoice save without an id.
			 *
			 * @param array $object        The object.
			 * @param mixed $options       Save options.
			 * @param bool  $_rbac         RBAC.
			 * @param bool  $_multitenancy Multitenancy.
			 *
			 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions|\OCA\OpenRegister\Contract\ObjectSaveOptions $options = new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): \OCA\OpenRegister\Contract\ObjectEntityInterface {
				if ($options->target->schema === 'ARInvoice') {
					$this->invoiceRegisters[] = $options->target->register;
					return new \OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub(payload: []);
				}

				return parent::saveObject($object, $options, $_rbac, $_multitenancy);
			}
		};
		$service = $this->invoices(settings: ['register' => ''], store: $store);

		try {
			$service->issue($this->payload(), 'adm-larp-1', '2026-12-01');
			self::fail('an id-less invoice was accepted');
		} catch (\RuntimeException $e) {
			self::assertSame('The invoice was saved but OpenRegister answered without an id.', $e->getMessage());
		}

		self::assertSame(['shillinq'], $store->invoiceRegisters);
	}//end testIssueWithAnIdlessSaveIsRefused()

	/**
	 * buildInvoice() falls back to the request type for an empty description,
	 * keeps a future due date, and ignores VAT rates that are not JSON numbers.
	 *
	 * @return void
	 */
	public function testBuildInvoiceFallbacks(): void {
		foreach (['not json', json_encode(['event-fee' => 'high'])] as $rates) {
			$invoice = $this->invoices(settings: [ObjectRequestInvoiceService::VAT_CONFIG_KEY => $rates])->buildInvoice(
				request: ['requestType' => 'event-fee', 'amount' => 50, 'description' => '  ', 'dueAt' => '2026-12-31T23:59:00Z'],
				customerMasterId: 'cm-1',
				administrationId: 'adm-1',
				today: '2026-12-01'
			);

			self::assertSame('event-fee', $invoice['invoiceLines'][0]['itemName'], $rates);
			self::assertSame('2026-12-31', $invoice['dueDate'], $rates);
			self::assertSame(0.0, $invoice['vatAmount'], $rates);
			self::assertSame('E', $invoice['invoiceLines'][0]['vatCategory'], $rates);
			self::assertArrayNotHasKey('invoiceNote', $invoice);
		}

		$past = $this->invoices()->buildInvoice(
			request: ['amount' => 50, 'dueAt' => '2026-11-01'],
			customerMasterId: 'cm-1',
			administrationId: 'adm-1',
			today: '2026-12-01'
		);
		self::assertSame('2026-12-31', $past['dueDate']);
		self::assertSame('Payment request', $past['invoiceLines'][0]['itemName']);
	}//end testBuildInvoiceFallbacks()

	/**
	 * An invoice built for a request about two cases carries both references, in the order given.
	 *
	 * @spec openspec/specs/financial-documents-on-any-object/spec.md
	 *
	 * @return void
	 */
	public function testAnInvoiceNamesBothCasesOfItsRequest(): void {
		$cases = [
			['register' => 'dossiq', 'schema' => 'case', 'id' => 'c-1'],
			['register' => 'dossiq', 'schema' => 'case', 'id' => 'c-2'],
		];

		$invoice = $this->invoices()->buildInvoice(
			request: ['amount' => 50, 'linkedObjects' => $cases],
			customerMasterId: 'cm-1',
			administrationId: 'adm-1',
			today: '2026-12-01'
		);

		self::assertSame(expected: $cases, actual: $invoice['linkedObjects']);
	}//end testAnInvoiceNamesBothCasesOfItsRequest()
}//end class
