<?php

/**
 * Unit tests for the ExceptionResolutionService failure paths.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every OpenRegister call in the service is wrapped: a failing dispatch,
 * save, find or findAll must degrade to the documented envelope or refusal
 * instead of leaking the exception. These tests drive each wrapper with a
 * store that throws on demand.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-005
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\ExceptionResolutionService;
use OCA\Shillinq\Service\ForbiddenActionException;
use OCA\Shillinq\Service\PurchaseOrder\CreditNoteRequestAdapterInterface;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the service's fail-soft wrappers around OpenRegister and the adapter.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\ExceptionResolutionService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\ExceptionAlert::class)]
#[UsesClass(\OCA\Shillinq\Service\ExceptionAlertNotifier::class)]
#[UsesClass(\OCA\Shillinq\Service\DisputeFiling::class)]
#[UsesClass(\OCA\Shillinq\Service\ServerWriteAuthority::class)]
#[UsesClass(\OCA\Shillinq\Service\PurchaseOrder\LogCreditNoteRequestAdapter::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\MatchResolutionRefusedException::class)]
final class ExceptionResolutionFailurePathsTest extends TestCase {

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Notification manager double.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager&MockObject $notificationManager;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);

	}//end setUp()

	/**
	 * A seeded exception match, its invoice and memberships.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	private function seed(): array {
		return [
			'ThreeWayMatch' => [
				[
					'id' => 'twm-1',
					'invoiceId' => 'inv-1',
					'matchStatus' => 'exception_price',
					'divergenceDetails' => [],
					'administrationId' => 'adm-1',
				],
			],
			'SupplierInvoice' => [
				['id' => 'inv-1', 'invoiceNumber' => 'INV-1', 'statusCode' => 'exception', 'administrationId' => 'adm-1', 'owner' => 'clerk'],
			],
			'AdministrationMembership' => [
				new ObjectEntityStub(payload: ['administrationId' => 'adm-1', 'role' => ExceptionResolutionService::ROLE_CREDITEUREN_ADMIN, 'userId' => 'alice']),
			],
		];

	}//end seed()

	/**
	 * Build the service over a store that can throw per operation and schema.
	 *
	 * @param array<string,array<string,int>> $fail Operation => schema => throw from this call number (1-based).
	 * @param ?string $userId Session user, or null for no session.
	 * @param ?CreditNoteRequestAdapterInterface $adapter Credit-note adapter.
	 *
	 * @return ExceptionResolutionService
	 */
	private function service(array $fail = [], ?string $userId = 'alice', ?CreditNoteRequestAdapterInterface $adapter = null): ExceptionResolutionService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$context = $this->createMock(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(true);

		$store = new class($this->seed(), $fail) {
			/**
			 * Current schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Calls per operation and schema.
			 *
			 * @var array<string,int>
			 */
			private array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,mixed>> $rows Rows per schema.
			 * @param array<string,array<string,int>> $fail Failure plan.
			 */
			public function __construct(private array $rows, private array $fail) {
			}//end __construct()

			/**
			 * Throw when the plan says this call fails.
			 *
			 * @param string $operation Operation name.
			 *
			 * @return void
			 */
			private function maybeFail(string $operation): void {
				$key = $operation . ':' . $this->schema;
				$this->calls[$key] = (($this->calls[$key] ?? 0) + 1);
				$from = ($this->fail[$operation][$this->schema] ?? null);
				if ($from !== null && $this->calls[$key] >= $from) {
					throw new RuntimeException($operation . ' failed on ' . $this->schema);
				}
			}//end maybeFail()

			/**
			 * Register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Schema setter.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Rows of the current schema.
			 *
			 * @param array<string,mixed> $config Query config (filters ignored).
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $config = []): array {
				$this->maybeFail('findAll');
				return ($this->rows[$this->schema] ?? []);
			}//end findAll()

			/**
			 * One row by id.
			 *
			 * @param int|string $id Object id.
			 *
			 * @return array<string,mixed>|null
			 */
			public function find(int|string $id): ?array {
				$this->maybeFail('find');
				foreach ($this->rows[$this->schema] ?? [] as $row) {
					if (is_array($row) === true && ($row['id'] ?? null) === $id) {
						return $row;
					}
				}

				return null;
			}//end find()

			/**
			 * Save an object.
			 *
			 * @param array<string,mixed> $object Object.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object): array {
				$this->maybeFail('save');
				return $object;
			}//end saveObject()
		};

		return new ExceptionResolutionService(
			appConfig: $appConfig,
			administrationContext: $context,
			userSession: $userSession,
			notificationManager: $this->notificationManager,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($store),
			creditNoteAdapter: $adapter,
		);

	}//end service()

	/**
	 * A throwing credit-note adapter becomes a rejected dispatch envelope, and
	 * without a session the resolution is attributed to `system`.
	 *
	 * @return void
	 */
	public function testDisputeDispatchFailureIsReportedNotThrown(): void {
		$adapter = $this->createMock(CreditNoteRequestAdapterInterface::class);
		$adapter->method('submitDisputeCreditNote')->willThrowException(new RuntimeException('connector down'));

		$this->logger->expects($this->once())->method('warning')->with(
			'ExceptionResolutionService: dispute UBL CreditNote dispatch failed',
			['matchId' => 'twm-1', 'invoiceId' => 'inv-1', 'exception' => 'connector down']
		);

		$result = $this->service(userId: null, adapter: $adapter)->fileDispute('adm-1', 'twm-1', 'Too expensive');

		self::assertSame(['accepted' => false, 'dispatchId' => null, 'error' => 'connector down'], $result['dispatch']);
		self::assertSame('system', $result['match']['resolvedBy']);
		self::assertSame('Too expensive', $result['match']['resolutionNotes']);

	}//end testDisputeDispatchFailureIsReportedNotThrown()

	/**
	 * A failing invoice save is logged twice (persist error, advance warning)
	 * and does not undo the persisted match.
	 *
	 * @return void
	 */
	public function testInvoiceAdvanceFailureIsLoggedAndSwallowed(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'ExceptionResolutionService: failed to persist object',
			['schema' => 'SupplierInvoice', 'exception' => 'save failed on SupplierInvoice']
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'ExceptionResolutionService: failed to advance invoice status',
			[
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'nextStatus' => 'rejected',
				'exception' => 'Failed to persist SupplierInvoice',
			]
		);

		$result = $this->service(fail: ['save' => ['SupplierInvoice' => 1]])
			->rejectAndBlockPayment('adm-1', 'twm-1', 'Never delivered');

		self::assertSame(ExceptionResolutionService::ACTION_REJECTED, $result['resolutionAction']);

	}//end testInvoiceAdvanceFailureIsLoggedAndSwallowed()

	/**
	 * A failing match save surfaces as a generic persist error.
	 *
	 * @return void
	 */
	public function testMatchSaveFailureThrowsGenericError(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to persist ThreeWayMatch');

		$this->service(fail: ['save' => ['ThreeWayMatch' => 1]])->rejectAndBlockPayment('adm-1', 'twm-1', 'x');

	}//end testMatchSaveFailureThrowsGenericError()

	/**
	 * A throwing find() is a miss: the match is reported not found.
	 *
	 * @return void
	 */
	public function testThrowingFindIsReportedAsNotFound(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('ThreeWayMatch not found');

		$this->service(fail: ['find' => ['ThreeWayMatch' => 1]])->rejectAndBlockPayment('adm-1', 'twm-1', 'x');

	}//end testThrowingFindIsReportedAsNotFound()

	/**
	 * When the owner lookup throws, the creator is unknown and acceptance is refused.
	 *
	 * @return void
	 */
	public function testUnreadableOwnerRefusesAcceptance(): void {
		$this->expectException(ForbiddenActionException::class);
		$this->expectExceptionMessage('The person who entered the invoice cannot accept its exception.');

		// First SupplierInvoice find (the invoice check) succeeds, the owner read throws.
		$this->service(fail: ['find' => ['SupplierInvoice' => 2]])->acceptWithMotivation('adm-1', 'twm-1', 'Within budget');

	}//end testUnreadableOwnerRefusesAcceptance()

	/**
	 * Entity rows from findAll() are unwrapped, so the member is accepted
	 * and acceptance proceeds for a non-creator.
	 *
	 * @return void
	 */
	public function testEntityMembershipRowsAreUnwrapped(): void {
		$result = $this->service()->acceptWithMotivation('adm-1', 'twm-1', 'Within budget');

		self::assertSame(ExceptionResolutionService::ACTION_ACCEPTED, $result['resolutionAction']);
		self::assertSame('alice', $result['resolvedBy']);

	}//end testEntityMembershipRowsAreUnwrapped()

	/**
	 * A failing membership query is logged and nobody is notified.
	 *
	 * @return void
	 */
	public function testMembershipQueryFailureNotifiesNobody(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'ExceptionResolutionService: failed to query OpenRegister',
			['schema' => 'AdministrationMembership', 'exception' => 'findAll failed on AdministrationMembership']
		);
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->service(fail: ['findAll' => ['AdministrationMembership' => 1]])->notifyOnException('adm-1', 'twm-1');

	}//end testMembershipQueryFailureNotifiesNobody()
}//end class
