<?php

/**
 * Unit tests for PortalPaymentSessionService (portal-payment-initiation).
 *
 * Pins the fail-closed ownership chain end-to-end with a MOCKED
 * PaymentProviderInterface (no test ever contacts a real PSP): the
 * customerMasterId claim resolution against portaliq's own portalAccount
 * register, the uniform not-authorised result for a foreign/non-payable/
 * non-existent/malformed target (no existence oracle), the client-supplied
 * amount being ignored (charged = server invoice amount), idempotent
 * PaymentRequest reuse, and honest degradation when the bound provider is
 * dormant.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Payment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003, REQ-SPPI-004)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Payment;

use OCA\Shillinq\Service\Payment\PaymentProviderInterface;
use OCA\Shillinq\Service\Payment\PaymentSessionRequest;
use OCA\Shillinq\Service\Payment\PaymentSessionResult;
use OCA\Shillinq\Service\Payment\PortalPaymentSessionService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use JsonSerializable;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * A stored row as OpenRegister's ObjectEntity hands it out: the payload
 * without the uuid in getObject(), the uuid in jsonSerialize().
 */
final class PortalPaymentEntityRow implements JsonSerializable {
	/**
	 * @param array<string, mixed> $row The stored row, with its id.
	 */
	public function __construct(private array $row) {
	}//end __construct()

	/**
	 * The payload, without the uuid.
	 *
	 * @return array<string, mixed>
	 */
	public function getObject(): array {
		return array_diff_key($this->row, ['id' => true]);
	}//end getObject()

	/**
	 * The serialised object, with its uuid.
	 *
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array {
		return $this->row;
	}//end jsonSerialize()
}//end class

/**
 * Duck-typed ObjectService stub keyed by register + schema. Parameter names
 * MUST mirror OpenRegister's ObjectService (the service calls with named
 * arguments: `config:`, `_rbac:`, `_multitenancy:`, `object:`, `register:`,
 * `schema:`, `uuid:`).
 *
 * @SuppressWarnings(PHPMD.CamelCaseParameterName) -- _rbac/_multitenancy mirror OR's API.
 */
final class PortalPaymentObjectServiceStub {
	/**
	 * Currently selected register.
	 *
	 * @var string
	 */
	private string $register = '';

	/**
	 * Currently selected schema.
	 *
	 * @var string
	 */
	private string $schema = '';

	/**
	 * Rows by register => schema.
	 *
	 * @var array<string, array<string, array<int, array<string, mixed>>>>
	 */
	public array $data = [];

	/**
	 * Every saveObject() call, in order.
	 *
	 * @var array<int, array{register: mixed, schema: mixed, object: array<string, mixed>, uuid: string|null}>
	 */
	public array $saved = [];

	/**
	 * Make findAll() throw, simulating an OpenRegister/infra failure.
	 *
	 * @var bool
	 */
	public bool $throwOnFindAll = false;

	/**
	 * When > 0, findAll() throws starting from this call number (1-based) —
	 * lets a test succeed on the claim-resolution read and fail on a LATER
	 * read in the same chain.
	 *
	 * @var int
	 */
	public int $throwOnFindAllFromCall = 0;

	/**
	 * Running count of findAll() invocations.
	 *
	 * @var int
	 */
	public int $findAllCalls = 0;

	/**
	 * Answer findAll() as OpenRegister does: one entity per row (payload in
	 * getObject() without the uuid, the uuid in jsonSerialize()).
	 *
	 * @var bool
	 */
	public bool $entityRows = false;

	/**
	 * Make find() throw an infrastructure error (not a miss).
	 *
	 * @var bool
	 */
	public bool $throwOnFind = false;

	/**
	 * Make saveObject() throw.
	 *
	 * @var bool
	 */
	public bool $throwOnSaveObject = false;

	public function setRegister(string $register): static {
		$this->register = $register;
		return $this;
	}//end setRegister()

	public function setSchema(string $schema): static {
		$this->schema = $schema;
		return $this;
	}//end setSchema()

	/**
	 * @param array<string, mixed> $config Query params (filters/limit).
	 * @param bool $_rbac Unused (mirrors OR's API).
	 * @param bool $_multitenancy Unused (mirrors OR's API).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$this->findAllCalls++;

		if ($this->throwOnFindAll === true) {
			throw new RuntimeException('OpenRegister unavailable');
		}

		if ($this->throwOnFindAllFromCall > 0 && $this->findAllCalls >= $this->throwOnFindAllFromCall) {
			throw new RuntimeException('OpenRegister read failed mid-chain');
		}

		$filters = ($config['filters'] ?? []);

		// OpenRegister's `filters` address JSON properties, and `id` is the
		// entity's own column: a filter on it matches nothing, for every value.
		// The stub mirrors that, or a lookup by `id` certifies itself here and
		// finds nothing live.
		if (array_key_exists('id', $filters) === true) {
			return [];
		}

		$rows = ($this->data[$this->register][$this->schema] ?? []);

		$matches = array_values(
			array_filter(
				$rows,
				static function (array $row) use ($filters): bool {
					foreach ($filters as $key => $value) {
						if (($row[$key] ?? null) !== $value) {
							return false;
						}
					}

					return true;
				}
			)
		);
		if ($this->entityRows === false) {
			return $matches;
		}

		return array_map(static fn (array $row): PortalPaymentEntityRow => new PortalPaymentEntityRow(row: $row), $matches);
	}//end findAll()

	/**
	 * OpenRegister's single-object lookup: by uuid, throwing on a miss.
	 *
	 * @param int|string $id The uuid.
	 * @param array|null $_extend Unused.
	 * @param bool $files Unused.
	 * @param mixed $register The register.
	 * @param mixed $schema The schema.
	 * @param bool $_rbac Unused.
	 * @param bool $_multitenancy Unused.
	 *
	 * @return array<string, mixed>
	 */
	public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
		$_extend = $options?->extend ?? [];
		$files = $options?->files ?? false;
		$register = $options?->register;
		$schema = $options?->schema;
		if ($this->throwOnFind === true) {
			throw new RuntimeException('OpenRegister read failed');
		}

		foreach (($this->data[(string)($register ?? $this->register)][(string)($schema ?? $this->schema)] ?? []) as $row) {
			if (($row['id'] ?? null) === (string)$id) {
				return $row;
			}
		}

		throw new \OCP\AppFramework\Db\DoesNotExistException('not found');
	}//end find()

	/**
	 * @param array|object $object The object data.
	 * @param array|null $extend Unused.
	 * @param mixed $register Register slug.
	 * @param mixed $schema Schema slug.
	 * @param string|null $uuid The uuid to update.
	 * @param bool $_rbac Unused.
	 * @param bool $_multitenancy Unused.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(
		array|object $object,
		ObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): array {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		if ($this->throwOnSaveObject === true) {
			throw new RuntimeException('OpenRegister write failed');
		}

		$arr = (array)$object;
		$this->saved[] = ['register' => $register, 'schema' => $schema, 'object' => $arr, 'uuid' => $uuid];

		$result = $arr;
		$result['id'] = ($uuid ?? ('generated-' . count($this->saved)));

		return $result;
	}//end saveObject()
}//end class

/**
 * Tests for PortalPaymentSessionService.
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003, REQ-SPPI-004)
 */
final class PortalPaymentSessionServiceTest extends TestCase {
	private const SUBJECT_REF = '10000000-0000-0000-0000-000000000001';
	private const CUSTOMER_MASTER_ID = '20000000-0000-0000-0000-000000000002';
	private const OTHER_CUSTOMER_ID = '20000000-0000-0000-0000-00000000dead';
	private const INVOICE_ID = '30000000-0000-0000-0000-000000000003';

	/**
	 * The ObjectService stub.
	 *
	 * @var PortalPaymentObjectServiceStub
	 */
	private PortalPaymentObjectServiceStub $objectService;

	/**
	 * Mocked container resolving the stub.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mocked payment provider — no test ever contacts a real PSP.
	 *
	 * @var PaymentProviderInterface&MockObject
	 */
	private PaymentProviderInterface&MockObject $provider;

	protected function setUp(): void {
		parent::setUp();

		$this->objectService = new PortalPaymentObjectServiceStub();
		$this->objectService->data['portaliq']['portalAccount'] = [
			[
				'subjectRef' => self::SUBJECT_REF,
				'audience' => 'customer',
				'claims' => ['shillinq' => ['customerMasterId' => self::CUSTOMER_MASTER_ID]],
			],
		];
		$this->objectService->data['shillinq']['ARInvoice'] = [
			[
				'id' => self::INVOICE_ID,
				'customerId' => self::CUSTOMER_MASTER_ID,
				'state' => 'issued',
				'totalAmount' => 125.5,
				'currency' => 'EUR',
				'invoiceNumber' => 'INV-2026-0001',
				'administrationId' => 'adm-1',
			],
		];
		$this->objectService->data['shillinq']['PaymentRequest'] = [];

		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')
			->with('OCA\\OpenRegister\\Service\\ObjectService')
			->willReturn($this->objectService);

		$this->provider = $this->createMock(PaymentProviderInterface::class);
	}//end setUp()

	/**
	 * @param array<string, mixed> $overrides Claim overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function claims(array $overrides = []): array {
		return array_merge(
			[
				'sub' => self::SUBJECT_REF,
				'audience' => 'customer',
				'organisation' => '40000000-0000-0000-0000-000000000004',
				'trust' => 'low',
			],
			$overrides
		);
	}//end claims()

	/**
	 * @param string $redirectUrl The configured payer return URL, empty for none.
	 *
	 * @return PortalPaymentSessionService
	 */
	private function makeService(string $redirectUrl = ''): PortalPaymentSessionService {
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturn('https://instance.example/webhook');
		$urlGenerator->method('getAbsoluteURL')->willReturn('https://instance.example/');

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'portal_payment_redirect_url' ? $redirectUrl : $default)
		);

		return new PortalPaymentSessionService(
			container: $this->container,
			provider: $this->provider,
			urlGenerator: $urlGenerator,
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end makeService()

	/**
	 * Happy path: a live provider mints a checkout URL for the subject's own
	 * open invoice; the amount charged is the SERVER invoice amount
	 * (REQ-SPPI-004), and the paymentIntentId is persisted.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-customer-pays-an-invoice-addressed-by-its-uuid
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-verified-owning-subject-receives-a-checkout-url
	 */
	public function testHappyPathReturnsCheckoutUrl(): void {
		$this->provider->expects($this->once())
			->method('createSession')
			->with(
				$this->callback(
					static function (PaymentSessionRequest $request): bool {
						return $request->amount === 125.5
							&& $request->currency === 'EUR'
							&& $request->method === 'ideal';
					}
				)
			)
			->willReturn(
				new PaymentSessionResult(
					dormant: false,
					checkoutUrl: 'https://mollie.example/checkout/tr_1',
					paymentIntentId: 'tr_1',
				)
			);

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('ok', $result->status);
		self::assertSame('https://mollie.example/checkout/tr_1', $result->checkoutUrl);

		$paymentRequestSaves = array_values(array_filter($this->objectService->saved, static fn (array $s): bool => $s['schema'] === 'PaymentRequest'));
		self::assertNotEmpty($paymentRequestSaves);
		$last = end($paymentRequestSaves);
		self::assertSame('tr_1', $last['object']['paymentIntentId']);
	}//end testHappyPathReturnsCheckoutUrl()

	/**
	 * A configured payer return URL is sent to the PSP instead of the instance root.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-an-operator-points-the-checkout-back-at-the-portal
	 */
	public function testAConfiguredReturnUrlIsSentToThePsp(): void {
		$captured = null;
		$this->provider->method('createSession')
			->willReturnCallback(
				function (PaymentSessionRequest $request) use (&$captured): PaymentSessionResult {
					$captured = $request;
					return new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/x', paymentIntentId: 'tr_9');
				}
			);

		$this->makeService(redirectUrl: 'https://portal.example/betaald')->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertNotNull($captured);
		self::assertSame('https://portal.example/betaald', $captured->redirectUrl);
	}//end testAConfiguredReturnUrlIsSentToThePsp()

	/**
	 * A client-supplied amount is ignored entirely — the charged amount is
	 * ALWAYS the server invoice amount (REQ-SPPI-004). The service has no
	 * amount input from the request at all; this pins that guarantee at the
	 * type level (PaymentSessionRequest can only be built from server data).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-client-supplied-amount-is-ignored
	 */
	public function testChargedAmountIsAlwaysServerInvoiceAmount(): void {
		$captured = null;
		$this->provider->method('createSession')
			->willReturnCallback(
				function (PaymentSessionRequest $request) use (&$captured): PaymentSessionResult {
					$captured = $request;
					return new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/x', paymentIntentId: 'tr_2');
				}
			);

		$this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertNotNull($captured);
		self::assertSame(125.5, $captured->amount, 'the invoice outstanding amount, never a client-supplied one');

		$requests = array_values(array_filter($this->objectService->saved, static fn (array $s): bool => $s['schema'] === 'PaymentRequest'));
		self::assertNotEmpty(actual: $requests);
		foreach ($requests as $saved) {
			self::assertEquals(expected: 125.5, actual: $saved['object']['amount'], message: 'the stored PaymentRequest carries the server invoice amount');
		}
	}//end testChargedAmountIsAlwaysServerInvoiceAmount()

	/**
	 * A repeat pay on an invoice with a still-pending PaymentRequest reuses
	 * it rather than minting a duplicate (REQ-SPPI-002 idempotent initiation).
	 *
	 * @return void
	 */
	public function testReusesExistingPendingPaymentRequest(): void {
		$this->objectService->data['shillinq']['PaymentRequest'] = [
			[
				'id' => 'existing-pr-1',
				'invoiceReference' => self::INVOICE_ID,
				'amount' => 125.5,
				'currency' => 'EUR',
				'paymentGateway' => 'mollie',
				'state' => 'pending',
			],
		];

		$this->provider->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/x', paymentIntentId: 'tr_3')
		);

		$this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		// Only ONE PaymentRequest save happened — the paymentIntentId update
		// on the REUSED row, never a second minted request.
		$paymentRequestSaves = array_values(array_filter($this->objectService->saved, static fn (array $s): bool => $s['schema'] === 'PaymentRequest'));
		self::assertCount(1, $paymentRequestSaves);
		self::assertSame('existing-pr-1', $paymentRequestSaves[0]['uuid']);
	}//end testReusesExistingPendingPaymentRequest()

	/**
	 * A debtor cannot pay an invoice belonging to a DIFFERENT CustomerMaster —
	 * uniform forbidden, PSP never called (REQ-SPPI-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-debtor-cannot-pay-an-invoice-they-do-not-own
	 */
	public function testForeignInvoiceIsForbiddenAndPspNeverCalled(): void {
		$this->objectService->data['shillinq']['ARInvoice'][0]['customerId'] = self::OTHER_CUSTOMER_ID;
		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('forbidden', $result->status);
		self::assertEmpty(array_filter($this->objectService->saved, static fn (array $s): bool => $s['schema'] === 'PaymentRequest'));
	}//end testForeignInvoiceIsForbiddenAndPspNeverCalled()

	/**
	 * A settled/non-payable invoice yields the SAME forbidden result as a
	 * foreign one — no existence oracle (REQ-SPPI-003).
	 *
	 * @return void
	 */
	public function testNonPayableInvoiceIsForbidden(): void {
		$this->objectService->data['shillinq']['ARInvoice'][0]['state'] = 'paid';
		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('forbidden', $result->status);
	}//end testNonPayableInvoiceIsForbidden()

	/**
	 * A non-existent invoice id yields the SAME forbidden result (REQ-SPPI-003).
	 *
	 * @return void
	 */
	public function testNonExistentInvoiceIsForbidden(): void {
		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: 'ffffffff-ffff-ffff-ffff-ffffffffffff');

		self::assertSame('forbidden', $result->status);
	}//end testNonExistentInvoiceIsForbidden()

	/**
	 * A URL/path-shaped target is rejected before ANY OpenRegister read
	 * (SSRF hardening, REQ-SPPI-003) — the container is never even touched.
	 *
	 * @return void
	 */
	public function testUrlShapedTargetIsRejectedBeforeAnyLookup(): void {
		$this->container->expects($this->never())->method('get');
		$this->provider->expects($this->never())->method('createSession');

		foreach (['https://evil.example/x', '/etc/passwd', '../../secret', ''] as $badTarget) {
			$result = $this->makeService()->initiate(claims: $this->claims(), target: $badTarget);
			self::assertSame('forbidden', $result->status, $badTarget);
		}
	}//end testUrlShapedTargetIsRejectedBeforeAnyLookup()

	/**
	 * A non-customer audience is refused before any lookup.
	 *
	 * @return void
	 */
	public function testNonCustomerAudienceIsForbidden(): void {
		$this->container->expects($this->never())->method('get');

		$result = $this->makeService()->initiate(claims: $this->claims(['audience' => 'supplier']), target: self::INVOICE_ID);

		self::assertSame('forbidden', $result->status);
	}//end testNonCustomerAudienceIsForbidden()

	/**
	 * No portalAccount row (or no resolvable customerMasterId claim) fails
	 * closed — the receiver cannot derive ownership (design.md Open Q1).
	 *
	 * @return void
	 */
	public function testUnresolvableCustomerMasterIdIsForbidden(): void {
		$this->objectService->data['portaliq']['portalAccount'] = [];
		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('forbidden', $result->status);
	}//end testUnresolvableCustomerMasterIdIsForbidden()

	/**
	 * The bound provider is dormant — no checkout URL is fabricated; the
	 * endpoint degrades honestly (REQ-SPPI-001).
	 *
	 * @return void
	 */
	public function testDormantProviderYieldsDeferred(): void {
		$this->provider->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: true, checkoutUrl: '', paymentIntentId: 'tr_log_deferred')
		);

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('deferred', $result->status);
		self::assertNull($result->checkoutUrl);
	}//end testDormantProviderYieldsDeferred()

	/**
	 * OpenRegister being entirely unavailable (container throws) is a
	 * downstream error, distinct from the uniform forbidden result.
	 *
	 * @return void
	 */
	public function testObjectServiceUnavailableIsDownstreamError(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not installed'));

		$service = new PortalPaymentSessionService(
			container: $container,
			provider: $this->provider,
			urlGenerator: $this->createMock(IURLGenerator::class),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$result = $service->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('downstream_error', $result->status);
	}//end testObjectServiceUnavailableIsDownstreamError()

	/**
	 * An OpenRegister read failure mid-chain (ARInvoice lookup throws) is a
	 * downstream error — the PSP is never called.
	 *
	 * @return void
	 */
	public function testInvoiceLookupFailureIsDownstreamError(): void {
		// The claim resolution (findAll) succeeds; the ARInvoice read by uuid
		// (find) fails with an infrastructure error, not a miss.
		$this->objectService->throwOnFind = true;

		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('downstream_error', $result->status);
	}//end testInvoiceLookupFailureIsDownstreamError()

	/**
	 * An invoice addressed by its slug (not its uuid) still resolves through
	 * the slug property, owned and payable (REQ-SPPI-009).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-customer-pays-an-invoice-addressed-by-its-slug
	 */
	public function testAnInvoiceAddressedBySlugResolves(): void {
		$this->objectService->data['shillinq']['ARInvoice'][0]['slug'] = 'inv-2026-0001';
		$this->provider->expects($this->once())->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_s', paymentIntentId: 'tr_s')
		);

		$result = $this->makeService()->initiate(claims: $this->claims(), target: 'inv-2026-0001');

		self::assertSame('ok', $result->status);
	}//end testAnInvoiceAddressedBySlugResolves()

	/**
	 * A PSP call failure is a downstream error, never leaked to the caller.
	 *
	 * @return void
	 */
	public function testProviderFailureIsDownstreamError(): void {
		$this->provider->method('createSession')->willThrowException(new RuntimeException('mollie unreachable'));

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('downstream_error', $result->status);
	}//end testProviderFailureIsDownstreamError()

	/**
	 * An invoice whose amount cannot be read opens NO checkout. The cast used to
	 * make it 0.00 and the citizen was sent to a payment page for nothing, which
	 * they then believe they have paid (REQ-SPPI-004).
	 *
	 * @return void
	 */
	public function testAnInvoiceWithAnUnreadableAmountNeverReachesThePsp(): void {
		unset($this->objectService->data['shillinq']['ARInvoice'][0]['totalAmount']);

		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('downstream_error', $result->status);
	}//end testAnInvoiceWithAnUnreadableAmountNeverReachesThePsp()

	/**
	 * Nor does one that is payable for zero. A checkout for 0.00 is a page that
	 * cannot be paid, and the invoice needs a person, not a provider.
	 *
	 * @return void
	 */
	public function testAnInvoiceOfZeroNeverReachesThePsp(): void {
		$this->objectService->data['shillinq']['ARInvoice'][0]['totalAmount'] = 0.0;

		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		self::assertSame('downstream_error', $result->status);
	}//end testAnInvoiceOfZeroNeverReachesThePsp()

	/**
	 * No PaymentRequest is written either. A pending request for 0.00 would be
	 * reused by the next attempt, so the refusal has to leave nothing behind.
	 *
	 * @return void
	 */
	public function testAnUnreadableAmountWritesNoPaymentRequest(): void {
		unset($this->objectService->data['shillinq']['ARInvoice'][0]['totalAmount']);

		$this->makeService()->initiate(claims: $this->claims(), target: self::INVOICE_ID);

		// The stub records every write, so this reads the writes that HAPPENED
		// rather than the seed data, which the stub never mutates.
		self::assertEmpty(
			array_filter(
				$this->objectService->saved,
				static fn (array $write): bool => $write['schema'] === 'PaymentRequest'
			)
		);
	}//end testAnUnreadableAmountWritesNoPaymentRequest()

	/**
	 * Seed a parent's portal account and an issued school contribution invoice
	 * that carries only the fields ARInvoice declares.
	 *
	 * @return void
	 */
	private function seedParentContribution(): void {
		$this->objectService->data['portaliq']['portalAccount'] = [
			[
				'subjectRef' => self::SUBJECT_REF,
				'audience' => 'parent',
				'claims' => ['shillinq' => ['customerMasterId' => self::CUSTOMER_MASTER_ID]],
			],
		];
		$this->objectService->data['shillinq']['ARInvoice'] = [
			[
				'id' => self::INVOICE_ID,
				'customerId' => self::CUSTOMER_MASTER_ID,
				'lifecycleState' => 'issued',
				'grossAmount' => 35.0,
				'currency' => 'EUR',
				'invoiceNumber' => 'CTB-2026-1A2B3C4D-0001',
				'administrationId' => 'adm-school-1',
				'contribution' => [
					'kind' => 'school-trip',
					'voluntary' => true,
					'chargeable' => ['app' => 'learniq', 'type' => 'fee-item', 'register' => 'learniq', 'schema' => 'FeeItem', 'id' => 'fee-9'],
					'beneficiary' => ['type' => 'learner', 'id' => 'child-a'],
					'raiseBatchId' => 'ctb-20261001-1a2b3c4d',
				],
			],
		];
	}//end seedParentContribution()

	/**
	 * A parent pays an issued contribution invoice (read through
	 * `lifecycleState`) through the request the raise already wrote, for
	 * exactly its amount (REQ-SCON-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-010)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-parent-pays-the-schoolreisje
	 */
	public function testAParentPaysAnIssuedContributionInvoice(): void {
		$this->seedParentContribution();
		$this->objectService->data['shillinq']['PaymentRequest'] = [
			[
				'id' => 'pr-raised-1',
				'invoiceReference' => self::INVOICE_ID,
				'subjectKind' => 'object',
				'requestType' => 'contribution',
				'amount' => 35.0,
				'currency' => 'EUR',
				'state' => 'pending',
			],
		];

		$captured = null;
		$this->provider->method('createSession')->willReturnCallback(
			function (PaymentSessionRequest $request) use (&$captured): PaymentSessionResult {
				$captured = $request;
				return new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_p', paymentIntentId: 'tr_p');
			}
		);

		$result = $this->makeService()->initiate(claims: $this->claims(['audience' => 'parent']), target: self::INVOICE_ID);

		self::assertSame('ok', $result->status);
		self::assertSame('https://mollie.example/checkout/tr_p', $result->checkoutUrl);
		self::assertSame(35.0, $captured->amount);
		self::assertSame('pr-raised-1', $captured->metadata['correlationId']);
		$last = end($this->objectService->saved);
		self::assertSame('pr-raised-1', $last['uuid']);
		self::assertSame('tr_p', $last['object']['paymentIntentId']);
	}//end testAParentPaysAnIssuedContributionInvoice()

	/**
	 * An employer pays an issued invoice billed to their organisation through
	 * the same flow (REQ-SPC-023).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md (REQ-SPC-023)
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-an-employer-lists-and-pays-an-academy-invoice
	 */
	public function testAnEmployerPaysAnIssuedInvoice(): void {
		$this->seedEmployerCompany();
		$this->provider->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_e', paymentIntentId: 'tr_e')
		);

		$claims = $this->claims(overrides: ['audience' => 'employer', 'kvk' => '12345678']);
		$result = $this->makeService()->initiate(claims: $claims, target: self::INVOICE_ID);

		self::assertSame(expected: 'ok', actual: $result->status);
	}//end testAnEmployerPaysAnIssuedInvoice()

	/**
	 * An employer pays only for the company its session signs in for: another
	 * company, no company, and a stored account claim alone are refused
	 * (REQ-SPC-023, portal-employer-invoices task 3).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/tasks.md#task-3-the-employers-invoices-follow-the-session-company
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-another-company-does-not-pay
	 */
	public function testAnEmployerPaysOnlyForItsSessionCompany(): void {
		$this->seedEmployerCompany();
		// The account claim the per-account scope used no longer makes an employer the owner.
		$this->objectService->data['portaliq']['portalAccount'][0]['audience'] = 'employer';

		foreach ([['kvk' => '87654321'], ['kvk' => ''], [], ['kvk' => '1234567']] as $company) {
			$result = $this->makeService()->initiate(claims: $this->claims(overrides: ['audience' => 'employer'] + $company), target: self::INVOICE_ID);
			self::assertNotSame(expected: 'ok', actual: $result->status, message: json_encode(value: $company));
		}

		self::assertSame(expected: [], actual: $this->objectService->saved);
	}//end testAnEmployerPaysOnlyForItsSessionCompany()

	/**
	 * Against OpenRegister's entity rows the employer still pays its own
	 * company's invoice, a pending request is reused by its id, and another
	 * company is refused (portal-employer-invoices task 2 live walk).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/tasks.md#task-2-the-pay-receiver-accepts-employers
	 */
	public function testAnEmployerPaysAgainstStoredEntityRows(): void {
		$this->seedEmployerCompany();
		$this->objectService->entityRows = true;
		$this->objectService->data['shillinq']['PaymentRequest'] = [
			['id' => 'existing-pr-e', 'invoiceReference' => self::INVOICE_ID, 'amount' => 125.5, 'currency' => 'EUR', 'state' => 'pending'],
		];
		$this->provider->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_f', paymentIntentId: 'tr_f')
		);

		$other   = $this->claims(overrides: ['audience' => 'employer', 'kvk' => '11112222']);
		$refused = $this->makeService()->initiate(claims: $other, target: self::INVOICE_ID);
		self::assertSame(expected: 'forbidden', actual: $refused->status);
		self::assertSame(expected: [], actual: $this->objectService->saved);

		$own    = $this->claims(overrides: ['audience' => 'employer', 'kvk' => '12345678']);
		$result = $this->makeService()->initiate(claims: $own, target: self::INVOICE_ID);
		self::assertSame(expected: 'ok', actual: $result->status);
		$requestSaves = array_values(
			array_filter($this->objectService->saved, static fn (array $s): bool => $s['schema'] === 'PaymentRequest')
		);
		self::assertCount(expectedCount: 1, haystack: $requestSaves);
		self::assertSame(expected: 'existing-pr-e', actual: $requestSaves[0]['uuid']);
	}//end testAnEmployerPaysAgainstStoredEntityRows()

	/**
	 * The parent contribution invoice, its customer registered under KVK 12345678.
	 *
	 * @return void
	 */
	private function seedEmployerCompany(): void {
		$this->seedParentContribution();
		$this->objectService->data['shillinq']['CustomerMaster'] = [
			['id' => self::CUSTOMER_MASTER_ID, 'kvkNumber' => '12345678', 'legalName' => 'Voorbeeld Installatie B.V.'],
			['id' => 'cm-other', 'kvkNumber' => '87654321', 'legalName' => 'Ander Bedrijf B.V.'],
		];
	}//end seedEmployerCompany()

	/**
	 * After a failed attempt the fresh request keeps the contribution
	 * reference, so the settled signal still names the owning app, and its
	 * amount comes from `grossAmount` (REQ-SCON-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-010)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-retry-after-a-failed-payment-keeps-the-reference
	 */
	public function testAFreshRequestForAContributionKeepsItsReference(): void {
		$this->seedParentContribution();
		$this->objectService->data['shillinq']['PaymentRequest'] = [
			['id' => 'pr-failed-1', 'invoiceReference' => self::INVOICE_ID, 'amount' => 35.0, 'state' => 'failed'],
		];
		$this->provider->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_q', paymentIntentId: 'tr_q')
		);

		$result = $this->makeService()->initiate(claims: $this->claims(['audience' => 'parent']), target: self::INVOICE_ID);

		self::assertSame('ok', $result->status);
		$minted = $this->objectService->saved[0]['object'];
		self::assertSame('object', $minted['subjectKind']);
		self::assertSame('contribution', $minted['requestType']);
		self::assertSame('fee-9', $minted['subject']['id']);
		self::assertSame('learniq', $minted['subject']['app']);
		self::assertSame('child-a', $minted['beneficiary']['id']);
		self::assertTrue($minted['voluntary']);
		self::assertSame(35.0, $minted['amount']);
		self::assertSame(self::CUSTOMER_MASTER_ID, $minted['debtor']['customerMasterId']);
	}//end testAFreshRequestForAContributionKeepsItsReference()

	/**
	 * A supplier still cannot pay: only customers and parents do.
	 *
	 * @return void
	 */
	public function testASupplierStillCannotPay(): void {
		$this->seedParentContribution();
		$this->provider->expects($this->never())->method('createSession');

		$result = $this->makeService()->initiate(claims: $this->claims(['audience' => 'supplier']), target: self::INVOICE_ID);

		self::assertSame('forbidden', $result->status);
	}//end testASupplierStillCannotPay()

	/**
	 * A pending leges request without an invoice, owed by this subject's
	 * customer, and three that are not payable by them.
	 *
	 * @return void
	 */
	private function seedRequestsWithoutAnInvoice(): void {
		$own = ['subjectKind' => 'object', 'requestType' => 'leges', 'amount' => 125.0, 'currency' => 'EUR', 'state' => 'pending', 'description' => 'Leges omgevingsvergunning', 'customerId' => self::CUSTOMER_MASTER_ID, 'debtor' => ['customerMasterId' => self::CUSTOMER_MASTER_ID], 'administrationId' => 'adm-1'];
		$this->objectService->data['shillinq']['PaymentRequest'] = [
			$own + ['id' => 'pr-own'],
			array_merge($own, ['id' => 'pr-foreign', 'customerId' => self::OTHER_CUSTOMER_ID, 'debtor' => ['customerMasterId' => self::OTHER_CUSTOMER_ID]]),
			array_merge($own, ['id' => 'pr-invoice', 'invoiceReference' => self::INVOICE_ID]),
			array_merge($own, ['id' => 'pr-captured', 'state' => 'captured']),
			array_merge($own, ['id' => 'pr-zero', 'amount' => 0]),
		];
	}//end seedRequestsWithoutAnInvoice()

	/**
	 * A citizen pays a leges request that has no invoice: the checkout is for
	 * exactly the request's amount, and the intent id lands on that request
	 * (REQ-SPPI-008, REQ-SOPR-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-a-citizen-pays-leges-from-the-portal
	 */
	public function testACitizenPaysARequestWithoutAnInvoice(): void {
		$this->seedRequestsWithoutAnInvoice();
		$captured = null;
		$this->provider->expects($this->once())->method('createSession')->willReturnCallback(
			function (PaymentSessionRequest $request) use (&$captured): PaymentSessionResult {
				$captured = $request;
				return new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_9', paymentIntentId: 'tr_9');
			}
		);

		$result = $this->makeService()->initiateForRequest(claims: $this->claims(), target: 'pr-own');

		self::assertSame('ok', $result->status);
		self::assertSame(125.0, $captured->amount);
		self::assertSame('EUR', $captured->currency);
		self::assertSame('ideal', $captured->method);
		self::assertStringContainsString('Leges omgevingsvergunning', $captured->description);
		self::assertSame('pr-own', $captured->metadata['correlationId']);
		self::assertCount(1, $this->objectService->saved);
		self::assertSame('pr-own', $this->objectService->saved[0]['uuid']);
		self::assertSame('tr_9', $this->objectService->saved[0]['object']['paymentIntentId']);
		self::assertArrayNotHasKey('id', $this->objectService->saved[0]['object']);
	}//end testACitizenPaysARequestWithoutAnInvoice()

	/**
	 * Another customer's request, an invoice-backed one and a captured one
	 * are forbidden without a provider call; a zero amount is a downstream
	 * error; a supplier and a URL-shaped id are forbidden (REQ-SPPI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 * @spec openspec/specs/portal-payment-initiation/spec.md#scenario-another-citizens-request-an-invoice-backed-one-and-a-paid-one-are-refused
	 */
	public function testOnlyTheSubjectsOwnPendingRequestWithoutAnInvoiceIsPayable(): void {
		$this->seedRequestsWithoutAnInvoice();
		$this->provider->expects($this->never())->method('createSession');
		$service = $this->makeService();

		foreach (['pr-foreign', 'pr-invoice', 'pr-captured', 'pr-missing', 'https://attacker.example/pr-own', ''] as $target) {
			self::assertSame('forbidden', $service->initiateForRequest(claims: $this->claims(), target: $target)->status, $target);
		}

		self::assertSame('forbidden', $service->initiateForRequest(claims: $this->claims(['audience' => 'supplier']), target: 'pr-own')->status);
		self::assertSame('downstream_error', $service->initiateForRequest(claims: $this->claims(), target: 'pr-zero')->status);
		self::assertSame([], $this->objectService->saved);
	}//end testOnlyTheSubjectsOwnPendingRequestWithoutAnInvoiceIsPayable()

	/**
	 * A resident or business pays the pending leges request their own portal
	 * application raised: it is theirs by its portalSubject, not by a
	 * customer. Another applicant's request, one on an invoice, a paid one and
	 * an invoice target are forbidden without a provider call
	 * (leges-at-intake 2.2).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testAnApplicantPaysOnlyTheLegesTheirOwnApplicationRaised(): void {
		$own = ['subjectKind' => 'object', 'requestType' => 'leges', 'amount' => 245.0, 'currency' => 'EUR', 'state' => 'pending', 'description' => 'Leges bouwvergunning', 'portalSubject' => self::SUBJECT_REF];
		$this->objectService->data['shillinq']['PaymentRequest'] = [
			$own + ['id' => 'pr-mine'],
			array_merge($own, ['id' => 'pr-other', 'portalSubject' => '10000000-0000-0000-0000-000000000009']),
			array_merge($own, ['id' => 'pr-none', 'portalSubject' => '']),
			array_merge($own, ['id' => 'pr-invoice', 'invoiceReference' => self::INVOICE_ID]),
			array_merge($own, ['id' => 'pr-paid', 'state' => 'authorized']),
		];
		$this->provider->expects($this->exactly(2))->method('createSession')->willReturn(
			new PaymentSessionResult(dormant: false, checkoutUrl: 'https://mollie.example/checkout/tr_7', paymentIntentId: 'tr_7')
		);
		$service = $this->makeService();

		foreach (['citizen', 'business'] as $audience) {
			$result = $service->initiateForRequest(claims: $this->claims(['audience' => $audience]), target: 'pr-mine');
			self::assertSame('ok', $result->status, $audience);
			self::assertSame('https://mollie.example/checkout/tr_7', $result->checkoutUrl, $audience);

			foreach (['pr-other', 'pr-none', 'pr-invoice', 'pr-paid', 'pr-missing'] as $target) {
				self::assertSame('forbidden', $service->initiateForRequest(claims: $this->claims(['audience' => $audience]), target: $target)->status, $audience . ' ' . $target);
			}

			self::assertSame('forbidden', $service->initiateForRequest(claims: $this->claims(['audience' => $audience, 'sub' => '']), target: 'pr-mine')->status, $audience);
			self::assertSame('forbidden', $service->initiate(claims: $this->claims(['audience' => $audience]), target: self::INVOICE_ID)->status, $audience);
		}

		self::assertCount(2, $this->objectService->saved);
		self::assertSame('pr-mine', $this->objectService->saved[0]['uuid']);
		self::assertSame('tr_7', $this->objectService->saved[0]['object']['paymentIntentId']);
	}//end testAnApplicantPaysOnlyTheLegesTheirOwnApplicationRaised()

	/**
	 * Pins every field of the session a request without an invoice opens:
	 * the default description when it has none, the currency default, the
	 * URLs and the metadata; a string amount is charged as a number.
	 *
	 * @return void
	 */
	public function testARequestSessionCarriesEveryFieldAndItsDefaults(): void {
		$this->seedRequestsWithoutAnInvoice();
		$this->objectService->data['shillinq']['PaymentRequest'][] = [
			'id' => 'pr-plain',
			'amount' => '42.50',
			'state' => 'pending',
			'description' => '   ',
			'customerId' => self::CUSTOMER_MASTER_ID,
		];
		$captured = null;
		$this->provider->expects($this->once())->method('createSession')->willReturnCallback(
			function (PaymentSessionRequest $request) use (&$captured): PaymentSessionResult {
				$captured = $request;
				return new PaymentSessionResult(dormant: true, checkoutUrl: '', paymentIntentId: 'tr_d');
			}
		);

		$result = $this->makeService()->initiateForRequest(claims: $this->claims(), target: ' pr-plain ');

		self::assertSame('deferred', $result->status);
		self::assertSame(
			[42.5, 'EUR', 'Payment request', 'https://instance.example/', 'https://instance.example/webhook', 'ideal'],
			[$captured->amount, $captured->currency, $captured->description, $captured->redirectUrl, $captured->webhookUrl, $captured->method]
		);
		self::assertSame(['paymentRequestId' => 'pr-plain', 'administrationId' => '', 'correlationId' => 'pr-plain'], $captured->metadata);
		self::assertSame('pr-plain', $this->objectService->saved[0]['uuid']);
		self::assertSame('tr_d', $this->objectService->saved[0]['object']['paymentIntentId']);

	}//end testARequestSessionCarriesEveryFieldAndItsDefaults()
}//end class
