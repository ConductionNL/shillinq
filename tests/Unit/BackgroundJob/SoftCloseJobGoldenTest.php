<?php

/**
 * Golden tests for SoftCloseJob: the administration query, one run per administration and log lines.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-soft-close-flux/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\BackgroundJob\SoftCloseJob;
use OCA\Shillinq\Service\SoftCloseSwingCheck;
use OCA\Shillinq\Service\SoftCloseExecutor;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Pins one nightly run: what is read, which administrations are closed, and what is logged.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class SoftCloseJobGoldenTest extends TestCase {

	/**
	 * Recorded calls in order.
	 *
	 * @var array<int,array<int,mixed>>
	 */
	public array $calls = [];

	/**
	 * Run the job once.
	 *
	 * @param array|\Throwable           $administrations findAll()'s answer, or a Throwable it throws.
	 * @param array<string,\Throwable>  $failures        Executor failures per administration id.
	 *
	 * @return void
	 */
	private function runJob(array|\Throwable $administrations, array $failures=[]): void {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnCallback(
			function (string|int $register) use ($store): ObjectServiceInterface {
				$this->calls[] = ['setRegister', $register];
				return $store;
			}
		);
		$store->method('setSchema')->willReturnCallback(
			function (string|int $schema) use ($store): ObjectServiceInterface {
				$this->calls[] = ['setSchema', $schema];
				return $store;
			}
		);
		$store->method('findAll')->willReturnCallback(
			function (array $params=[]) use ($administrations): array {
				$this->calls[] = ['findAll', $params];
				if ($administrations instanceof \Throwable) {
					throw $administrations;
				}

				return $administrations;
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$executor = $this->createMock(SoftCloseExecutor::class);
		$executor->method('execute')->willReturnCallback(
			function (string $administrationId, string $periodId, DateTimeImmutable $asOf) use ($failures): array {
				$this->calls[] = ['execute', $administrationId, $periodId];
				if (isset($failures[$administrationId]) === true) {
					throw $failures[$administrationId];
				}

				return ['status' => 'ok-' . $administrationId, 'postingCount' => strlen($administrationId), 'extra' => 1];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context=[]) use ($level): void {
					$this->calls[] = [$level, $message, $context];
				}
			);
		}

		// The statuses above are not 'completed', so the swing check never runs here.
		$swingCheck = $this->createMock(SoftCloseSwingCheck::class);
		$swingCheck->expects($this->never())->method('run');
		$job    = new SoftCloseJob($this->createMock(ITimeFactory::class), $executor, $store, $appConfig, $logger, $swingCheck);
		$method = new ReflectionMethod(SoftCloseJob::class, 'runAsJob');
		$method->setAccessible(true);
		$method->invoke($job, null);
	}//end runJob()

	/**
	 * Each active administration with an id is closed for the current month; a failure does not stop the rest.
	 *
	 * @return void
	 */
	public function testClosesEachAdministration(): void {
		$entity = new \stdClass();
		$entity->administrationId = 'a3';
		$administrations = ['k' => ['id' => 'a1'], ['administrationId' => 'a2'], $entity, ['name' => 'no id'], ['id' => '', 'administrationId' => 'a4']];
		$this->runJob(administrations: $administrations, failures: ['a2' => new \RuntimeException('locked')]);
		$period = (new DateTimeImmutable())->format('Y-m');
		self::assertSame(
			expected: [
				['setRegister', 'shillinq'],
				['setSchema', 'Administration'],
				['findAll', ['filters' => ['lifecycleState' => 'active']]],
				['execute', 'a1', $period],
				[
					'info',
					'SoftCloseJob: soft-close run completed',
					['administrationId' => 'a1', 'periodId' => $period, 'status' => 'ok-a1', 'postingCount' => 2,
				]],
				['execute', 'a2', $period],
				['error', 'SoftCloseJob: soft-close run failed', ['administrationId' => 'a2', 'periodId' => $period, 'exception' => 'locked']],
				['execute', 'a3', $period],
				[
					'info',
					'SoftCloseJob: soft-close run completed',
					['administrationId' => 'a3', 'periodId' => $period, 'status' => 'ok-a3', 'postingCount' => 2,
				]],
			],
			actual: $this->calls
		);
	}//end testClosesEachAdministration()

	/**
	 * A failing lookup logs the enumeration error and closes nothing.
	 *
	 * @return void
	 */
	public function testNothingToClose(): void {
		$this->runJob(administrations: new \RuntimeException('db'));
		self::assertSame(expected: ['error', 'SoftCloseJob: failed to enumerate administrations', ['exception' => 'db']], actual: end($this->calls));
	}//end testNothingToClose()

	// phpcs:enable CustomSniffs.Functions.NamedParameters
}//end class
