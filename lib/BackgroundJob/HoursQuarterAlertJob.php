<?php

/**
 * Hours Quarter Alert Job
 *
 * Runs once a day and, on the four quarter-end dates, saves the quarter-end
 * and forecast-shortfall alerts of the hours criterion
 * (zzp-urencriterium-tracker, REQ-URC-003). The work runs inside
 * OpenRegister's system context: a job has no user session.
 *
 * @category BackgroundJob
 * @package  OCA\Shillinq\BackgroundJob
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

namespace OCA\Shillinq\BackgroundJob;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Shillinq\BackgroundJob\Support\RunsJobAsSystem;
use OCA\Shillinq\Service\HoursQuarterAlertRun;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves the quarter-end hours alerts once a day.
 *
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
 */
class HoursQuarterAlertJob extends TimedJob {
	use RunsJobAsSystem;

	/**
	 * Once a day.
	 */
	private const INTERVAL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory         $time      The clock.
	 * @param HoursQuarterAlertRun $alertRun  Saves the alerts of a day.
	 * @param ContainerInterface   $container For OpenRegister's system context.
	 * @param LoggerInterface      $logger    The log.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly HoursQuarterAlertRun $alertRun,
		// @phpstan-ignore property.onlyWritten (read by the RunsJobAsSystem trait, which a diff-scoped run does not analyse)
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(allow: false);

	}//end __construct()

	/**
	 * Saves today's alerts; on any other day than a quarter end nothing is saved.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is TimedJob's.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	protected function run($argument): void {
		$today = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
		$this->asSystem(
			work: function () use ($today): void {
				try {
					$counts = $this->alertRun->run(today: $today);
					$this->logger->info('HoursQuarterAlertJob: run done', $counts);
				} catch (Throwable $e) {
					$this->logger->error('HoursQuarterAlertJob: run failed', ['exception' => $e->getMessage()]);
				}
			}
		);

	}//end run()
}//end class
