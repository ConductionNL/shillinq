<?php

/**
 * Unit tests for PeriodCloseController when the session ends mid-request.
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PeriodCloseController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PeriodCloseAssistantServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PeriodCloseServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The entry check sees a user, but the actor resolution reads the session
 * again; when the user is gone by then the request is answered 401 and the
 * service is never asked to change the period.
 */
#[CoversClass(\OCA\Shillinq\Controller\PeriodCloseController::class)]
final class PeriodCloseControllerSessionTailTest extends TestCase {

	/**
	 * A close whose session ends after the entry check is refused 401.
	 *
	 * @return void
	 */
	public function testASessionThatEndsBeforeTheActorIsResolvedIsRefused401(): void {
		$session = $this->createMock(IUserSession::class);
		$session->expects($this->exactly(2))->method('getUser')
			->willReturnOnConsecutiveCalls($this->createMock(IUser::class), null);
		$service = $this->createMock(PeriodCloseServiceInterface::class);
		$service->expects($this->never())->method('closePeriod');
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->expects($this->never())->method('canAccess');

		$controller = new PeriodCloseController(
			request: $this->createMock(IRequest::class),
			periodCloseService: $service,
			assistantService: $this->createMock(PeriodCloseAssistantServiceInterface::class),
			context: $context,
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
		);

		$response = $controller->close('2026-11');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testASessionThatEndsBeforeTheActorIsResolvedIsRefused401()
}//end class
