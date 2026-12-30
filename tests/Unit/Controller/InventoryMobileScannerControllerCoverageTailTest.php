<?php

/**
 * Tail coverage for InventoryMobileScannerController's role resolution.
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

use OCA\Shillinq\Controller\InventoryMobileScannerController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\InventoryMobileScannerServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Roles are resolved from the live session: when it no longer has a user the
 * upload is handed to the scanner with no roles at all (fail-closed).
 */
#[CoversClass(\OCA\Shillinq\Controller\InventoryMobileScannerController::class)]
#[UsesClass(\OCA\Shillinq\Controller\ScannerUpload::class)]
final class InventoryMobileScannerControllerCoverageTailTest extends TestCase {

	/**
	 * A session without user at role resolution yields an empty role list.
	 *
	 * @return void
	 */
	public function testNoSessionUserAtRoleResolutionGrantsNoRoles(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('carol');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects(self::never())->method('isAdmin');
		$groups->expects(self::never())->method('getUserGroupIds');
		$request = $this->createMock(IRequest::class);
		$operations = [['transactionId' => 'tx-1', 'type' => 'count']];
		$request->method('getParam')->with('operations')->willReturn($operations);
		$admin = $this->createMock(AdministrationContextServiceInterface::class);
		$admin->method('buildContext')->willReturn(['activeAdministrationId' => 'adm-2']);
		$scanner = $this->createMock(InventoryMobileScannerServiceInterface::class);
		$scanner->expects(self::once())
			->method('uploadOperations')
			->with($operations, 'carol', [], 'adm-2')
			->willReturn(['results' => [['transactionId' => 'tx-1', 'status' => 'rejected']], 'serverTimestamp' => 'T']);

		$controller = new InventoryMobileScannerController(
			$request,
			$session,
			$groups,
			$this->createMock(RegisterLocationInterface::class),
			$admin,
			$scanner,
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class),
		);
		$response = $controller->uploadOperations();

		self::assertSame(200, $response->getStatus());
		self::assertSame(
			['results' => [['transactionId' => 'tx-1', 'status' => 'rejected']], 'serverTimestamp' => 'T'],
			$response->getData()
		);
	}//end testNoSessionUserAtRoleResolutionGrantsNoRoles()
}//end class
