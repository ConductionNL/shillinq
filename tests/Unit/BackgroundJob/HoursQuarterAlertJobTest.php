<?php

/**
 * Tests for HoursQuarterAlertJob: it runs the alert run for today as the
 * system, once a day, and is registered.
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\HoursQuarterAlertJob;
use OCA\Shillinq\Service\HoursQuarterAlertRun;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(HoursQuarterAlertJob::class)]
final class HoursQuarterAlertJobTest extends TestCase {

	/**
	 * 30 September 2026, 12:00 UTC.
	 */
	private const NOW = 1790769600;

	/**
	 * A job at NOW over the given run and log.
	 *
	 * @param HoursQuarterAlertRun $alertRun The run
	 * @param LoggerInterface      $logger   The log
	 * @param object               $system   The system context
	 *
	 * @return HoursQuarterAlertJob
	 */
	private function job(HoursQuarterAlertRun $alertRun, LoggerInterface $logger, object $system): HoursQuarterAlertJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($system);
		return new HoursQuarterAlertJob(time: $time, alertRun: $alertRun, container: $container, logger: $logger);

	}//end job()

	/**
	 * A system context that counts its runs.
	 *
	 * @return object
	 */
	private static function system(): object {
		return new class {
			public int $runs = 0;

			public function runAsSystem(callable $work): void {
				$this->runs++;
				$work();
			}
		};

	}//end system()

	/**
	 * The job runs today's alerts as the system, once a day.
	 *
	 * @return void
	 */
	public function testTheJobRunsTodaysAlertsAsTheSystem(): void {
		$alertRun = $this->createMock(HoursQuarterAlertRun::class);
		$alertRun->expects($this->once())->method('run')->with('2026-09-30')->willReturn(['years' => 1, 'saved' => 2, 'alreadySaved' => 0]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('HoursQuarterAlertJob: run done', ['years' => 1, 'saved' => 2, 'alreadySaved' => 0]);
		$logger->expects($this->never())->method('error');
		$system = self::system();

		$job = $this->job($alertRun, $logger, $system);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);

		$this->assertSame(1, $system->runs);
		$this->assertSame(86400, $job->getInterval());
		$this->assertFalse($job->isTimeSensitive());
		$this->assertFalse($job->getAllowParallelRuns());

	}//end testTheJobRunsTodaysAlertsAsTheSystem()

	/**
	 * A failing run is logged as one error.
	 *
	 * @return void
	 */
	public function testAFailingRunIsOneError(): void {
		$alertRun = $this->createMock(HoursQuarterAlertRun::class);
		$alertRun->method('run')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('HoursQuarterAlertJob: run failed', ['exception' => 'store down']);
		$logger->expects($this->never())->method('info');

		$job = $this->job($alertRun, $logger, self::system());
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);

	}//end testAFailingRunIsOneError()

	/**
	 * The job is registered in appinfo/info.xml.
	 *
	 * @return void
	 */
	public function testTheJobIsRegistered(): void {
		$info = simplexml_load_file(__DIR__ . '/../../../appinfo/info.xml');
		$jobs = array_map('strval', iterator_to_array($info->{'background-jobs'}->job, false));

		$this->assertContains(needle: HoursQuarterAlertJob::class, haystack: $jobs);

	}//end testTheJobIsRegistered()
}//end class
