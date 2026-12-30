<?php

/**
 * Tail coverage for ConfirmationApiController::resend() authorisation.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Controller\ConfirmationApiController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ConfirmationTokenServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Contracts\TokenConfirmationRunnerInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * When the acting user is gone by the time the appointment is authorised,
 * the resend is forbidden (fail-closed) and no token is issued.
 */
#[CoversClass(\OCA\Shillinq\Controller\ConfirmationApiController::class)]
final class ConfirmationApiControllerCoverageTailTest extends TestCase {

	/**
	 * A vanished current user at the authorisation step is a 403.
	 *
	 * @return void
	 */
	public function testAVanishedUserAtAuthorisationIsForbidden(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->expects(self::once())->method('setSchema')->with('Appointment')->willReturnSelf();
		$objects->method('findAll')->willReturn([['appointmentId' => 'apt-1', 'customerUserId' => 'alice', 'administrationId' => 'adm-1']]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('isOpenRegisterAvailable')->willReturn(true);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('currentUserId')->willReturnOnConsecutiveCalls('alice', null);
		$context->expects(self::never())->method('canAccess');
		$tokens = $this->createMock(ConfirmationTokenServiceInterface::class);
		$tokens->expects(self::never())->method(self::anything());

		$controller = new ConfirmationApiController(
			$this->createMock(IRequest::class),
			$container,
			$location,
			$context,
			$tokens,
			$this->createMock(ITimeFactory::class),
			$this->createMock(IThrottler::class),
			$this->createMock(TokenConfirmationRunnerInterface::class),
			$this->createMock(LoggerInterface::class),
		);
		$response = $controller->resend(' apt-1 ');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'Forbidden'], $response->getData());
	}//end testAVanishedUserAtAuthorisationIsForbidden()
}//end class
