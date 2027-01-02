<?php

/**
 * Unit tests for DepreciationRunJob.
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
 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Shillinq\BackgroundJob\DepreciationRunJob;
use OCA\Shillinq\Kernel\Contracts\DepreciationRunInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The daily depreciation job hands the pass today's date and logs the outcome.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DepreciationRunJobTest extends TestCase {

	/**
	 * The clock.
	 *
	 * @var ITimeFactory&Stub
	 */
	private ITimeFactory&Stub $time;

	/**
	 * The depreciation pass.
	 *
	 * @var DepreciationRunInterface&MockObject
	 */
	private DepreciationRunInterface&MockObject $pass;

	/**
	 * The log.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->time   = $this->createStub(ITimeFactory::class);
		$this->pass   = $this->createMock(DepreciationRunInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->time->method('getTime')->willReturn(1767225600);

	}//end setUp()

	/**
	 * Build the job under test.
	 *
	 * @return DepreciationRunJob
	 */
	private function job(): DepreciationRunJob {
		return new DepreciationRunJob(time: $this->time, pass: $this->pass, logger: $this->logger);

	}//end job()

	/**
	 * Run the job's protected run() the way the job runner does.
	 *
	 * @return void
	 */
	private function runJob(): void {
		$run = new ReflectionMethod(DepreciationRunJob::class, 'run');
		$run->invoke($this->job(), null);

	}//end runJob()

	/**
	 * The job runs once a day and not in parallel.
	 *
	 * @return void
	 */
	public function testItIsScheduledOncePerDayWithoutParallelRuns(): void {
		$job = $this->job();

		$this->assertSame(expected: 86400, actual: $job->getInterval());
		$this->assertFalse(condition: $job->getAllowParallelRuns());

	}//end testItIsScheduledOncePerDayWithoutParallelRuns()

	/**
	 * The pass gets the date of the clock and its counts are logged.
	 *
	 * @return void
	 */
	public function testThePassGetsTodayAndItsCountsAreLogged(): void {
		$counts = ['posted' => 3, 'skipped' => 1];
		$this->pass->expects($this->once())->method('run')->with(
			$this->callback(static fn (DateTimeImmutable $today): bool => $today->format('Y-m-d') === '2026-01-01')
		)->willReturn($counts);
		$this->logger->expects($this->once())->method('info')->with('DepreciationRunJob: pass done', $counts);
		$this->logger->expects($this->never())->method('error');

		$this->runJob();

	}//end testThePassGetsTodayAndItsCountsAreLogged()

	/**
	 * A failing pass is logged and does not stop the job runner.
	 *
	 * @return void
	 */
	public function testAFailingPassIsLoggedAndNotRethrown(): void {
		$this->pass->method('run')->willThrowException(new RuntimeException('ledger locked'));
		$this->logger->expects($this->once())->method('error')->with(
			'DepreciationRunJob: pass failed',
			['exception' => 'ledger locked']
		);
		$this->logger->expects($this->never())->method('info');

		$this->runJob();

	}//end testAFailingPassIsLoggedAndNotRethrown()
}//end class
