<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Security;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use OCA\Shillinq\Lifecycle\SupplierInvoiceExceptionApprovalGuard;
use OCA\Shillinq\Lifecycle\SupplierInvoicePayGuard;
use OCA\Shillinq\Listener\PurchaseOrderDecisionLockListener;
use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCA\Shillinq\Service\ServerWriteAuthority;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Tests\Support\LegacyObjectArgs;

/**
 * Purchase order and supplier invoice approvals only happen through their services.
 */
final class PurchasingGuardsTest extends TestCase {

	private const PO = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

	private const SIGNED = ['decision' => 'approved', 'decidedAt' => '2026-10-21T10:00:00Z', 'userId' => 'ann'];

	public function testInvoiceLeavesExceptionOnlyUnderTheAcceptanceGrant(): void {
		$authority = new ServerWriteAuthority();
		$guard = new SupplierInvoiceExceptionApprovalGuard($authority, $this->createStub(SupplierInvoiceChecksInterface::class));
		self::assertFalse($guard->check(['id' => 'inv-1'], 'approveException', 'mallory')->isAllowed());
		self::assertTrue($authority->during(
			SupplierInvoiceExceptionApprovalGuard::PURPOSE,
			'inv-1',
			fn () => $guard->check(['id' => 'inv-1'], 'approveException', 'ann')
		)->isAllowed());
		self::assertFalse($authority->during(
			SupplierInvoiceExceptionApprovalGuard::PURPOSE,
			'inv-2',
			fn () => $guard->check(['id' => 'inv-1'], 'approveException', 'ann')
		)->isAllowed());
	}

	/**
	 * @param array<int, array<string, mixed>> $apRows
	 */
	private function payGuard(array $apRows): SupplierInvoicePayGuard {
		$objectService = new class($apRows) {
			public function __construct(private array $rows) {
			}
			public function setRegister($r): self {
				return $this;
			}
			public function setSchema($s): self {
				return $this;
			}
			public function find(string $id, ...$named): ObjectEntity {
				$named = LegacyObjectArgs::flatten(args: $named);
				foreach ($this->rows as $row) {
					if ($row['id'] === $id) {
						$entity = new ObjectEntity();
						$entity->setRegister('shillinq');
						$entity->setSchema('APTransaction');
						$entity->setObject($row + ['administrationId' => 'adm-1', 'supplierInvoiceId' => 'inv-1']);
						return $entity;
					}
				}
				throw new \RuntimeException('DoesNotExist');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$schemas = $this->createMock(ListenerSchemaResolver::class);
		$schemas->method('matchesRegisterAndSchema')->willReturn(true);
		return new SupplierInvoicePayGuard($container, $settings, $this->createMock(LoggerInterface::class), $schemas);
	}

	public function testInvoiceIsPaidOnlyWhenItsApTransactionIsPaid(): void {
		$guard = $this->payGuard([['id' => 'ap-paid', 'state' => 'paid'], ['id' => 'ap-open', 'state' => 'issued']]);
		self::assertTrue($guard->check(['id' => 'inv-1', 'apTransactionId' => 'ap-paid', 'administrationId' => 'adm-1'], 'pay', 'ann')->isAllowed());
		self::assertFalse($guard->check(['id' => 'inv-1', 'apTransactionId' => 'ap-open', 'administrationId' => 'adm-1'], 'pay', 'ann')->isAllowed());
		self::assertFalse($guard->check(['id' => 'inv-2', 'apTransactionId' => 'ap-paid', 'administrationId' => 'adm-1'], 'pay', 'ann')->isAllowed());
		self::assertFalse($guard->check(['apTransactionId' => 'ap-missing'], 'pay', 'ann')->isAllowed());
		self::assertFalse($guard->check([], 'pay', 'ann')->isAllowed());
	}

	private function chainListener(bool $withUser = true): PurchaseOrderDecisionLockListener {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('matchesSchema')->willReturn(true);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($withUser === true ? $this->createMock(IUser::class) : null);
		return new PurchaseOrderDecisionLockListener($resolver, $session);
	}

	private function po(array $chain): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid(self::PO);
		$entity->setObject(['approvalChain' => $chain]);
		return $entity;
	}

	public function testCreatingAnOrderWithAnyChainIsRefused(): void {
		foreach ([[self::SIGNED], [['decision' => 'pending', 'userId' => '']]] as $chain) {
			$event = new ObjectCreatingEvent($this->po($chain));
			$this->chainListener()->handle($event);
			self::assertSame(['message' => PurchaseOrderDecisionLockListener::MESSAGE, 'field' => 'approvalChain'], $event->getErrors());
		}

		$event = new ObjectCreatingEvent($this->po([]));
		$this->chainListener()->handle($event);
		self::assertSame([], $event->getErrors());

		$event = new ObjectCreatingEvent($this->po([self::SIGNED]));
		$this->chainListener(withUser: false)->handle($event);
		self::assertSame([], $event->getErrors(), 'a system save is not a user write');
	}

	public function testChangingTheChainHistoryIsRefusedEvenUnderTheOldGrant(): void {
		$event = new ObjectUpdatingEvent($this->po([self::SIGNED]), $this->po([['decision' => 'pending']]));
		$this->chainListener()->handle($event);
		self::assertSame(PurchaseOrderDecisionLockListener::MESSAGE, $event->getErrors()['message'] ?? null);

		$event = new ObjectUpdatingEvent($this->po([self::SIGNED]), $this->po([['decision' => 'pending']]));
		(new ServerWriteAuthority())->during('purchase-order-approval', self::PO, fn () => $this->chainListener()->handle($event));
		self::assertNotSame([], $event->getErrors(), 'no grant opens the history any more');

		$event = new ObjectUpdatingEvent($this->po([['decision' => 'pending']]), $this->po([['decision' => 'pending']]));
		$this->chainListener()->handle($event);
		self::assertSame([], $event->getErrors());
	}
}
