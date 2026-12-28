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
		$cents = 0;
		foreach ($this->goodsInDateOrder(supplies: $quarterSupplies) as $supply) {
			$cents += $this->calculator->toCents(amount: ($supply['amountExclVat'] ?? 0));
			if ($cents > IcpCalculator::PERIODICITY_THRESHOLD_CENTS) {
				return ['date' => substr((string)($supply['supplyDate'] ?? ''), 0, 10), 'amount' => $this->calculator->fromCents(cents: $cents)];
			}
		}

		return null;
	}//end breachPoint()

	/**
	 * The goods supplies (L and T) among some supplies, oldest first.
	 *
	 * @param array<int,array<string,mixed>> $supplies The supplies.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function goodsInDateOrder(array $supplies): array {
		$goods = array_values(
			array_filter(
				$supplies,
				static fn (array $supply): bool => in_array((string)($supply['supplyType'] ?? ''), ['L', 'T'], true)
			)
		);
		usort($goods, static fn (array $one, array $other): int => strcmp((string)($one['supplyDate'] ?? ''), (string)($other['supplyDate'] ?? '')));

		return $goods;
	}//end goodsInDateOrder()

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
		return $this->latest(
			switches: ObjectRows::all(
				rows: $this->objectService
					->setRegister($this->register)
					->setSchema('PeriodicitySwitch')
					->findAll(['filters' => ['administrationId' => $administrationId, 'status' => 'active']])
			)
		);
	}//end activeSwitch()

	/**
	 * The switch with the latest effective date, or null when there is none.
	 *
	 * @param array<int,mixed> $switches The switches.
	 *
	 * @return array<string,mixed>|null
	 */
	private function latest(array $switches): ?array {
		$latest = null;
		foreach ($switches as $switch) {
			$switch = (array)$switch;
			if ($latest === null || strcmp((string)($switch['effectiveDate'] ?? ''), (string)($latest['effectiveDate'] ?? '')) > 0) {
				$latest = $switch;
			}
		}

		return $latest;
	}//end latest()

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
	 * Store a switch to monthly when a quarter's supplies breach, unless monthly filing is already switched on.
	 *
	 * @param string                         $administrationId The administration.
	 * @param array<int,array<string,mixed>> $quarterSupplies  Supplies in one calendar quarter.
	 *
	 * @return array<string,mixed>|null The switch in force after the check, or null when filing stays quarterly.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function recordBreach(string $administrationId, array $quarterSupplies): ?array {
		$active = $this->activeSwitch(administrationId: $administrationId);
		if ($active !== null && ($active['switchTo'] ?? null) === 'monthly') {
			return $active;
		}

		$breach = $this->breachPoint(quarterSupplies: $quarterSupplies);
		if ($breach === null) {
			return null;
		}

		$switch = $this->monthlySwitch(administrationId: $administrationId, breach: $breach);
		$this->save(switch: $switch, uuid: null);

		return $switch;
	}//end recordBreach()

	/**
	 * The switch to monthly filing a breach makes, effective the first of the next month.
	 *
	 * @param string                             $administrationId The administration.
	 * @param array{date: string, amount: float} $breach           The breach date and amount.
	 *
	 * @return array<string,mixed>
	 */
	private function monthlySwitch(string $administrationId, array $breach): array {
		return [
			'administrationId' => $administrationId,
			'switchFrom' => 'quarterly',
			'switchTo' => 'monthly',
			'triggerDate' => $breach['date'],
			'triggerAmount' => $breach['amount'],
			'triggerQuarter' => sprintf('%s-Q%d', substr($breach['date'], 0, 4), (intdiv(((int)substr($breach['date'], 5, 2) - 1), 3) + 1)),
			'effectiveDate' => $this->effectiveDate(triggerDate: $breach['date']),
			'status' => 'active',
		];
	}//end monthlySwitch()

	/**
	 * Whether a year's four quarters all stayed under the threshold.
	 *
	 * @param array<int,bool> $breaches Whether each quarter of the year breached.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function quietYear(array $breaches): bool {
		return count($breaches) === 4 && in_array(true, $breaches, true) === false;
	}//end quietYear()

	/**
	 * Go back to quarterly filing from 1 January of a year: the monthly switch is reversed and a quarterly one stored.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year quarterly filing starts again.
	 *
	 * @return array<string,mixed> The new switch back to quarterly.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function revertToQuarterly(string $administrationId, int $year): array {
		$monthly = $this->activeSwitch(administrationId: $administrationId);
		if ($monthly !== null) {
			$this->reverse(monthly: $monthly, year: $year);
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
	 * Mark a monthly switch reversed, with the moment and the reason.
	 *
	 * @param array<string,mixed> $monthly The monthly switch.
	 * @param int                 $year    The year quarterly filing starts again.
	 *
	 * @return void
	 */
	private function reverse(array $monthly, int $year): void {
		$reversed = array_merge(
			$monthly,
			[
				'status' => 'reversed',
				'reversedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
				'reversalReason' => sprintf('Four quarters of %d below EUR 50,000 in goods supplies.', ($year - 1)),
			]
		);
		$this->save(switch: $reversed, uuid: $this->idOf(switch: $monthly));
	}//end reverse()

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
