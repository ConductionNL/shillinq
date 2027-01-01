<?php

/**
 * Unit tests for LedgerPostingRegistration.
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
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\LedgerPostingRegistration;
use OCA\Shillinq\Lifecycle\RegisterRequiresGuardAdapter;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that every posting guard tag is registered as a guard adapter.
 */
#[CoversClass(LedgerPostingRegistration::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\RegisterRequiresGuardAdapter::class)]
class LedgerPostingRegistrationTest extends TestCase {

	/**
	 * Every entry names a guard class that has the guarded method.
	 *
	 * @return void
	 */
	public function testEveryGuardEntryPointsAtARealMethod(): void {
		foreach (LedgerPostingRegistration::GUARDS as $tag => [$guardClass, $method, $denyMessage]) {
			self::assertSame(expected: $guardClass.'::'.$method, actual: $tag);
			self::assertTrue(condition: method_exists($guardClass, $method), message: $tag);
			self::assertNotSame(expected: '', actual: $denyMessage, message: $tag);
		}
	}//end testEveryGuardEntryPointsAtARealMethod()

	/**
	 * One service is registered per tag, and each builds an adapter on its guard.
	 *
	 * @return void
	 */
	public function testRegisterAddsOneAdapterFactoryPerGuardTag(): void {
		$factories = [];
		$context   = $this->createStub(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new LedgerPostingRegistration())->register(context: $context);

		self::assertSame(expected: array_keys(LedgerPostingRegistration::GUARDS), actual: array_keys($factories));

		$logger    = $this->createStub(LoggerInterface::class);
		$requested = [];
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$requested, $logger): object {
				$requested[] = $id;
				if ($id === LoggerInterface::class) {
					return $logger;
				}

				return new \stdClass();
			}
		);

		$tag = 'OCA\Shillinq\Lifecycle\JournalEntryGuard::canPost';
		self::assertInstanceOf(expected: RegisterRequiresGuardAdapter::class, actual: $factories[$tag]($container));
		self::assertSame(
			expected: ['OCA\Shillinq\Lifecycle\JournalEntryGuard', LoggerInterface::class],
			actual: $requested
		);
	}//end testRegisterAddsOneAdapterFactoryPerGuardTag()
}//end class
