<?php

/**
 * Unit tests for NotificationController's outer 503 guards.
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

use OCA\Shillinq\Controller\NotificationController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The trigger fetch swallows an OpenRegister failure after logging it; when
 * that log call itself throws, the error escapes the fetch and the endpoint's
 * own guard answers 503 with its own log line instead of a 500.
 *
 * @covers \OCA\Shillinq\Controller\NotificationController
 * @uses \OCA\Shillinq\Util\ObjectIdentifier
 */
final class NotificationControllerLoggerTailTest extends TestCase {

	/**
	 * Messages the logger was handed, in order.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * The controller over an OR whose findAll() fails and a logger that
	 * throws on the fetch-level log line.
	 *
	 * @return NotificationController
	 */
	private function controller(): NotificationController {
		$service = new class {

			/**
			 * @param string $register Register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema Schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @param mixed ...$args The id and options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(mixed ...$args): array {
				return ['id' => 'book-1', 'bookingId' => 'book-1', 'administrationId' => 'adm-1'];
			}

			/**
			 * @param array<string, mixed> $query Query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $query): array {
				throw new RuntimeException('OR down');
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($service);

		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context): void {
				$this->logged[] = $message . '|' . ($context['error'] ?? '');
				if (str_starts_with($message, 'shillinq.notification.fetch-')) {
					throw new RuntimeException('log sink full');
				}
			}
		);

		return new NotificationController(
			$this->createMock(IRequest::class),
			$container,
			$location,
			$session,
			$context,
			$logger,
		);
	}//end controller()

	/**
	 * The admin monitor answers 503 and logs the escaped error.
	 *
	 * @return void
	 */
	public function testAdminMonitorAnswers503WhenTheFetchEscapes(): void {
		$response = $this->controller()->adminMonitor();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['message' => 'Monitor unavailable'], $response->getData());
		$this->assertSame(
			['shillinq.notification.fetch-triggers|OR down', 'shillinq.notification.monitor.fail|log sink full'],
			$this->logged
		);
	}//end testAdminMonitorAnswers503WhenTheFetchEscapes()

	/**
	 * The per-booking list answers 503 and logs the escaped error.
	 *
	 * @return void
	 */
	public function testListForBookingAnswers503WhenTheFetchEscapes(): void {
		$response = $this->controller()->listForBooking('book-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['message' => 'Notification triggers unavailable'], $response->getData());
		$this->assertSame(
			['shillinq.notification.fetch-triggers|OR down', 'shillinq.notification.list.fail|log sink full'],
			$this->logged
		);
	}//end testListForBookingAnswers503WhenTheFetchEscapes()
}//end class
