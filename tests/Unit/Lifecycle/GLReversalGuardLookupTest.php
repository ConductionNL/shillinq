<?php

/**
 * GLReversalGuard: how the linked transaction is looked up, and the fail-closed paths.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Lifecycle\GLReversalGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * The guard reads the linked GLTransaction from the configured register,
 * and denies a void when it is missing or the lookup fails.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\GLReversalGuard::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class GLReversalGuardLookupTest extends TestCase {

	use ForwardsObjectService;

	/**
	 * The calls the object-service stub received.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * A guard over an object service that answers with $rows.
	 *
	 * @param mixed           $rows     What findAll returns.
	 * @param string          $register The configured register.
	 * @param LoggerInterface $logger   The logger.
	 *
	 * @return GLReversalGuard
	 */
	private function guard(mixed $rows, string $register, LoggerInterface $logger): GLReversalGuard {
		$calls   = &$this->calls;
		$service = new class($rows, $calls) {
			/**
			 * @param mixed                         $rows  The answer.
			 * @param array<int, array<int, mixed>> $calls The call log.
			 */
			public function __construct(private mixed $rows, private array &$calls) {
			}

			public function setRegister(string $register): static {
				$this->calls[] = ['setRegister', $register];
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->calls[] = ['setSchema', $schema];
				return $this;
			}

			public function findAll(array $params = []): mixed {
				$this->calls[] = ['findAll', $params];
				return $this->rows;
			}
		};

		$service = $this->forwardTo($service);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('shillinq', 'register', 'shillinq')->willReturn($register);

		return new GLReversalGuard(objectService: $service, appConfig: $appConfig, logger: $logger);

	}//end guard()

	/**
	 * The lookup asks the configured register for exactly the linked id.
	 *
	 * @return void
	 */
	public function testItLooksUpTheLinkedTransactionInTheConfiguredRegister(): void {
		$guard = $this->guard([['id' => 'gl-7', 'state' => 'reversed']], 'finance', $this->createMock(LoggerInterface::class));

		$this->assertTrue($guard->isReversed(['glTransactionId' => ' gl-7 ']));
		$this->assertSame(
			[
				['setRegister', 'finance'],
				['setSchema', 'GLTransaction'],
				['findAll', ['filters' => ['id' => 'gl-7'], 'limit' => 1]],
			],
			$this->calls
		);

	}//end testItLooksUpTheLinkedTransactionInTheConfiguredRegister()

	/**
	 * The linked transaction comes back from OpenRegister as an entity row; its
	 * state is read, so a reversed transaction lets the void through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
	 */
	public function testAReversedTransactionReadAsAnEntityRowAllowsTheVoid(): void {
		$row = new ObjectEntity();
		$row->setObject(['id' => 'gl-7', 'state' => 'reversed']);
		$guard = $this->guard(rows: [$row], register: 'finance', logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertTrue(condition: $guard->isReversed(object: ['glTransactionId' => 'gl-7']));

	}//end testAReversedTransactionReadAsAnEntityRowAllowsTheVoid()

	/**
	 * An empty register setting falls back to the app register.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterSettingFallsBackToShillinq(): void {
		$guard = $this->guard([(object)['state' => 'posted']], '', $this->createMock(LoggerInterface::class));

		$this->assertFalse($guard->isReversed(['glTransactionId' => 'gl-1']));
		$this->assertSame(['setRegister', 'shillinq'], $this->calls[0]);

	}//end testAnEmptyRegisterSettingFallsBackToShillinq()

	/**
	 * A missing transaction denies the void and says which one.
	 *
	 * @return void
	 */
	public function testAMissingTransactionDeniesAndLogs(): void {
		foreach ([[]] as $answer) {
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->once())->method('info')->with(
				'GLReversalGuard: linked GLTransaction not found — denying void',
				['glTransactionId' => 'gl-404']
			);
			$this->assertFalse($this->guard($answer, 'shillinq', $logger)->isReversed(['glTransactionId' => 'gl-404']));
		}

	}//end testAMissingTransactionDeniesAndLogs()

	/**
	 * A failing lookup denies the void and logs the error.
	 *
	 * @return void
	 */
	public function testAFailingLookupDenies(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('findAll')->willThrowException(new \RuntimeException('OpenRegister not installed'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'GLReversalGuard: isReversed check failed — denying void (fail-closed)',
			['exception' => 'OpenRegister not installed']
		);
		$guard = new GLReversalGuard(objectService: $service, appConfig: $this->createMock(IAppConfig::class), logger: $logger);

		$this->assertFalse($guard->isReversed(['glTransactionId' => 'gl-1']));

	}//end testAFailingLookupDenies()

	/**
	 * Without a link nothing is looked up.
	 *
	 * @return void
	 */
	public function testNoLinkDeniesWithoutALookup(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects($this->never())->method('findAll');
		$guard = new GLReversalGuard(objectService: $service, appConfig: $this->createMock(IAppConfig::class), logger: $this->createMock(LoggerInterface::class));

		$this->assertFalse($guard->isReversed(['glTransactionId' => '  ']));
		$this->assertFalse($guard->isReversed([]));

	}//end testNoLinkDeniesWithoutALookup()
}//end class
