<?php

/**
 * Tail coverage for SubjectCostController's admin check.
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

use OCA\Shillinq\Controller\SubjectCostController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\SubjectCostServiceInterface;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a session user the caller is never treated as a Nextcloud admin:
 * the group manager is not asked and the scope stays the caller's memberships.
 */
#[CoversClass(\OCA\Shillinq\Controller\SubjectCostController::class)]
#[UsesClass(\OCA\Shillinq\Controller\SubjectCostQuery::class)]
final class SubjectCostControllerCoverageTailTest extends TestCase {

	/**
	 * No session user: not an admin, scoped to the accessible administrations.
	 *
	 * @return void
	 */
	public function testNoSessionUserIsNotAnAdmin(): void {
		$request = $this->createMock(IRequest::class);
		$params = ['subjectApp' => 'dossiq', 'subjectId' => 'case-9'];
		$request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default)
		);
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('currentUserId')->willReturn('alice');
		$context->method('accessibleAdministrationIds')->willReturn(['adm-3']);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects(self::never())->method('isAdmin');
		$costs = $this->createMock(SubjectCostServiceInterface::class);
		$costs->expects(self::once())
			->method('costFor')
			->with('dossiq', 'case-9', ['adm-3'], '')
			->willReturn(['hours' => 1.0, 'costCents' => 5000, 'complete' => true]);

		$controller = new SubjectCostController(
			request: $request,
			costs: $costs,
			context: $context,
			userSession: $session,
			groupManager: $groups,
			logger: $this->createMock(LoggerInterface::class),
		);
		$response = $controller->index();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(5000, $response->getData()['costCents']);
	}//end testNoSessionUserIsNotAnAdmin()
}//end class
