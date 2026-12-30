<?php

/**
 * Tail coverage for InventoryScanController's per-operation role re-check.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\InventoryScanController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\InventoryScanServiceInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The role is re-checked against the live session for every operation: when
 * the session no longer has a user, the operation is refused (fail-closed),
 * without consulting the group manager or applying anything.
 */
#[CoversClass(\OCA\Shillinq\Controller\InventoryScanController::class)]
#[UsesClass(\OCA\Shillinq\Controller\ScanActor::class)]
final class InventoryScanControllerCoverageTailTest extends TestCase {

	/**
	 * A session that loses its user mid-batch refuses the operation.
	 *
	 * @return void
	 */
	public function testASessionWithoutUserAtTheRoleCheckIsRefused(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects(self::never())->method('isAdmin');
		$groups->expects(self::never())->method('isInGroup');
		$scan = $this->createMock(InventoryScanServiceInterface::class);
		$scan->expects(self::never())->method('applyOperation');
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('canAccess')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('info')->with(
			'InventoryScanController: permission denied for operation',
			['user' => 'bob', 'type' => 'count', 'transactionId' => 'tx-1']
		);

		$controller = new InventoryScanController($this->createMock(IRequest::class), $session, $groups, $scan, $context, $logger);
		$response = $controller->scan([['transactionId' => 'tx-1', 'type' => 'count']], 'adm-1');

		self::assertSame(200, $response->getStatus());
		self::assertSame(
			[['transactionId' => 'tx-1', 'status' => 'rejected', 'message' => 'You do not have permission to perform a count operation.']],
			$response->getData()['results']
		);
	}//end testASessionWithoutUserAtTheRoleCheckIsRefused()

	/**
	 * A non-admin asking for a type without a role group holds no role and the
	 * group manager is not asked for membership. scan() rejects unknown types
	 * before the role check, so the private guard is called directly.
	 *
	 * @return void
	 */
	public function testATypeWithoutRoleGroupGrantsNoRole(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects(self::once())->method('isAdmin')->with('bob')->willReturn(false);
		$groups->expects(self::never())->method('isInGroup');

		$controller = new InventoryScanController(
			$this->createMock(IRequest::class),
			$session,
			$groups,
			$this->createMock(InventoryScanServiceInterface::class),
			$this->createMock(AdministrationContextServiceInterface::class),
			$this->createMock(LoggerInterface::class)
		);
		$method = new \ReflectionMethod($controller, 'userHasRole');

		self::assertFalse($method->invoke($controller, 'bob', 'teleport'));
	}//end testATypeWithoutRoleGroupGrantsNoRole()
}//end class
