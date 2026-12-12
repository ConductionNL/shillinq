<?php

/**
 * Treasury Position Series
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The daily treasury position (schatkistbankieren) of one administration as a
 * line the Treasury position dashboard draws, with the threshold amount
 * (drempelbedrag) as the reference line beside it. The positions are the
 * `SchatkistPosition` records the app already keeps per business day; this
 * class only reads and orders them, it computes no position of its own.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateInterval;
use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Reads one administration's daily treasury positions for the dashboard chart.
 *
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 */
class TreasuryPositionSeries {

	/**
	 * The schema the daily positions live in.
	 *
	 * @var string
	 */
	public const SCHEMA = 'SchatkistPosition';

	/**
	 * Construct the series reader.
	 *
	 * @param IAppConfig             $appConfig     App config (register slug).
	 * @param LoggerInterface        $logger        Logger, never receives a record body.
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param ITimeFactory           $timeFactory   Today's date.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ITimeFactory $timeFactory,
	) {
	}//end __construct()

	/**
	 * The positions of the last `$days` days up to today, oldest first.
	 *
	 * Answers `dates` and `position` as parallel arrays (one entry per
	 * business day that has a position record), `threshold` as the threshold
	 * amount of the latest day it applies on (null when it applies on none, so
	 * no reference line is drawn), `currency` and `daysAboveThreshold`.
	 *
	 * @param string  $administrationId The administration, already access-checked.
	 * @param integer $days             The window length in days (today included).
	 *
	 * @return array{dates:list<string>,position:list<float>,threshold:float|null,currency:string,daysAboveThreshold:int}
	 *
	 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
	 */
	public function series(string $administrationId, int $days): array {
		$today = DateTimeImmutable::createFromInterface($this->timeFactory->now())->setTime(hour: 0, minute: 0);
		$from  = $today->sub(new DateInterval('P'.max(0, $days - 1).'D'))->format('Y-m-d');
		$until = $today->format('Y-m-d');

		$byDate = [];
		foreach ($this->rows(administrationId: $administrationId) as $row) {
			$date = substr((string)($row['businessDate'] ?? ''), 0, 10);
			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $date < $from || $date > $until) {
				continue;
			}

			// One record per business day; a duplicate keeps the later one read.
			$byDate[$date] = $row;
		}

		ksort($byDate);

		return $this->envelope(byDate: $byDate);
	}//end series()

	/**
	 * Build the answer from the in-window rows keyed and ordered by date.
	 *
	 * @param array<string,array<string,mixed>> $byDate The rows, oldest first.
	 *
	 * @return array{dates:list<string>,position:list<float>,threshold:float|null,currency:string,daysAboveThreshold:int}
	 */
	private function envelope(array $byDate): array {
		$dates     = [];
		$positions = [];
		$threshold = null;
		$currency  = 'EUR';
		$above     = 0;
		foreach ($byDate as $date => $row) {
			$dates[]     = (string)$date;
			$positions[] = round((float)($row['position'] ?? 0), 2);
			if (is_string($row['currency'] ?? null) === true && $row['currency'] !== '') {
				$currency = $row['currency'];
			}

			if (($row['aboveThreshold'] ?? false) === true) {
				$above++;
			}

			if (($row['thresholdAmountApplies'] ?? false) === true && is_numeric($row['thresholdAmountAmount'] ?? null) === true) {
				$threshold = round((float)$row['thresholdAmountAmount'], 2);
			}
		}

		return [
			'dates'              => $dates,
			'position'           => $positions,
			'threshold'          => $threshold,
			'currency'           => $currency,
			'daysAboveThreshold' => $above,
		];
	}//end envelope()

	/**
	 * The administration's position records.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array<string,mixed>> The records as plain arrays.
	 */
	private function rows(string $administrationId): array {
		$query = new RegisterQuery(
			register: new ShillinqRegister(appConfig: $this->appConfig, objectService: $this->objectService),
			failureLog: new QueryFailureLog(logger: $this->logger, component: 'TreasuryPositionSeries'),
		);

		return $query->rows(schema: self::SCHEMA, filters: ['administrationId' => $administrationId]);
	}//end rows()
}//end class
