<?php

/**
 * The ICP filing periodicity: when goods supplies force monthly filing, and when quarterly may return.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Icp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Icp;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\IcpCalculator;
use OCA\Shillinq\Util\ObjectRows;

/**
 * Reads and records PeriodicitySwitch objects for one register (REQ-ICP-002).
 *
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
 */
class IcpPeriodicity {

	/**
	 * Wire the object store, the register and the amount arithmetic.
	 *
	 * @param ObjectServiceInterface $objectService The object store.
	 * @param string                 $register      The register slug.
	 * @param IcpCalculator          $calculator    Cents arithmetic and the threshold.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly string $register,
		private readonly IcpCalculator $calculator=new IcpCalculator(),
	) {
	}//end __construct()

	/**
	 * The supply at which the quarter's cumulative goods supplies (L and T) first exceed EUR 50,000.
	 *
	 * @param array<int,array<string,mixed>> $quarterSupplies Supplies in one calendar quarter.
	 *
	 * @return array{date: string, amount: float}|null The breach date and the cumulative amount then; null without a breach.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function breachPoint(array $quarterSupplies): ?array {
		$goods = array_values(
			array_filter(
				$quarterSupplies,
				static fn (array $supply): bool => in_array((string)($supply['supplyType'] ?? ''), ['L', 'T'], true)
			)
		);
		usort($goods, static fn (array $one, array $other): int => strcmp((string)($one['supplyDate'] ?? ''), (string)($other['supplyDate'] ?? '')));

		$cents = 0;
		foreach ($goods as $supply) {
			$cents += $this->calculator->toCents(amount: ($supply['amountExclVat'] ?? 0));
			if ($cents > IcpCalculator::PERIODICITY_THRESHOLD_CENTS) {
				return ['date' => substr((string)($supply['supplyDate'] ?? ''), 0, 10), 'amount' => $this->calculator->fromCents(cents: $cents)];
			}
		}

		return null;
	}//end breachPoint()

	/**
	 * The first day of the month after a date: when monthly filing starts after a breach.
	 *
	 * @param string $triggerDate The breach date (Y-m-d).
	 *
	 * @return string Y-m-d.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function effectiveDate(string $triggerDate): string {
		return (new DateTimeImmutable($triggerDate))->modify('first day of next month')->format('Y-m-d');
	}//end effectiveDate()

	/**
	 * The administration's active switch with the latest effective date, or null.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function activeSwitch(string $administrationId): ?array {
		$switches = ObjectRows::all(
			rows: $this->objectService
				->setRegister($this->register)
				->setSchema('PeriodicitySwitch')
				->findAll(['filters' => ['administrationId' => $administrationId, 'status' => 'active']])
		);
		$latest = null;
		foreach ($switches as $switch) {
			$switch = (array)$switch;
			if ($latest === null || strcmp((string)($switch['effectiveDate'] ?? ''), (string)($latest['effectiveDate'] ?? '')) > 0) {
				$latest = $switch;
			}
		}

		return $latest;
	}//end activeSwitch()

	/**
	 * The periodicity in force on a date: the active switch's target once it is effective, else quarterly.
	 *
	 * @param string $administrationId The administration.
	 * @param string $date             The date (Y-m-d).
	 *
	 * @return string `monthly` or `quarterly`.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function periodicityOn(string $administrationId, string $date): string {
		$switch = $this->activeSwitch(administrationId: $administrationId);
		if ($switch === null || strcmp((string)($switch['effectiveDate'] ?? ''), $date) > 0) {
			return 'quarterly';
		}

		return (string)($switch['switchTo'] ?? 'quarterly');
	}//end periodicityOn()

	/**
	 * Store a switch to monthly when a quarter breaches, unless monthly filing is already switched on.
	 *
	 * @param string                         $administrationId The administration.
	 * @param string                         $quarter          The quarter (YYYY-Qn).
	 * @param array<int,array<string,mixed>> $quarterSupplies  Supplies in that quarter.
	 *
	 * @return array<string,mixed>|null The switch in force after the check, or null when filing stays quarterly.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function recordBreach(string $administrationId, string $quarter, array $quarterSupplies): ?array {
		$active = $this->activeSwitch(administrationId: $administrationId);
		if ($active !== null && ($active['switchTo'] ?? null) === 'monthly') {
			return $active;
		}

		$breach = $this->breachPoint(quarterSupplies: $quarterSupplies);
		if ($breach === null) {
			return null;
		}

		$switch = [
			'administrationId' => $administrationId,
			'switchFrom' => 'quarterly',
			'switchTo' => 'monthly',
			'triggerDate' => $breach['date'],
			'triggerAmount' => $breach['amount'],
			'triggerQuarter' => $quarter,
			'effectiveDate' => $this->effectiveDate(triggerDate: $breach['date']),
			'status' => 'active',
		];
		$this->save(switch: $switch, uuid: null);

		return $switch;
	}//end recordBreach()

	/**
	 * Whether a monthly filer may go back to quarterly from 1 January of a year.
	 *
	 * True when monthly filing was in force before that year and none of the previous year's four
	 * quarters breached the threshold.
	 *
	 * @param string            $administrationId The administration.
	 * @param int               $year             The year the revert would start.
	 * @param array<int,bool>   $previousBreaches Whether each quarter of the previous year breached.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function revertOffered(string $administrationId, int $year, array $previousBreaches): bool {
		if (count($previousBreaches) !== 4 || in_array(true, $previousBreaches, true) === true) {
			return false;
		}

		return $this->periodicityOn(administrationId: $administrationId, date: sprintf('%d-12-31', ($year - 1))) === 'monthly';
	}//end revertOffered()
	/**
	 * Go back to quarterly filing from 1 January of a year: the monthly switch is reversed and a quarterly one stored.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year quarterly filing starts again.
	 * @param string $reversedAt       The moment of the confirmation (ISO 8601).
	 *
	 * @return array<string,mixed> The new switch back to quarterly.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function revertToQuarterly(string $administrationId, int $year, string $reversedAt): array {
		$monthly = $this->activeSwitch(administrationId: $administrationId);
		if ($monthly !== null) {
			$this->save(
				switch: array_merge(
					$monthly,
					[
						'status' => 'reversed',
						'reversedAt' => $reversedAt,
						'reversalReason' => sprintf('Four quarters of %d below EUR 50,000 in goods supplies.', ($year - 1)),
					]
				),
				uuid: $this->idOf(switch: $monthly)
			);
		}

		$quarterly = [
			'administrationId' => $administrationId,
			'switchFrom' => 'monthly',
			'switchTo' => 'quarterly',
			'effectiveDate' => sprintf('%d-01-01', $year),
			'status' => 'active',
		];
		$this->save(switch: $quarterly, uuid: null);

		return $quarterly;
	}//end revertToQuarterly()

	/**
	 * Save a switch, as a new object or over an existing one.
	 *
	 * @param array<string,mixed> $switch The switch.
	 * @param string|null         $uuid   The existing object's id, or null for a new one.
	 *
	 * @return void
	 */
	private function save(array $switch, ?string $uuid): void {
		$this->objectService->saveObject(
			object: $switch,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register, schema: 'PeriodicitySwitch'), uuid: $uuid)
		);
	}//end save()

	/**
	 * The object id of a stored switch, from its own id or its @self block.
	 *
	 * @param array<string,mixed> $switch The switch.
	 *
	 * @return string|null
	 */
	private function idOf(array $switch): ?string {
		$id = ($switch['id'] ?? $switch['@self']['id'] ?? $switch['uuid'] ?? null);
		if (is_string($id) === false || $id === '') {
			return null;
		}

		return $id;
	}//end idOf()
}//end class
