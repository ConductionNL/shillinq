<?php

/**
 * Unit tests for PaymentRequestLeafProvider.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-003)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Integration;

use InvalidArgumentException;
use OCA\Shillinq\Integration\PaymentRequestLeafProvider;
use OCA\Shillinq\Service\DebtorCreditService;
use OCA\Shillinq\Service\External\Mollie\MolliePaymentAdapterInterface;
use OCA\Shillinq\Service\Payment\PaymentLinkCreator;
use OCA\Shillinq\Service\Payment\PaymentProviderInterface;
use OCA\Shillinq\Service\Payment\PaymentSessionRequest;
use OCA\Shillinq\Service\Payment\PaymentSessionResult;
use OCP\IURLGenerator;
use OCA\Shillinq\Kernel\Contracts\FeeScheduleServiceInterface;
use OCA\Shillinq\Service\FeeScheduleService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Service\PaymentActionAppGrant;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Service\PaymentRevenueAccountResolver;
use OCA\Shillinq\Service\PaymentSettlementService;
use OCA\Shillinq\Tests\Unit\Fixtures\EffectiveRegisterFixture;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;


/**
 * Covers the leaf's scoping, its refusals and the shape it appends
 * (REQ-SOPR-003).
 */
final class PaymentRequestLeafProviderTest extends TestCase {
	/**
	 * Requests saved by the object-service double.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The `_rbac` flag of every save, in order.
	 *
	 * @var array<int, bool>
	 */
	private array $savedWithRbac = [];

	/**
	 * The `_rbac` flag of every read, in order.
	 *
	 * @var array<int, bool>
	 */
	private array $foundWithRbac = [];

	/**
	 * Build an object-service double backed by the given stored requests.
	 *
	 * @param array<int, array<string, mixed>> $stored Stored PaymentRequest rows.
	 *
	 * @return object The double.
	 */
	private function objectServiceDouble(array $stored): object {
		return new class($stored, $this->saved, $this->savedWithRbac, $this->foundWithRbac) {
			/**
			 * @param array<int, array<string, mixed>> $stored Stored rows.
			 * @param array<int, array<string, mixed>> $saved Sink.
			 * @param array<int, bool> $savedWithRbac The _rbac flag of each save.
			 * @param array<int, bool> $foundWithRbac The _rbac flag of each read.
			 */
			public function __construct(
				private array $stored,
				private array &$saved,
				private array &$savedWithRbac,
				private array &$foundWithRbac,
			) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * @param array<string, mixed> $params Query params.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = [], bool $_rbac = true): array {
				$this->foundWithRbac[] = $_rbac;
				return $this->stored;
			}

			/**
			 * @param array<string, mixed> $object Object to persist.
			 * @param string $register Register slug.
			 * @param string $schema Schema slug.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$this->saved[]         = $object;
				$this->savedWithRbac[] = $_rbac;
				return $object;
			}
		};
	}//end objectServiceDouble()

	/**
	 * Build the provider under test.
	 *
	 * @param array<int, array<string, mixed>> $stored Stored PaymentRequest rows.
	 * @param bool $isAdmin Whether the caller is an administrator.
	 * @param array<int, string> $groups Groups the caller is in.
	 * @param array<string, array<int, string>> $actionGroups The configured action matrix.
	 * @param bool $signedIn Whether there is a session at all.
	 * @param object|null $inner An object-service double to use instead of the default one.
	 * @param array<string, array<int, string>> $appGrants The configured paymentActionApps matrix.
	 * @param array<int, string> $enabledApps The apps that are enabled.
	 * @param MolliePaymentAdapterInterface|null $paymentAdapter The payment adapter, or null.
	 * @param PaymentLinkCreator|null $linkCreator The link creator, or null.
	 * @param FeeScheduleServiceInterface|null $feeSchedules A fee schedule double, or null for the real service.
	 *
	 * @return PaymentRequestLeafProvider The provider.
	 */
	private function makeProvider(
		array $stored = [],
		bool $isAdmin = false,
		array $groups = [],
		array $actionGroups = [],
		bool $signedIn = true,
		?object $inner = null,
		array $appGrants = [],
		array $enabledApps = [],
		?MolliePaymentAdapterInterface $paymentAdapter = null,
		?PaymentLinkCreator $linkCreator = null,
		?FeeScheduleServiceInterface $feeSchedules = null,
	): PaymentRequestLeafProvider {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($actionGroups, $appGrants): string {
				if ($key === PaymentActionAuthorizer::CONFIG_ACTION_GROUPS) {
					return json_encode($actionGroups, JSON_THROW_ON_ERROR);
				}

				if ($key === PaymentActionAppGrant::CONFIG_ACTION_APPS) {
					return json_encode($appGrants, JSON_THROW_ON_ERROR);
				}

				return ($key === 'register' ? 'shillinq' : $default);
			}
		);

		$session = $this->createMock(IUserSession::class);
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('handler');
			$session->method('getUser')->willReturn($user);
		} else {
			$session->method('getUser')->willReturn(null);
		}

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => in_array($group, $groups, true)
		);

		$objectService = new DuckObjectServiceAdapter(inner: ($inner ?? $this->objectServiceDouble($stored)));

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturnCallback(
			static fn (string $appId): bool => in_array($appId, $enabledApps, true)
		);

		return new PaymentRequestLeafProvider(
			objectService: $objectService,
			validator: new ObjectPaymentRequestValidator(),
			appConfig: $appConfig,
			authorizer: new PaymentActionAuthorizer(
				appConfig: $appConfig,
				userSession: $session,
				groupManager: $groupManager,
			),
			feeSchedules: ($feeSchedules ?? new FeeScheduleService(
				objectService: $objectService,
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
			)),
			settlements: new PaymentSettlementService(),
			appGrant: new PaymentActionAppGrant(appConfig: $appConfig, appManager: $appManager),
			paymentAdapter: $paymentAdapter,
			linkCreator: $linkCreator,
		);
	}//end makeProvider()

	/**
	 * One stored request on a given case.
	 *
	 * @param string $id The request id.
	 * @param string $caseId The case id.
	 * @param string $state The request state.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function storedRequest(string $id, string $caseId, string $state = 'pending'): array {
		return [
			'id' => $id,
			'subjectKind' => 'object',
			'subject' => ['type' => 'case', 'register' => 'dossiq', 'schema' => 'Zaak', 'id' => $caseId],
			'requestType' => 'dwangsom',
			'amount' => 250.0,
			'currency' => 'EUR',
			'state' => $state,
			'paymentLink' => 'https://pay.example/' . $id,
		];
	}//end storedRequest()

	/**
	 * The descriptor half the JS registration is paired against (REQ-SOPR-004).
	 *
	 * @return void
	 */
	public function testLeafIdentifiesItselfAsAnAppLocalDataProvider(): void {
		$provider = $this->makeProvider();

		self::assertSame('shillinq-payment-requests', $provider->getId());
		self::assertSame('app-local', $provider->getStorageStrategy());
		self::assertSame('payment.request', $provider->requiresPermission());
	}//end testLeafIdentifiesItselfAsAnAppLocalDataProvider()

	/**
	 * `list` answers only the host object's own requests. A leaf that returned
	 * every object request would leak one case's money into another's panel.
	 *
	 * @return void
	 */
	public function testListIsScopedToTheHostObject(): void {
		$provider = $this->makeProvider(
			[$this->storedRequest('pr-1', 'zaak-7'), $this->storedRequest('pr-2', 'zaak-9')]
		);

		$listed = $provider->list(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'));

		self::assertCount(1, $listed['items']);
		self::assertSame(1, $listed['total']);
		self::assertSame('pr-1', $listed['items'][0]['id']);
		self::assertSame('https://pay.example/pr-1', $listed['items'][0]['paymentLink']);
		self::assertArrayHasKey('fee', $listed);
	}//end testListIsScopedToTheHostObject()

	/**
	 * The list says whether online payment is live: a live adapter yes, a
	 * dormant or absent one no, with the reason the panel shows
	 * (receivables-payment-links task 3.3, REQ-RPL-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.3
	 */
	public function testListSaysWhetherOnlinePaymentIsLive(): void {
		$stored = [$this->storedRequest('pr-1', 'zaak-7')];
		foreach ([[false, ['live' => true, 'reason' => '']], [true, ['live' => false, 'reason' => 'not-set-up']]] as [$dormant, $expected]) {
			$adapter = $this->createMock(MolliePaymentAdapterInterface::class);
			$adapter->method('isDormant')->willReturn($dormant);
			$listed = $this->makeProvider(stored: $stored, paymentAdapter: $adapter)->list(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'));
			self::assertSame($expected, $listed['onlinePayment']);
		}

		self::assertSame(['live' => false, 'reason' => 'not-set-up'], $this->makeProvider(stored: $stored)->list(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'))['onlinePayment']);
	}//end testListSaysWhetherOnlinePaymentIsLive()

	/**
	 * A request raised on a case gets its checkout link from a live provider,
	 * stored with the provider payment id and the expiry (task 1.3); with a
	 * dormant provider it is saved once, without a link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-1.3
	 */
	public function testARaisedRequestStoresItsCheckoutLink(): void {
		foreach ([false, true] as $dormant) {
			$provider    = $this->createMock(PaymentProviderInterface::class);
			$provider->method('createSession')->willReturn(new PaymentSessionResult(dormant: $dormant, checkoutUrl: $dormant ? '' : 'https://www.mollie.com/checkout/tr_case7', paymentIntentId: $dormant ? '' : 'tr_case7'));
			$urls = $this->createMock(IURLGenerator::class);
			$urls->method('linkToRouteAbsolute')->willReturn('https://instance.example/webhook');
			$urls->method('getAbsoluteURL')->willReturn('https://instance.example/');
			$creator = new PaymentLinkCreator(provider: $provider, urlGenerator: $urls, appConfig: $this->createMock(IAppConfig::class), logger: $this->createMock(LoggerInterface::class));

			$inner = new class {
				/**
				 * Every save, with the uuid it updated.
				 *
				 * @var list<array{object: array<string, mixed>, uuid: string|null}>
				 */
				public array $saves = [];

				public function setRegister(string $register): static {
					return $this;
				}

				public function setSchema(string $schema): static {
					return $this;
				}

				public function findAll(array $params = [], bool $_rbac = true): array {
					return [];
				}

				public function saveObject(array $object, string $register = '', string $schema = '', ?string $uuid = null, bool $_rbac = true): array {
					$this->saves[] = ['object' => $object, 'uuid' => $uuid];
					return $object + ['id' => ($uuid ?? 'pr-new')];
				}
			};

			$leaf    = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance'], inner: $inner, linkCreator: $creator);
			$created = $leaf->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'leges', 'amount' => 97.5, 'description' => 'Omgevingsvergunning kappen, 1 boom']);

			if ($dormant === true) {
				self::assertCount(1, $inner->saves);
				self::assertArrayNotHasKey('providerPaymentId', $created);
				continue;
			}

			self::assertCount(2, $inner->saves);
			$update = $inner->saves[1];
			self::assertSame('pr-new', $update['uuid']);
			self::assertArrayNotHasKey('id', $update['object']);
			self::assertSame('https://www.mollie.com/checkout/tr_case7', $update['object']['paymentLink']);
			self::assertSame('tr_case7', $update['object']['providerPaymentId']);
			self::assertSame('tr_case7', $update['object']['paymentIntentId']);
			self::assertSame('leges', $update['object']['requestType']);
			self::assertSame('https://www.mollie.com/checkout/tr_case7', $created['paymentLink']);
			self::assertIsString($created['checkoutExpiresAt']);
		}
	}//end testARaisedRequestStoresItsCheckoutLink()

	/**
	 * The raising app's return address reaches the provider session, and is
	 * not stored on the request (REQ-RPL-008).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-payer-returns-to-the-raising-app/tasks.md#task-2
	 */
	public function testTheRaisingAppsReturnAddressReachesTheCheckout(): void {
		$seen     = [];
		$provider = $this->createMock(PaymentProviderInterface::class);
		$provider->method('createSession')->willReturnCallback(
			function (PaymentSessionRequest $session) use (&$seen): PaymentSessionResult {
				$seen[] = $session->redirectUrl;
				return new PaymentSessionResult(dormant: false, checkoutUrl: 'https://instance.example/checkout/1', paymentIntentId: 'MOCK-PAY-1');
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://instance.example/webhook');
		$urls->method('getAbsoluteURL')->willReturn('https://instance.example/');
		$creator = new PaymentLinkCreator(provider: $provider, urlGenerator: $urls, appConfig: $this->createMock(IAppConfig::class), logger: $this->createMock(LoggerInterface::class));

		$inner = new class {
			/**
			 * Every saved object.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $saves = [];

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function findAll(array $params = [], bool $_rbac = true): array {
				return [];
			}

			public function saveObject(array $object, string $register = '', string $schema = '', ?string $uuid = null, bool $_rbac = true): array {
				$this->saves[] = $object;
				return $object + ['id' => ($uuid ?? 'pr-new')];
			}
		};

		$back = 'https://instance.example/index.php/apps/portaliq/site?portal=p&route=%2Ff&reference=2026-1';
		$leaf = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance'], inner: $inner, linkCreator: $creator);
		$leaf->create(new ObjectRef(register: 'dossiq', schema: 'case', id: 'case-1'), ['requestType' => 'leges', 'amount' => 25.0, 'returnUrl' => $back]);

		self::assertSame([$back], $seen);
		foreach ($inner->saves as $saved) {
			self::assertArrayNotHasKey('returnUrl', $saved, 'The return address is not stored on the request.');
		}
	}//end testTheRaisingAppsReturnAddressReachesTheCheckout()

	/**
	 * A caller whose groups do not carry `payment.request` is refused, and NOTHING
	 * is written. This is the least privileged principal that should be refused:
	 * an ordinary signed-in user with no mapping (REQ-SOPR-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-a-caller-without-the-action-is-refused
	 */
	public function testCallerWithoutTheActionIsRefusedAndNothingIsWritten(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['staff']);

		try {
			$provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'dwangsom', 'amount' => 250.0]);
			self::fail('The provider accepted a caller without the payment.request action.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('403', $e->getMessage());
		}

		self::assertSame([], $this->saved);
	}//end testCallerWithoutTheActionIsRefusedAndNothingIsWritten()

	/**
	 * With no session there is no caller to check, so the leaf fails closed.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsRefused(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], signedIn: false);

		$this->expectException(RuntimeException::class);

		$provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'dwangsom', 'amount' => 250.0]);
	}//end testAnonymousCallerIsRefused()

	/**
	 * A caller in a mapped group appends one pending request carrying the host
	 * object as its subject, with the caller recorded (REQ-SOPR-003).
	 *
	 * @return void
	 */
	public function testMappedCallerAppendsAPendingRequestOnTheHostObject(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance']);

		$created = $provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'dwangsom', 'amount' => 250.0, 'subjectType' => 'case', 'description' => 'Dwangsom zaak 7']);

		self::assertSame('pending', $created['state']);
		self::assertSame('object', $created['subjectKind']);
		self::assertSame(
			['type' => 'case', 'register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-7'],
			$created['subject']
		);
		self::assertSame([$created['subject']], $created['linkedObjects'], 'the host object is the request\'s one linked object (REQ-FDO-001)');
		self::assertSame('handler', $created['requestedBy']);
		self::assertCount(1, $this->saved);
	}//end testMappedCallerAppendsAPendingRequestOnTheHostObject()

	/**
	 * Every key the leaf writes is a declared PaymentRequest property, the
	 * requester included; before PaymentRequest 0.6.0 OpenRegister dropped
	 * `requestedBy` (REQ-SOPR-009).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/billing-inherited-defects/specs/object-payment-requests/spec.md (REQ-SOPR-009)
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-the-leaf-payload-writes-only-declared-fields
	 */
	public function testEveryWrittenKeyIsADeclaredPaymentRequestProperty(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance']);

		$created = $provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'dwangsom', 'amount' => 250.0, 'subjectType' => 'case', 'description' => 'Dwangsom zaak 7']);

		$declared = EffectiveRegisterFixture::properties(schema: 'PaymentRequest');
		self::assertSame([], array_values(array_diff(array_keys($created), $declared, ['id'])), 'Undeclared PaymentRequest keys');
		self::assertSame('handler', $created['requestedBy']);
	}//end testEveryWrittenKeyIsADeclaredPaymentRequestProperty()

	/**
	 * The leaf keeps the caller's transfer reference and invoice flag, the
	 * request it writes fits the real PaymentRequest schema, and a reference
	 * an open request elsewhere already carries is refused (REQ-ORS-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-002)
	 */
	public function testCreateKeepsReferenceAndInvoiceFlag(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance']);

		$created = $provider->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), [
				'requestType' => 'event-fee',
				'amount' => 85.0,
				'subjectType' => 'registration',
				'description' => 'WC26-0042 Winter Camp 2026',
				'paymentReference' => ' WC26-0042 ',
				'invoiceRequested' => false,
				'debtor' => ['name' => 'Anna Jansen', 'email' => 'anna@example.nl'],
			]);

		self::assertSame('WC26-0042', $created['paymentReference']);
		self::assertFalse($created['invoiceRequested']);
		self::assertSame([], RegisterSchema::errors('PaymentRequest', $created));
		$declared = EffectiveRegisterFixture::properties(schema: 'PaymentRequest');
		self::assertSame([], array_values(array_diff(array_keys($created), $declared, ['id'])), 'Undeclared PaymentRequest keys');

		$held = array_merge($this->storedRequest('pr-9', 'zaak-9'), ['paymentReference' => 'wc26-0042']);
		$this->saved = [];
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('already on an open request');
		try {
			$this->makeProvider(stored: [$held], actionGroups: ['payment.request' => ['finance']], groups: ['finance'])->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-43'), ['requestType' => 'event-fee', 'amount' => 85.0, 'paymentReference' => 'WC26-0042']);
		} finally {
			self::assertSame([], $this->saved, 'A refused reference wrote a request');
		}
	}//end testCreateKeepsReferenceAndInvoiceFlag()

	/**
	 * A request raised through the leaf for a known customer carries that
	 * customer as its portal scope; one for a name and an email does not
	 * (REQ-SPPI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	public function testARequestForACustomerCarriesItsPortalScope(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance']);

		$created = $provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-8'), ['requestType' => 'leges', 'amount' => 125.0, 'debtor' => ['customerMasterId' => '20000000-0000-4000-8000-000000000002']]);
		self::assertSame('20000000-0000-4000-8000-000000000002', $created['customerId']);

		$byMail = $provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-9'), ['requestType' => 'leges', 'amount' => 125.0, 'debtor' => ['name' => 'J. Jansen', 'email' => 'j.jansen@example.nl']]);
		self::assertArrayNotHasKey('customerId', $byMail);
	}//end testARequestForACustomerCarriesItsPortalScope()

	/**
	 * An administrator carries every action without a mapping, which is what keeps
	 * a fresh install usable.
	 *
	 * @return void
	 */
	public function testAdministratorMayRaiseARequestWithoutAMapping(): void {
		$provider = $this->makeProvider(isAdmin: true);

		$provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'leges', 'amount' => 45.0]);

		self::assertCount(1, $this->saved);
	}//end testAdministratorMayRaiseARequestWithoutAMapping()

	/**
	 * The uniqueness invariant reaches the leaf: a second pending dwangsom on the
	 * same case is refused before anything is written (REQ-SOPR-001).
	 *
	 * @return void
	 */
	public function testSecondPendingRequestOfTheSameTypeIsRefusedThroughTheLeaf(): void {
		$provider = $this->makeProvider([$this->storedRequest('pr-1', 'zaak-7')], isAdmin: true);

		try {
			$provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'dwangsom', 'amount' => 250.0]);
			self::fail('The provider appended a second pending dwangsom on the same case.');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('pr-1', $e->getMessage());
		}

		self::assertSame([], $this->saved);
	}//end testSecondPendingRequestOfTheSameTypeIsRefusedThroughTheLeaf()

	/**
	 * The leaf appends and reads; it never rewrites or deletes payment evidence
	 * (ADR-066 decision 2).
	 *
	 * @return void
	 */
	public function testTheLeafRefusesToUpdateOrDelete(): void {
		$provider = $this->makeProvider(isAdmin: true);

		$this->expectException(RuntimeException::class);

		$provider->update(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), 'pr-1', ['state' => 'captured']);
	}//end testTheLeafRefusesToUpdateOrDelete()

	/**
	 * `get` cannot reach a request standing on another object, even by id.
	 *
	 * @return void
	 */
	public function testGetCannotReachARequestOnAnotherObject(): void {
		$provider = $this->makeProvider([$this->storedRequest('pr-2', 'zaak-9')]);

		$this->expectException(RuntimeException::class);

		$provider->get(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), 'pr-2');
	}//end testGetCannotReachARequestOnAnotherObject()

	/**
	 * A fee item carrying 250 contribution requests, behind 10 on another
	 * subject, lists all 250 with the fields the owning app reads. One page of
	 * 200 was read before, so 50 children's payments read as absent
	 * (REQ-SCON-004).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-004)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-learniq-finds-the-payment-state-of-its-fee-item
	 */
	public function testListReadsEveryPageOfRequests(): void {
		$rows = [];
		for ($i = 0; $i < 10; $i++) {
			$rows[] = $this->storedRequest('pr-case-' . $i, 'zaak-' . $i);
		}

		for ($i = 0; $i < 250; $i++) {
			$rows[] = [
				'id' => 'pr-ctb-' . $i,
				'subjectKind' => 'object',
				'subject' => ['app' => 'learniq', 'type' => 'fee-item', 'register' => 'learniq', 'schema' => 'FeeItem', 'id' => 'fee-1'],
				'beneficiary' => ['type' => 'learner', 'id' => 'child-' . $i],
				'requestType' => 'contribution',
				'invoiceReference' => 'inv-' . $i,
				'voluntary' => true,
				'amount' => 60.0,
				'state' => ($i === 0 ? 'captured' : 'pending'),
				'settledAt' => ($i === 0 ? '2026-10-03T09:12:00Z' : null),
				'settledVia' => ($i === 0 ? 'provider' : null),
			];
		}

		$paging = new class($rows) {
			/**
			 * @param array<int, array<string, mixed>> $rows Stored rows.
			 */
			public function __construct(private array $rows) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * @param array<string, mixed> $params Query params, with limit and offset honoured.
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = []): array {
				return array_slice($this->rows, (int)($params['offset'] ?? 0), (int)($params['limit'] ?? 20));
			}
		};

		$listed = $this->makeProvider(inner: $paging)->list(new ObjectRef(register: 'learniq', schema: 'FeeItem', id: 'fee-1'));

		self::assertSame(250, $listed['total']);
		self::assertCount(250, $listed['items']);
		$first = $listed['items'][0];
		self::assertSame('child-0', $first['beneficiary']['id']);
		self::assertSame('inv-0', $first['invoiceReference']);
		self::assertTrue($first['voluntary']);
		self::assertSame('2026-10-03T09:12:00Z', $first['settledAt']);
		self::assertSame('provider', $first['settledVia']);
		self::assertSame('', $listed['items'][249]['settledAt']);
	}//end testListReadsEveryPageOfRequests()

	/**
	 * Build the provider with app grants, for the createAsApp path (REQ-SOPR-010).
	 *
	 * @param array<string, array<int, string>> $appGrants The configured paymentActionApps matrix.
	 * @param array<int, string> $enabledApps The apps that are enabled.
	 * @param array<int, array<string, mixed>> $stored Stored PaymentRequest rows.
	 * @param bool $signedIn Whether anyone is signed in.
	 * @param bool $isAdmin Whether the signed-in user is an administrator.
	 *
	 * @return PaymentRequestLeafProvider The provider.
	 */
	private function makeAppProvider(
		array $appGrants,
		array $enabledApps,
		array $stored = [],
		bool $signedIn = false,
		bool $isAdmin = false,
	): PaymentRequestLeafProvider {
		return $this->makeProvider(
			stored: $stored,
			isAdmin: $isAdmin,
			signedIn: $signedIn,
			appGrants: $appGrants,
			enabledApps: $enabledApps,
		);
	}//end makeAppProvider()

	/**
	 * Larpinq's daily job moves a waitlisted registration up with nobody signed
	 * in. An app granted payment.request raises the fee: one pending request on
	 * the registration, requested by the app, written as the system because
	 * there is no user OpenRegister could check (REQ-SOPR-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/payment-request-app-caller/specs/object-payment-requests/spec.md (REQ-SOPR-010)
	 */
	public function testAGrantedAppRaisesARequestWithNobodySignedIn(): void {
		$provider = $this->makeAppProvider(appGrants: ['payment.request' => ['larpinq']], enabledApps: ['larpinq']);

		$created = $provider->createAsApp(
			'larpinq',
			'larpinq',
			'Registration',
			'reg-42',
			['requestType' => 'other', 'amount' => 45.0, 'description' => 'WC26-0042 event fee', 'subjectType' => 'registration']
		);

		self::assertSame('pending', $created['state']);
		self::assertSame(
			['type' => 'registration', 'register' => 'larpinq', 'schema' => 'Registration', 'id' => 'reg-42'],
			$created['subject']
		);
		self::assertSame('app:larpinq', $created['requestedBy']);
		self::assertCount(1, $this->saved);
		self::assertSame([false], $this->savedWithRbac, 'An app request with no user is written as the system.');

		$declared = EffectiveRegisterFixture::properties(schema: 'PaymentRequest');
		self::assertSame([], array_values(array_diff(array_keys($created), $declared, ['id'])), 'Undeclared PaymentRequest keys');
	}//end testAGrantedAppRaisesARequestWithNobodySignedIn()

	/**
	 * The callers that must be refused: an app the mapping does not name, an
	 * app named only for another action, a granted app that is not enabled, and
	 * ids that are no app at all. Each answers 403 and writes nothing
	 * (REQ-SOPR-010).
	 *
	 * @return array<string, array{0: string, 1: array<string, array<int, string>>, 2: array<int, string>}>
	 */
	public static function refusedAppCallers(): array {
		return [
			'an app without the grant' => ['larpinq', ['payment.request' => ['dossiq']], ['larpinq', 'dossiq']],
			'an app granted another action' => ['larpinq', ['payment.administer' => ['larpinq']], ['larpinq']],
			'no mapping at all' => ['larpinq', [], ['larpinq']],
			'a granted app that is not enabled' => ['larpinq', ['payment.request' => ['larpinq']], []],
			'an unknown app' => ['ghostapp', ['payment.request' => ['larpinq']], ['larpinq']],
			'an empty id' => ['', ['payment.request' => ['']], ['']],
			'a user-shaped id' => ['app:larpinq', ['payment.request' => ['app:larpinq']], ['app:larpinq']],
		];
	}//end refusedAppCallers()

	/**
	 * See refusedAppCallers().
	 *
	 * @param string $appId The calling app.
	 * @param array<string, array<int, string>> $appGrants The configured grants.
	 * @param array<int, string> $enabledApps The enabled apps.
	 *
	 * @return void
	 *
	 * @dataProvider refusedAppCallers
	 *
	 * @spec openspec/changes/payment-request-app-caller/specs/object-payment-requests/spec.md (REQ-SOPR-010)
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-an-app-without-the-grant-is-refused
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('refusedAppCallers')]
	public function testAnAppThatIsNotGrantedIsRefusedAndNothingIsWritten(string $appId, array $appGrants, array $enabledApps): void {
		$provider = $this->makeAppProvider(appGrants: $appGrants, enabledApps: $enabledApps);

		try {
			$provider->createAsApp($appId, 'larpinq', 'Registration', 'reg-42', ['requestType' => 'other', 'amount' => 45.0]);
			self::fail('The leaf raised a request for an app that is not granted payment.request.');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith('403', $e->getMessage());
		}

		self::assertSame([], $this->saved);
	}//end testAnAppThatIsNotGrantedIsRefusedAndNothingIsWritten()

	/**
	 * The case app reads the requests on its own case with nobody signed in,
	 * as the system: the resident's portal asking the payment state after
	 * paying, or its projection job under a service account outside the
	 * request's organisation. It sees only that case's requests (REQ-SOPR-012).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-012)
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-the-case-app-reads-a-captured-fee-with-nobody-signed-in
	 */
	public function testAGrantedAppListsTheRequestsOnItsObjectAsTheSystem(): void {
		$provider = $this->makeAppProvider(
			appGrants: ['payment.request' => ['dossiq']],
			enabledApps: ['dossiq'],
			stored: [$this->storedRequest(id: 'pr-1', caseId: 'zaak-7', state: 'captured'), $this->storedRequest(id: 'pr-2', caseId: 'zaak-9')]
		);

		$listed = $provider->listAsApp('dossiq', 'dossiq', 'Zaak', 'zaak-7');

		self::assertSame(expected: ['pr-1'], actual: array_column($listed['items'], 'id'));
		self::assertSame(expected: 'captured', actual: $listed['items'][0]['state']);
		self::assertSame(expected: 1, actual: $listed['total']);
		self::assertContains(needle: false, haystack: $this->foundWithRbac, message: 'The requests are read as the system.');
	}//end testAGrantedAppListsTheRequestsOnItsObjectAsTheSystem()

	/**
	 * The same callers createAsApp refuses are refused a read, and nothing is
	 * read (REQ-SOPR-012).
	 *
	 * @param string $appId The calling app.
	 * @param array<string, array<int, string>> $appGrants The configured grants.
	 * @param array<int, string> $enabledApps The enabled apps.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-012)
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-an-app-without-the-grant-reads-nothing
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('refusedAppCallers')]
	public function testAnAppThatIsNotGrantedIsRefusedAReadAndNothingIsRead(string $appId, array $appGrants, array $enabledApps): void {
		$provider = $this->makeAppProvider(appGrants: $appGrants, enabledApps: $enabledApps, stored: [$this->storedRequest(id: 'pr-1', caseId: 'reg-42')]);

		try {
			$provider->listAsApp($appId, 'larpinq', 'Registration', 'reg-42');
			self::fail(message: 'The leaf listed requests for an app that is not granted payment.request.');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith(prefix: '403', string: $e->getMessage());
		}

		self::assertSame(expected: [], actual: $this->foundWithRbac);
	}//end testAnAppThatIsNotGrantedIsRefusedAReadAndNothingIsRead()

	/**
	 * An administrator carries every USER action; that does not reach the app
	 * path. A signed-in administrator does not open createAsApp for an app
	 * that is not granted (REQ-SOPR-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/payment-request-app-caller/specs/object-payment-requests/spec.md (REQ-SOPR-010)
	 */
	public function testASignedInAdministratorDoesNotGrantTheApp(): void {
		$provider = $this->makeAppProvider(appGrants: [], enabledApps: ['larpinq'], signedIn: true, isAdmin: true);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('403');

		$provider->createAsApp('larpinq', 'larpinq', 'Registration', 'reg-42', ['requestType' => 'other', 'amount' => 45.0]);
	}//end testASignedInAdministratorDoesNotGrantTheApp()

	/**
	 * The HTTP route reaches create(), whose payload is the request body. A body
	 * naming a granted app must not open it: an anonymous caller is still
	 * refused, and a signed-in clerk is still the requester (REQ-SOPR-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/payment-request-app-caller/specs/object-payment-requests/spec.md (REQ-SOPR-010)
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-a-request-cannot-claim-an-app
	 */
	public function testAPayloadCannotClaimAnApp(): void {
		$claim = ['requestType' => 'other', 'amount' => 45.0, 'callerApp' => 'larpinq', 'appId' => 'larpinq', 'requestedBy' => 'app:larpinq'];

		$anonymous = $this->makeAppProvider(appGrants: ['payment.request' => ['larpinq']], enabledApps: ['larpinq']);
		try {
			$anonymous->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $claim);
			self::fail('An anonymous create naming a granted app was accepted.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('403', $e->getMessage());
		}

		self::assertSame([], $this->saved);

		$clerk = $this->makeProvider(
			actionGroups: ['payment.request' => ['finance']],
			groups: ['finance'],
			appGrants: ['payment.request' => ['larpinq']],
			enabledApps: ['larpinq'],
		);
		$created = $clerk->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-42'), $claim);
		self::assertSame('handler', $created['requestedBy']);
		self::assertSame([true], $this->savedWithRbac, 'A user request is written under the user\'s own rights.');
	}//end testAPayloadCannotClaimAnApp()

	/**
	 * The app path keeps the leaf's invariant: a second open request of the
	 * same type on the same registration is refused, read as the system so an
	 * existing request is not missed for want of a user (REQ-SOPR-010).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/payment-request-app-caller/specs/object-payment-requests/spec.md (REQ-SOPR-010)
	 */
	public function testAGrantedAppIsHeldToOneOpenRequestPerType(): void {
		$existing = [
			'id' => 'pr-1',
			'subjectKind' => 'object',
			'subject' => ['type' => 'registration', 'register' => 'larpinq', 'schema' => 'Registration', 'id' => 'reg-42'],
			'requestType' => 'other',
			'amount' => 45.0,
			'currency' => 'EUR',
			'state' => 'pending',
		];
		$provider = $this->makeAppProvider(appGrants: ['payment.request' => ['larpinq']], enabledApps: ['larpinq'], stored: [$existing]);

		try {
			$provider->createAsApp('larpinq', 'larpinq', 'Registration', 'reg-42', ['requestType' => 'other', 'amount' => 45.0]);
			self::fail('A second open request of the same type was raised.');
		} catch (InvalidArgumentException $e) {
			self::assertNotSame('', $e->getMessage());
		}

		self::assertSame([], $this->saved);
		self::assertContains(false, $this->foundWithRbac, 'The existing requests are read as the system.');
	}//end testAGrantedAppIsHeldToOneOpenRequestPerType()

	/**
	 * The leaf with the real credit service over one in-memory store (REQ-ORC-004).
	 *
	 * @param array<int, array<string, mixed>> $credits Stored DebtorCredit rows.
	 * @param array<int, array{0: string, 1: string}> $runs Receives every journal transition run.
	 * @param string $creditAccount The paymentCreditAccount setting.
	 *
	 * @return array{0: PaymentRequestLeafProvider, 1: InMemoryObjectServiceStub} The provider and its store.
	 */
	private function leafWithCredit(array $credits, array &$runs, string $creditAccount = '1850'): array {
		$store = new InMemoryObjectServiceStub(data: ['DebtorCredit' => $credits]);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($creditAccount): string {
				return match ($key) {
					'register' => 'shillinq',
					DebtorCreditService::CONFIG_KEY => $creditAccount,
					PaymentRevenueAccountResolver::CONFIG_KEY => '{"event-fee":"8050"}',
					default => $default,
				};
			}
		);

		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->method('run')->willReturnCallback(
			static function (string $objectId, string $action) use (&$runs): void {
				$runs[] = [$objectId, $action];
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$leaf = new PaymentRequestLeafProvider(
			objectService: $store,
			validator: new ObjectPaymentRequestValidator(),
			appConfig: $appConfig,
			authorizer: new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups),
			feeSchedules: new FeeScheduleService(objectService: $store, appConfig: $appConfig, logger: $this->createMock(LoggerInterface::class)),
			settlements: new PaymentSettlementService(),
			appGrant: new PaymentActionAppGrant(appConfig: $appConfig, appManager: $this->createMock(IAppManager::class)),
			credits: new DebtorCreditService(
				objectService: $store,
				appConfig: $appConfig,
				transitions: $transitions,
				revenueAccounts: new PaymentRevenueAccountResolver(appConfig: $appConfig),
			),
		);

		return [$leaf, $store];
	}//end leafWithCredit()

	/**
	 * One open credit row for Joris.
	 *
	 * @param string $id The credit id.
	 * @param float $remaining What is left of it.
	 * @param string $created When OpenRegister created it.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function openCredit(string $id, float $remaining, string $created): array {
		return [
			'id' => $id,
			'debtorKey' => 'joris@example.nl',
			'amount' => $remaining,
			'remaining' => $remaining,
			'currency' => 'EUR',
			'sourcePaymentRequestId' => 'pr-old-' . $id,
			'administrationId' => 'adm-larp-1',
			'state' => 'open',
			'@self' => ['created' => $created],
		];
	}//end openCredit()

	/**
	 * A new request for Joris, as larpinq sends it.
	 *
	 * @param float $amount The amount.
	 *
	 * @return array<string, mixed> The leaf payload.
	 */
	private function jorisRequest(float $amount): array {
		return [
			'requestType' => 'event-fee',
			'amount' => $amount,
			'subjectType' => 'registration',
			'description' => 'Spring event 2027',
			'administrationId' => 'adm-larp-1',
			'debtor' => ['name' => 'Joris Bakker', 'email' => 'Joris@Example.nl'],
		];
	}//end jorisRequest()

	/**
	 * The last saved version of each object of a schema, by id.
	 *
	 * @param InMemoryObjectServiceStub $store The store.
	 * @param string $schema The schema.
	 *
	 * @return array<string, array<string, mixed>> Id => object.
	 */
	private function lastSaved(InMemoryObjectServiceStub $store, string $schema): array {
		$byId = [];
		foreach ($store->saved as $save) {
			if ($save['schema'] === $schema) {
				$byId[(string)($save['object']['id'] ?? count($byId))] = $save['object'];
			}
		}

		return $byId;
	}//end lastSaved()

	/**
	 * Joris's 85.00 credit pays a 60.00 request whole, and 25.00 stays open (REQ-ORC-004).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-004)
	 * @spec openspec/specs/object-payment-refunds-and-credit/spec.md#scenario-joriss-credit-pays-the-next-event
	 */
	public function testCreditCoveringTheWholeAmountSettlesAtOnce(): void {
		$runs = [];
		[$leaf, $store] = $this->leafWithCredit(credits: [$this->openCredit(id: 'dc-1', remaining: 85.0, created: '2026-09-01T10:00:00Z')], runs: $runs);

		$created = $leaf->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-77'), $this->jorisRequest(amount: 60.0));

		self::assertSame('credit', $created['settledVia'] ?? null);
		self::assertNotSame('', (string)($created['settledAt'] ?? ''));
		self::assertCount(1, $created['settlements']);
		self::assertSame('credit', $created['settlements'][0]['method']);
		self::assertSame(60.0, $created['settlements'][0]['amount']);
		self::assertSame('paid', (new PaymentSettlementService())->report($created)['state']);

		$credit = $this->lastSaved(store: $store, schema: 'DebtorCredit')['dc-1'];
		self::assertSame(25.0, $credit['remaining']);
		self::assertSame('open', $credit['state']);

		$journals = array_values($this->lastSaved(store: $store, schema: 'JournalEntry'));
		self::assertCount(1, $journals);
		self::assertSame(['1850', 'debit', 60.0], [$journals[0]['lines'][0]['accountNumber'], $journals[0]['lines'][0]['side'], $journals[0]['lines'][0]['amount']]);
		self::assertSame(['8050', 'credit', 60.0], [$journals[0]['lines'][1]['accountNumber'], $journals[0]['lines'][1]['side'], $journals[0]['lines'][1]['amount']]);
		self::assertSame([[$journals[0]['id'], 'postDirect']], $runs);

		foreach (['PaymentRequest' => $created, 'DebtorCredit' => $credit, 'JournalEntry' => $journals[0]] as $schema => $object) {
			unset($object['id']);
			self::assertSame([], RegisterSchema::errors(slug: $schema, object: $object), $schema . ' payload refused by the merged register');
		}
	}//end testCreditCoveringTheWholeAmountSettlesAtOnce()

	/**
	 * Credit pays the next request first, oldest credit first, and what it cannot cover stays due.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-004)
	 */
	public function testCreditPaysTheNextRequestFirst(): void {
		$runs = [];
		[$leaf, $store] = $this->leafWithCredit(
			credits: [
				$this->openCredit(id: 'dc-new', remaining: 30.0, created: '2026-09-20T10:00:00Z'),
				$this->openCredit(id: 'dc-old', remaining: 20.0, created: '2026-08-01T10:00:00Z'),
			],
			runs: $runs
		);

		$created = $leaf->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-78'), $this->jorisRequest(amount: 100.0));

		$credits = $this->lastSaved(store: $store, schema: 'DebtorCredit');
		self::assertSame(0.0, $credits['dc-old']['remaining']);
		self::assertSame('used', $credits['dc-old']['state']);
		self::assertSame(0.0, $credits['dc-new']['remaining']);
		self::assertSame('used', $credits['dc-new']['state']);
		self::assertArrayNotHasKey('@self', $credits['dc-old'], 'OpenRegister metadata is not written back');

		self::assertSame(50.0, array_sum(array_column($created['settlements'], 'amount')));
		self::assertSame('partly-paid', (new PaymentSettlementService())->report($created)['state']);
		self::assertSame('', (string)($created['settledAt'] ?? ''), 'a request credit does not cover whole is not settled');
		self::assertCount(2, $runs);
		self::assertSame([], RegisterSchema::errors(slug: 'PaymentRequest', object: $created));
	}//end testCreditPaysTheNextRequestFirst()

	/**
	 * Another debtor's credit, or credit in another administration, is not touched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-004)
	 */
	public function testOnlyTheSameDebtorsCreditInTheSameAdministrationIsUsed(): void {
		$runs = [];
		$other = array_merge($this->openCredit(id: 'dc-2', remaining: 50.0, created: '2026-08-01T10:00:00Z'), ['debtorKey' => 'mila@example.nl']);
		$elsewhere = array_merge($this->openCredit(id: 'dc-3', remaining: 50.0, created: '2026-08-01T10:00:00Z'), ['administrationId' => 'adm-other']);
		$used = array_merge($this->openCredit(id: 'dc-4', remaining: 0.0, created: '2026-08-01T10:00:00Z'), ['state' => 'used']);
		[$leaf, $store] = $this->leafWithCredit(credits: [$other, $elsewhere, $used], runs: $runs);

		$created = $leaf->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-79'), $this->jorisRequest(amount: 60.0));

		self::assertArrayNotHasKey('settlements', $created);
		self::assertSame([], $this->lastSaved(store: $store, schema: 'DebtorCredit'));
		self::assertSame([], $runs);
	}//end testOnlyTheSameDebtorsCreditInTheSameAdministrationIsUsed()

	/**
	 * Without a customer credit account the credit stays open and the request stays payable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-004)
	 */
	public function testCreditStaysOpenWhenItCannotBeBooked(): void {
		$runs = [];
		[$leaf, $store] = $this->leafWithCredit(credits: [$this->openCredit(id: 'dc-1', remaining: 85.0, created: '2026-09-01T10:00:00Z')], runs: $runs, creditAccount: '');

		$created = $leaf->create(new ObjectRef(register: 'larpinq', schema: 'Registration', id: 'reg-80'), $this->jorisRequest(amount: 60.0));

		self::assertArrayNotHasKey('settlements', $created);
		self::assertSame([], $this->lastSaved(store: $store, schema: 'DebtorCredit'));
		self::assertSame([], $runs);
	}//end testCreditStaysOpenWhenItCannotBeBooked()
	/**
	 * `get` returns the request with that id on this object, as `list` projects it.
	 *
	 * @return void
	 */
	public function testGetReturnsTheRequestOnThisObject(): void {
		$provider = $this->makeProvider([$this->storedRequest('pr-1', 'zaak-7'), $this->storedRequest('pr-2', 'zaak-7', 'paid')]);

		$request = $provider->get(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), 'pr-2');

		self::assertSame('pr-2', $request['id']);
		self::assertSame('paid', $request['state']);
		self::assertSame('https://pay.example/pr-2', $request['paymentLink']);
	}//end testGetReturnsTheRequestOnThisObject()

	/**
	 * `list` carries a request's counter payments, and reads a settlements
	 * value that is not a list as none.
	 *
	 * @return void
	 */
	public function testListCarriesSettlementsOnlyWhenTheyAreAList(): void {
		$settled  = array_merge(
			$this->storedRequest('pr-1', 'zaak-7'),
			['settlements' => [['amount' => 250.0, 'at' => '2026-10-01T10:00:00Z', 'via' => 'counter']]]
		);
		$garbled  = array_merge($this->storedRequest('pr-2', 'zaak-7'), ['settlements' => 'cash']);
		$provider = $this->makeProvider([$settled, $garbled]);

		$items = $provider->list(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'))['items'];

		self::assertSame($settled['settlements'], $items[0]['settlements']);
		self::assertSame([], $items[1]['settlements']);
	}//end testListCarriesSettlementsOnlyWhenTheyAreAList()

	/**
	 * The route passes the fee and the online payment state through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function testTheFeeAndTheOnlinePaymentStateAreDeclaredForTheRoute(): void {
		self::assertSame(expected: ['fee', 'onlinePayment'], actual: $this->makeProvider(stored: [])->listExtraKeys());
	}//end testTheFeeAndTheOnlinePaymentStateAreDeclaredForTheRoute()

	/**
	 * With no row for the host object there is no fee to offer.
	 *
	 * @return void
	 */
	public function testNoFeeIsOfferedWithoutTheHostObject(): void {
		self::assertNull($this->makeProvider([])->list(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'))['fee']);
	}//end testNoFeeIsOfferedWithoutTheHostObject()

	/**
	 * A fee lookup that fails offers no fee, and the requests are still listed.
	 *
	 * @return void
	 */
	public function testAFailingFeeLookupOffersNoFee(): void {
		$rows  = [$this->storedRequest('pr-1', 'zaak-7')];
		$inner = new class($rows) {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows The stored requests.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * Select a register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Select a schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * The requests; the host-object lookup by id fails.
			 *
			 * @param array<string, mixed> $params The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = []): array {
				if (isset($params['filters']['id']) === true) {
					throw new RuntimeException('register unavailable');
				}

				return $this->rows;
			}
		};

		$listed = $this->makeProvider(inner: $inner)->list(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'));

		self::assertNull($listed['fee']);
		self::assertSame(['pr-1'], array_column($listed['items'], 'id'));
	}//end testAFailingFeeLookupOffersNoFee()

	/**
	 * A due date given at create is kept on the request.
	 *
	 * @return void
	 */
	public function testCreateKeepsTheDueDate(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance']);

		$created = $provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'leges', 'amount' => 41.5, 'dueAt' => '2026-12-31']);

		self::assertSame('2026-12-31', $created['dueAt']);
		self::assertSame('2026-12-31', $this->saved[0]['dueAt']);
	}//end testCreateKeepsTheDueDate()

	/**
	 * An invoice asked for without an invoice service is refused, and nothing is written.
	 *
	 * @return void
	 */
	public function testAnInvoiceWithoutAnInvoiceServiceIsRefused(): void {
		$provider = $this->makeProvider(actionGroups: ['payment.request' => ['finance']], groups: ['finance']);

		try {
			$provider->create(new ObjectRef(register: 'dossiq', schema: 'Zaak', id: 'zaak-7'), ['requestType' => 'leges', 'amount' => 41.5, 'invoiceRequested' => true]);
			self::fail('An invoice without an invoice service must be refused.');
		} catch (RuntimeException $exception) {
			self::assertSame('An invoice was requested, but no invoice service is available.', $exception->getMessage());
		}

		self::assertSame([], $this->saved);
	}//end testAnInvoiceWithoutAnInvoiceServiceIsRefused()
	/**
	 * The portal forwards the case type's own fee; a published schedule sets
	 * the portal channel's amount, and that is what the leges request charges
	 * (fees-payments-and-the-contract-register task 7.2, REQ-FPCR-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-fees-payments-and-the-contract-register/tasks.md#task-7.2
	 */
	public function testALegesRequestNamingItsChannelIsChargedAtTheScheduledAmount(): void {
		$case      = ['id' => 'case-7', 'caseTypeIdentifier' => 'omgevingsvergunning'];
		$isTheCase = static fn (array $object): bool => ($object['caseTypeIdentifier'] ?? '') === 'omgevingsvergunning';
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->expects(self::once())
			->method('resolveForObject')
			->with('dossiq', 'case', self::callback(callback: $isTheCase), ['intakeChannel' => 'portal'])
			->willReturn(['amount' => 245.0, 'currency' => 'EUR', 'amountChannel' => 'portal']);

		$provider = $this->makeProvider(
			stored: [$case],
			signedIn: false,
			appGrants: ['payment.request' => ['dossiq']],
			enabledApps: ['dossiq'],
			feeSchedules: $schedules,
		);
		$created  = $provider->createAsApp(
			appId: 'dossiq',
			register: 'dossiq',
			schema: 'case',
			objectId: 'case-7',
			payload: ['requestType' => 'leges', 'amount' => 265.0, 'currency' => 'EUR', 'intakeChannel' => 'portal'],
		);

		self::assertSame(expected: 245.0, actual: $created['amount']);
		self::assertArrayNotHasKey(key: 'intakeChannel', array: $created, message: 'The channel prices the request; it is not stored on it.');
	}//end testALegesRequestNamingItsChannelIsChargedAtTheScheduledAmount()

	/**
	 * Without a published schedule the caller's amount stands (the case type's
	 * fee is the portal default), and a request that names no channel, or is
	 * not a leges request, is never looked up.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-fees-payments-and-the-contract-register/tasks.md#task-7.2
	 */
	public function testTheCallersAmountStandsWithoutASchedule(): void {
		$none = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$none->expects(self::once())->method('resolveForObject')->willReturn(null);
		$portalLeges = ['requestType' => 'leges', 'amount' => 265.0, 'intakeChannel' => 'portal'];
		$this->assertSame(expected: 265.0, actual: $this->raisedAmount(feeSchedules: $none, payload: $portalLeges));

		$never = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$never->expects(self::never())->method('resolveForObject');
		$this->assertSame(expected: 265.0, actual: $this->raisedAmount(feeSchedules: $never, payload: ['requestType' => 'leges', 'amount' => 265.0]));
		$otherType = ['requestType' => 'other', 'amount' => 45.0, 'intakeChannel' => 'portal'];
		$this->assertSame(expected: 45.0, actual: $this->raisedAmount(feeSchedules: $never, payload: $otherType));
	}//end testTheCallersAmountStandsWithoutASchedule()

	/**
	 * The amount a granted dossiq raises on case-7 with the given payload.
	 *
	 * @param FeeScheduleServiceInterface $feeSchedules The fee schedule double.
	 * @param array<string, mixed>        $payload      The request fields.
	 *
	 * @return mixed The created request's amount.
	 */
	private function raisedAmount(FeeScheduleServiceInterface $feeSchedules, array $payload): mixed {
		$provider = $this->makeProvider(
			stored: [['id' => 'case-7', 'caseTypeIdentifier' => 'omgevingsvergunning']],
			signedIn: false,
			appGrants: ['payment.request' => ['dossiq']],
			enabledApps: ['dossiq'],
			feeSchedules: $feeSchedules,
		);

		return $provider->createAsApp(appId: 'dossiq', register: 'dossiq', schema: 'case', objectId: 'case-7', payload: $payload)['amount'];
	}//end raisedAmount()

}//end class
