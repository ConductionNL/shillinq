<?php

/**
 * Unit tests for FourEyesPaymentRunGuard.
 *
 * Proves the server-side segregation-of-duties control on the
 * `PaymentRun.approve` transition (payment-run-four-eyes, REQ-PR4E-001):
 * the same user who prepared a batch is REJECTED when they try to approve it;
 * a different authorised user is ALLOWED; and every indeterminate case
 * (unknown approver, unidentifiable batch, no determinable preparer in the
 * audit trail, audit-read failure) fails CLOSED rather than passing.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payment-run-four-eyes/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\FourEyesPaymentRunGuard;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for FourEyesPaymentRunGuard.
 */
class FourEyesPaymentRunGuardTest extends TestCase {

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The guard under test.
	 *
	 * @var FourEyesPaymentRunGuard
	 */
	private FourEyesPaymentRunGuard $guard;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		// phpcs:enable CustomSniffs.Functions.NamedParameters

		$this->guard = new FourEyesPaymentRunGuard(
			container: $this->container,
			logger: $this->logger,
		);

	}//end setUp()

	/**
	 * Build a fake OpenRegister ObjectService returning the given audit rows.
	 *
	 * @param array<int, object|array> $logs Audit-trail rows for getLogs().
	 *
	 * @return object A stub exposing getLogs() with the ObjectService signature.
	 */
	private function objectServiceReturning(array $logs): object {
		return new class($logs) {
			/**
			 * @param array<int, object|array> $logs Audit rows.
			 */
			public function __construct(
				private array $logs,
			) {
			}

			/**
			 * Mirror of ObjectService::getLogs().
			 *
			 * @param string $uuid Object uuid.
			 * @param array<mixed> $filters Ignored.
			 * @param bool $_rbac Ignored.
			 * @param bool $_multitenancy Ignored.
			 *
			 * @return array<int, object|array>
			 */
			public function getLogs(string $uuid, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->logs;
			}
		};

	}//end objectServiceReturning()

	/**
	 * Build one audit-trail row as an entity-shaped object (getAction/getUser).
	 *
	 * @param string $action The audit action (create/update/read/delete).
	 * @param string $user The actor uid.
	 *
	 * @return object Entity-shaped audit row.
	 */
	private function log(string $action, string $user): object {
		return new class($action, $user) {
			/**
			 * @param string $action Action.
			 * @param string $user Actor uid.
			 */
			public function __construct(
				private string $action,
				private string $user,
			) {
			}

			/**
			 * @return string|null
			 */
			public function getAction(): ?string {
				return $this->action;
			}

			/**
			 * @return string|null
			 */
			public function getUser(): ?string {
				return $this->user;
			}
		};

	}//end log()

	/**
	 * A DIFFERENT authorised user may approve a batch they did not prepare.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payment-run-four-eyes/spec.md#scenario-a-different-authorised-user-can-release-the-batch
	 */
	public function testDifferentUserMayApprove(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([$this->log('create', 'alice')])
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'bob');

		self::assertTrue($result->isAllowed());
		self::assertNull($result->getMessage());

	}//end testDifferentUserMayApprove()

	/**
	 * THE control: the user who prepared the batch CANNOT self-approve it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payment-run-four-eyes/spec.md#scenario-the-preparer-cannot-self-approve
	 */
	public function testPreparerCannotSelfApprove(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([$this->log('create', 'alice')])
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL, $result->getMessage());

	}//end testPreparerCannotSelfApprove()

	/**
	 * The self-approval denial names the remedy and ships in English and Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payment-run-four-eyes/spec.md#scenario-self-approval-denial-message-is-actionable-and-translated
	 */
	public function testSelfApprovalMessageIsActionableAndTranslated(): void {
		$message = FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL;
		self::assertStringContainsString('A different authorised user must approve the batch', $message);

		$root = dirname(__DIR__, 3).'/l10n/source/';
		foreach (['en', 'nl'] as $locale) {
			$decoded   = json_decode((string) file_get_contents($root.$locale.'.json'), true);
			$catalogue = ($decoded['translations'] ?? null);
			self::assertIsArray($catalogue, $locale);
			self::assertArrayHasKey($message, $catalogue, $locale);
			self::assertNotSame('', trim((string) $catalogue[$message]), $locale);
		}

		$nl = json_decode((string) file_get_contents($root.'nl.json'), true);
		self::assertNotSame($message, $nl['translations'][$message]);

	}//end testSelfApprovalMessageIsActionableAndTranslated()

	/**
	 * A user who MODIFIED the draft (not just created it) also cannot approve.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payment-run-four-eyes/spec.md#scenario-a-user-who-modified-the-draft-cannot-approve-it
	 */
	public function testDraftModifierCannotApprove(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning(
				[
					$this->log('create', 'alice'),
					$this->log('update', 'bob'),
				]
			)
		);

		// Bob edited the draft, so bob cannot approve it either.
		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'bob');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL, $result->getMessage());

	}//end testDraftModifierCannotApprove()

	/**
	 * A third party who never touched the draft may approve it.
	 *
	 * @return void
	 */
	public function testUninvolvedControllerMayApprove(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning(
				[
					$this->log('create', 'alice'),
					$this->log('update', 'bob'),
				]
			)
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'carol');

		self::assertTrue($result->isAllowed());

	}//end testUninvolvedControllerMayApprove()

	/**
	 * No `create` actor in the audit trail => preparer indeterminate => BLOCK.
	 *
	 * @return void
	 */
	public function testIndeterminatePreparerIsBlocked(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([$this->log('update', 'bob')])
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'carol');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_INDETERMINATE, $result->getMessage());

	}//end testIndeterminatePreparerIsBlocked()

	/**
	 * An empty audit trail (no rows at all) fails closed.
	 *
	 * @return void
	 */
	public function testEmptyAuditTrailIsBlocked(): void {
		$this->container->method('get')->willReturn($this->objectServiceReturning([]));

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'carol');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_INDETERMINATE, $result->getMessage());

	}//end testEmptyAuditTrailIsBlocked()

	/**
	 * A `create` row whose actor is unknown (empty user) fails closed.
	 *
	 * @return void
	 */
	public function testCreateWithoutKnownActorIsBlocked(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([$this->log('create', '')])
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'carol');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_INDETERMINATE, $result->getMessage());

	}//end testCreateWithoutKnownActorIsBlocked()

	/**
	 * An unknown approver identity is blocked BEFORE any audit read.
	 *
	 * @return void
	 */
	public function testMissingApproverIsBlockedWithoutAuditRead(): void {
		$this->container->expects($this->never())->method('get');

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', '');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_NO_APPROVER, $result->getMessage());

	}//end testMissingApproverIsBlockedWithoutAuditRead()

	/**
	 * An unidentifiable batch (no id) is blocked BEFORE any audit read.
	 *
	 * @return void
	 */
	public function testMissingObjectIdIsBlockedWithoutAuditRead(): void {
		$this->container->expects($this->never())->method('get');

		$result = $this->guard->check([], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_NO_OBJECT, $result->getMessage());

	}//end testMissingObjectIdIsBlockedWithoutAuditRead()

	/**
	 * A thrown audit-trail read fails closed (denies), never passes.
	 *
	 * @return void
	 */
	public function testAuditReadFailureFailsClosed(): void {
		$throwing = new class {

			/**
			 * @param string $uuid Object uuid.
			 * @param array<mixed> $filters Ignored.
			 * @param bool $_rbac Ignored.
			 * @param bool $_multitenancy Ignored.
			 *
			 * @return array<int, mixed>
			 */
			public function getLogs(string $uuid, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('audit backend unavailable');
			}
		};
		$this->container->method('get')->willReturn($throwing);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_INDETERMINATE, $result->getMessage());

	}//end testAuditReadFailureFailsClosed()

	/**
	 * The `@self` envelope id is honoured when top-level id is absent.
	 *
	 * @return void
	 */
	public function testSelfEnvelopeIdIsResolved(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([$this->log('create', 'alice')])
		);

		$result = $this->guard->check(['@self' => ['id' => 'pr-9']], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL, $result->getMessage());

	}//end testSelfEnvelopeIdIsResolved()

	/**
	 * Array-shaped audit rows (jsonSerialize shape) are also honoured.
	 *
	 * @return void
	 */
	public function testArrayShapedLogsAreHonoured(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([['action' => 'create', 'user' => 'alice']])
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL, $result->getMessage());

	}//end testArrayShapedLogsAreHonoured()

	/**
	 * Audit rows whose getters are magic, as on OpenRegister's `AuditTrail`
	 * entity (Nextcloud's `Entity::__call`, declared only as `@method`), name
	 * their actor: `method_exists()` is false for them, so reading the getter
	 * must not depend on it. Live, every approve failed closed as
	 * "preparer could not be determined" before this.
	 *
	 * @spec openspec/specs/payment-run-four-eyes/spec.md
	 *
	 * @return void
	 */
	public function testMagicGetterLogsAreHonoured(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning(logs: [$this->magicLog(action: 'create', user: 'alice')])
		);

		$selfApproval = $this->guard->check(['id' => 'pr-1'], 'approve', 'alice');
		self::assertFalse(condition: $selfApproval->isAllowed());
		self::assertSame(expected: FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL, actual: $selfApproval->getMessage());

		$otherApprover = $this->guard->check(['id' => 'pr-1'], 'approve', 'bob');
		self::assertTrue(condition: $otherApprover->isAllowed());

	}//end testMagicGetterLogsAreHonoured()

	/**
	 * One audit-trail row whose getters exist only through `__call`, like a
	 * Nextcloud `Entity`.
	 *
	 * @param string $action The audit action.
	 * @param string $user   The actor uid.
	 *
	 * @return object
	 */
	private function magicLog(string $action, string $user): object {
		return new class($action, $user) {
			/**
			 * @param string $action The audit action.
			 * @param string $user   The actor uid.
			 */
			public function __construct(
				private string $action,
				private string $user,
			) {
			}

			/**
			 * Answer getAction() / getUser() the way Entity::__call does.
			 *
			 * @param string       $name      The method called.
			 * @param array<mixed> $arguments Its arguments.
			 *
			 * @return string|null
			 */
			public function __call(string $name, array $arguments): ?string {
				return match ($name) {
					'getAction' => $this->action,
					'getUser' => $this->user,
					default => null,
				};
			}
		};

	}//end magicLog()

	/**
	 * A non-string object id is unresolvable and denies without an audit read.
	 *
	 * @return void
	 */
	public function testNonStringObjectIdIsBlockedWithoutAuditRead(): void {
		$this->container->expects($this->never())->method('get');

		$result = $this->guard->check(['id' => 42], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_NO_OBJECT, $result->getMessage());

	}//end testNonStringObjectIdIsBlockedWithoutAuditRead()

	/**
	 * A create row whose user is not a string has no determinable actor (fail-closed).
	 *
	 * @return void
	 */
	public function testNonStringCreateActorIsIndeterminate(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceReturning([['action' => 'create', 'user' => 7]])
		);

		$result = $this->guard->check(['id' => 'pr-1'], 'approve', 'alice');

		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesPaymentRunGuard::MESSAGE_INDETERMINATE, $result->getMessage());

	}//end testNonStringCreateActorIsIndeterminate()
}
