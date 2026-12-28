<?php

/**
 * Lease Exemption Supersede Job Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Shillinq\BackgroundJob\LeaseExemptionSupersedeJob;
use OCA\Shillinq\Listener\LeaseExemptionSupersedeListener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\NullLogger;

/**
 * The deferred runner hands each buffered policy to the listener and survives a missing listener.
 */
#[CoversClass(LeaseExemptionSupersedeJob::class)]
final class LeaseExemptionSupersedeJobTest extends TestCase {

	/**
	 * A job whose container returns the given listener, or throws when it is null.
	 *
	 * @param object|null $listener The listener the container holds.
	 *
	 * @return LeaseExemptionSupersedeJob
	 */
	private function job(?object $listener): LeaseExemptionSupersedeJob {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($listener === null) {
			$container->method('get')->willThrowException(
				new class ('not bound') extends \RuntimeException implements NotFoundExceptionInterface {
				}
			);
		} else {
			$container->method('get')->willReturn($listener);
		}

		return new LeaseExemptionSupersedeJob(
			container: $container,
			logger: new NullLogger(),
			organisation: $this->createMock(originalClassName: OrganisationService::class),
			userManager: $this->createMock(originalClassName: IUserManager::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			time: $this->createMock(originalClassName: ITimeFactory::class)
		);
	}//end job()

	/**
	 * Each buffered entry reaches the listener.
	 *
	 * @return void
	 */
	public function testEachBufferedEntryIsStamped(): void {
		$listener = $this->createMock(originalClassName: LeaseExemptionSupersedeListener::class);
		$seen     = [];
		$listener->method('runDeferredStamp')->willReturnCallback(
			function (array $entry) use (&$seen): void {
				$seen[] = $entry['policy']['id'];
			}
		);

		$this->job(listener: $listener)->runForTest(
			new DeferredListenerContext(
				userId: 'admin',
				orgUuid: 'org-1',
				entries: [['policy' => ['id' => 'lpe-1']], ['policy' => ['id' => 'lpe-2']]]
			)
		);

		self::assertSame(expected: ['lpe-1', 'lpe-2'], actual: $seen);
	}//end testEachBufferedEntryIsStamped()

	/**
	 * A listener that cannot be resolved drops the batch without an error.
	 *
	 * @return void
	 */
	public function testAMissingListenerDropsTheBatchQuietly(): void {
		$this->job(listener: null)->runForTest(
			new DeferredListenerContext(userId: 'admin', orgUuid: 'org-1', entries: [['policy' => ['id' => 'lpe-1']]])
		);

		$this->addToAssertionCount(count: 1);
	}//end testAMissingListenerDropsTheBatchQuietly()
}//end class
