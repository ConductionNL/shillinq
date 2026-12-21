<?php

/**
 * BIK Staffel Calculator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path PHP guard for the Besluit BIK (Besluit vergoeding voor
 * buitengerechtelijke incassokosten, Stb. 2012, 141) staffel computation, plus
 * the wettelijke rente accrual per BW art. 6:119 (B2C) and art. 6:119a (B2B
 * handelsrente). The schema declarative shape lives on the
 * IncassoKostenBerekening schema's `x-openregister-aggregations.bikStaffel` and
 * `renteAccrual` blocks; this calculator materialises the same numbers in PHP
 * whenever the OR aggregation engine cannot yet express the multi-slab BIK
 * arithmetic + per-day rente accrual.
 *
 * All arithmetic is performed in integer cents (REQ-CCD-003) to avoid
 * IEEE-754 float drift; the public surface returns 2-decimal floats for
 * direct persistence into the schema.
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
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Shillinq\Kernel\Contracts\BIKStaffelCalculatorInterface;
use OCA\Shillinq\Support\Cents;

/**
 * Pure BIK staffel + wettelijke rente calculator — no DI, fully unit-testable.
 *
 * Five staffel slabs per Besluit BIK, bounded by a statutory €40 minimum and
 * a €6.775 maximum (the cap is reached at a €1.000.000 principal):
 *   - €0      – €2.500   : 15%  (with statutory floor €40)
 *   - €2.500  – €5.000   : 10%  on the slice above €2.500
 *   - €5.000  – €10.000  :  5%  on the slice above €5.000
 *   - €10.000 – €200.000 :  1%  on the slice above €10.000
 *   - €200.000+          :  0,5% on the slice above €200.000, capped at €6.775
 *
 * BTW-over-incassokosten (art. 2 lid 2 Besluit BIK): when the creditor cannot
 * offset the VAT charged on the collection service and declares this in the
 * aanmaning, the staffel amount is increased by the VAT percentage (21%).
 *
 * Wettelijke rente is resolved from a maintained, date-keyed rate table (the
 * rates change ~biannually), so an accrual window that crosses a rate boundary
 * is split and each sub-period accrues at its own rate:
 *   - B2B (HANDELSRENTE_B2B_6_119A_BW) — ECB Main Refinancing Rate + 8pp.
 *   - B2C (WETTELIJKE_RENTE_B2C_6_119_BW) — wettelijke rente per AMvB.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Pre-existing debt (issue
 *     #506): changing this public signature would ripple to callers;
 *     deferred.
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * Pre-existing debt (issue #506): early-return refactor and variable
 * renames deferred pending a dedicated pass.
 */
class BIKStaffelCalculator implements BIKStaffelCalculatorInterface {
	/**
	 * Statutory minimum incasso costs per Besluit BIK (cents).
	 */
	private const MINIMUM_CENTS = 4000;

	/**
	 * Statutory maximum incasso costs per Besluit BIK (cents, €6.775).
	 *
	 * Reached at a €1.000.000 principal; the 0,5% top slab never lifts the
	 * fee above this ceiling.
	 */
	private const MAXIMUM_CENTS = 677500;

	/**
	 * Slab upper bounds in cents (€2.500 / €5.000 / €10.000 / €200.000).
	 *
	 * @var array<int,int>
	 */
	private const SLAB_BOUNDS_CENTS = [
		250000,
		500000,
		1000000,
		20000000,
	];

	/**
	 * Slab rates aligned with SLAB_BOUNDS_CENTS + an extra rate for the open-ended top slab.
	 *
	 * @var array<int,float>
	 */
	private const SLAB_RATES = [
		0.15,
		0.10,
		0.05,
		0.01,
		0.005,
	];

	/**
	 * Wettelijke rente B2C history (art. 6:119 BW), effectiveFrom => annual rate.
	 *
	 * Source: AMvB per 1-1-2026 + wettelijke-rente.com rente-tabel.
	 *
	 * @var array<string,float>
	 */
	private const WETTELIJKE_RENTE_B2C_TABLE = [
		'2023-01-01' => 0.04,
		'2024-01-01' => 0.07,
		'2025-01-01' => 0.06,
		'2026-01-01' => 0.04,
	];

	/**
	 * Handelsrente B2B history (art. 6:119a BW), effectiveFrom => annual rate.
	 *
	 * ECB Main Refinancing Rate + 8pp, set half-yearly. Source: Wieringa
	 * Advocaten 2026-01-05 + wettelijke-rente.com handelsrente-tabel.
	 *
	 * @var array<string,float>
	 */
	private const HANDELSRENTE_B2B_TABLE = [
		'2024-01-01' => 0.1250,
		'2024-07-01' => 0.1225,
		'2025-01-01' => 0.1115,
		'2025-07-01' => 0.1015,
		'2026-01-01' => 0.1015,
	];

	/**
	 * Default annual handelsrente B2B (art. 6:119a BW) — current table head per 1-1-2026.
	 */
	public const DEFAULT_HANDELSRENTE_B2B = 0.1015;

	/**
	 * Default annual wettelijke rente B2C (art. 6:119 BW) — current table head per 1-1-2026.
	 */
	public const DEFAULT_WETTELIJKE_RENTE_B2C = 0.04;

	/**
	 * B2C grace period after stage-3 dispatch (Wet IK / art. 6:96 lid 6 BW).
	 */
	public const B2C_GRACE_DAYS = 14;

	/**
	 * Calculate the BIK staffel breakdown for an outstanding principal.
	 *
	 * Returns the shape expected on IncassoKostenBerekening.calculation per
	 * REQ-CCD-003: five slab amounts, the gross total, the statutory minimum
	 * and maximum, applied = min(max(total, minimum), maximum), and the
	 * BTW-over-incassokosten surcharge (art. 2 lid 2 Besluit BIK) when the
	 * creditor cannot offset VAT.
	 *
	 * @param float $principal Principal in EUR.
	 * @param bool $vatOffsettable True when the creditor CAN offset VAT (no surcharge). Default true.
	 * @param float $vatPercentage VAT rate applied when !vatOffsettable (default 21%).
	 *
	 * @return array{scale1_0_2500:float,scale2_2500_5000:float,scale3_5000_10000:float,scale4_10000_200000:float,scale5_200000plus:float,total:float,minimum:float,maximum:float,applied:float,vatOffsettable:bool,vatPercentage:float,vatAmount:float,appliedInclVat:float}
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
	 */
	public function staffel(
		float $principal,
		bool $vatOffsettable = true,
		float $vatPercentage = self::DEFAULT_BTW_PERCENTAGE,
	): array {
		self::assertStaffelInputs(principal: $principal, vatPercentage: $vatPercentage);

		$hoofdsomCents = $this->toCents(amount: $principal);
		$slabAmountsCents = self::slabAmountsCents(hoofdsomCents: $hoofdsomCents);
		$totaalCents = array_sum($slabAmountsCents);

		// Statutory floor (€40) then statutory ceiling (€6.775).
		$toegepastCents = min(max($totaalCents, self::MINIMUM_CENTS), self::MAXIMUM_CENTS);

		$btw = self::feeVat(feeCents: $toegepastCents, vat: ['offsettable' => $vatOffsettable, 'percentage' => $vatPercentage]);

		return [
			'scale1_0_2500' => $this->fromCents(cents: $slabAmountsCents[0]),
			'scale2_2500_5000' => $this->fromCents(cents: $slabAmountsCents[1]),
			'scale3_5000_10000' => $this->fromCents(cents: $slabAmountsCents[2]),
			'scale4_10000_200000' => $this->fromCents(cents: $slabAmountsCents[3]),
			'scale5_200000plus' => $this->fromCents(cents: $slabAmountsCents[4]),
			'total' => $this->fromCents(cents: $totaalCents),
			'minimum' => $this->fromCents(cents: self::MINIMUM_CENTS),
			'maximum' => $this->fromCents(cents: self::MAXIMUM_CENTS),
			'applied' => $this->fromCents(cents: $toegepastCents),
			'vatOffsettable' => $vatOffsettable,
			'vatPercentage' => $btw['percentage'],
			'vatAmount' => $this->fromCents(cents: $btw['cents']),
			'appliedInclVat' => $this->fromCents(cents: ($toegepastCents + $btw['cents'])),
		];

	}//end staffel()

	/**
	 * Refuse a negative principal or BTW percentage.
	 *
	 * @param float $principal     The hoofdsom.
	 * @param float $vatPercentage The BTW percentage.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When either is negative.
	 */
	private static function assertStaffelInputs(float $principal, float $vatPercentage): void {
		if ($principal < 0) {
			throw new InvalidArgumentException('BIK staffel principal must be non-negative.');
		}

		if ($vatPercentage < 0) {
			throw new InvalidArgumentException('BTW percentage must be non-negative.');
		}

	}//end assertStaffelInputs()

	/**
	 * The fee per slab, in cents: the four bounded slabs, then the
	 * open-ended top slab (>€200.000).
	 *
	 * @param int $hoofdsomCents The hoofdsom, in cents.
	 *
	 * @return array{0: int, 1: int, 2: int, 3: int, 4: int}
	 */
	private static function slabAmountsCents(int $hoofdsomCents): array {
		$slabAmountsCents = [0, 0, 0, 0, 0];
		$previousBound = 0;

		foreach (self::SLAB_BOUNDS_CENTS as $i => $upperBound) {
			$sliceTop = min($hoofdsomCents, $upperBound);
			$slice = max($sliceTop - $previousBound, 0);
			$slabAmountsCents[$i] = (int)round($slice * self::SLAB_RATES[$i]);
			$previousBound = $upperBound;
		}

		$topSlice = max($hoofdsomCents - 20000000, 0);
		$slabAmountsCents[4] = (int)round($topSlice * self::SLAB_RATES[4]);

		return $slabAmountsCents;

	}//end slabAmountsCents()

	/**
	 * BTW-over-incassokosten (art. 2 lid 2 Besluit BIK) on the normed fee:
	 * none when the creditor can offset the BTW.
	 *
	 * @param int                                     $feeCents The applied fee, in cents.
	 * @param array{offsettable: bool, percentage: float} $vat      Whether BTW is offsettable, and its percentage.
	 *
	 * @return array{cents: int, percentage: float}
	 */
	private static function feeVat(int $feeCents, array $vat): array {
		if ($vat['offsettable'] === true) {
			return ['cents' => 0, 'percentage' => 0.0];
		}

		return ['cents' => (int)round($feeCents * $vat['percentage']), 'percentage' => $vat['percentage']];

	}//end feeVat()

	/**
	 * Compute wettelijke rente accrual per REQ-CCD-003.
	 *
	 * The rate is resolved from the maintained date-keyed table, so an accrual
	 * window that crosses a statutory rate boundary is split into sub-periods
	 * that each accrue at their own rate. A caller MAY pass an explicit
	 * override rate (e.g. a contractually agreed B2B rate per art. 6:119a
	 * lid 3 BW); an override forces a single flat period.
	 *
	 * @param InterestAccrualRequest $request The party, principal, window and overrides.
	 *
	 * @return array{rate:float,type:string,ingangsdatum:string,calculatedOn:string,days:int,amount:float,periods:array<int,array{van:string,tot:string,days:int,rate:float,amount:float}>}
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
	 */
	public function rente(InterestAccrualRequest $request): array {
		$this->assertAccrualWindow(request: $request);

		$segments = $this->accrualSegments(request: $request);
		$accrual = $this->accrue(principalCents: $this->toCents(amount: $request->principal), segments: $segments);

		// Headline rate = the rate in force on calculatedOn (the current rate).
		$lastSegment = end($segments);

		return [
			'rate' => (float)$lastSegment['rate'],
			'type' => $this->interestType(request: $request),
			'ingangsdatum' => $request->effectiveDate->format('Y-m-d'),
			'calculatedOn' => $request->calculatedOn->format('Y-m-d'),
			'days' => $accrual['days'],
			'amount' => $this->fromCents(cents: $accrual['cents']),
			'periods' => $accrual['periods'],
		];

	}//end rente()

	/**
	 * Refuse a negative principal or a calculation date before the start.
	 *
	 * @param InterestAccrualRequest $request The accrual request.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException On an invalid principal or window.
	 */
	private function assertAccrualWindow(InterestAccrualRequest $request): void {
		if ($request->principal < 0) {
			throw new InvalidArgumentException('Rente principal must be non-negative.');
		}

		if ($request->calculatedOn < $request->effectiveDate) {
			throw new InvalidArgumentException('calculatedOn must not be before ingangsdatum.');
		}

	}//end assertAccrualWindow()

	/**
	 * The interest type of the party (B2C wettelijke rente, else B2B handelsrente).
	 *
	 * @param InterestAccrualRequest $request The accrual request.
	 *
	 * @return string
	 */
	private function interestType(InterestAccrualRequest $request): string {
		if ($request->isConsumer() === true) {
			return 'STATUTORY_INTEREST_B2_C_6_119_BW';
		}

		return 'COMMERCIAL_INTEREST_B2_B_6_119_A_BW';

	}//end interestType()

	/**
	 * The accrual window's rate periods: one flat period at the party's
	 * explicit override, else split at every statutory rate boundary of the
	 * party's table.
	 *
	 * @param InterestAccrualRequest $request The accrual request.
	 *
	 * @return array<int,array{van:DateTimeImmutable,tot:DateTimeImmutable,rate:float}>
	 */
	private function accrualSegments(InterestAccrualRequest $request): array {
		$override = $this->overrideRate(request: $request);
		if ($override !== null) {
			// Explicit override — single flat period, table bypassed.
			return $this->flatSegment(request: $request, rate: $override);
		}

		return $this->splitByRateBoundaries(
			table: $this->rateTable(request: $request),
			from: $request->effectiveDate,
			to: $request->calculatedOn
		);

	}//end accrualSegments()

	/**
	 * The party's explicit flat rate override, if any.
	 *
	 * @param InterestAccrualRequest $request The accrual request.
	 *
	 * @return float|null
	 */
	private function overrideRate(InterestAccrualRequest $request): float|null {
		if ($request->isConsumer() === true) {
			return $request->rateB2C;
		}

		return $request->rateB2B;

	}//end overrideRate()

	/**
	 * The party's date-keyed statutory rate table.
	 *
	 * @param InterestAccrualRequest $request The accrual request.
	 *
	 * @return array<string,float>
	 */
	private function rateTable(InterestAccrualRequest $request): array {
		if ($request->isConsumer() === true) {
			return self::WETTELIJKE_RENTE_B2C_TABLE;
		}

		return self::HANDELSRENTE_B2B_TABLE;

	}//end rateTable()

	/**
	 * The whole accrual window as one period at a flat rate.
	 *
	 * @param InterestAccrualRequest $request The accrual request.
	 * @param float                  $rate    The flat rate.
	 *
	 * @return array<int,array{van:DateTimeImmutable,tot:DateTimeImmutable,rate:float}>
	 */
	private function flatSegment(InterestAccrualRequest $request, float $rate): array {
		return [
			[
				'van' => $request->effectiveDate,
				'tot' => $request->calculatedOn,
				'rate' => $rate,
			],
		];

	}//end flatSegment()

	/**
	 * Accrue each period on the principal (days / 365, rounded per period to
	 * whole cents) and total the days and cents.
	 *
	 * @param int                                                                        $principalCents The principal in cents.
	 * @param array<int,array{van:DateTimeImmutable,tot:DateTimeImmutable,rate:float}> $segments       The rate periods.
	 *
	 * @return array{cents:int,days:int,periods:list<array{van:string,tot:string,days:int,rate:float,amount:float}>}
	 */
	private function accrue(int $principalCents, array $segments): array {
		$accrual = ['cents' => 0, 'days' => 0, 'periods' => []];
		foreach ($segments as $segment) {
			$days = (int)$segment['van']->diff($segment['tot'])->days;
			$segmentCents = (int)round((($principalCents * $segment['rate'] * $days) / 365.0));
			$accrual['cents'] += $segmentCents;
			$accrual['days'] += $days;
			$accrual['periods'][] = [
				'van' => $segment['van']->format('Y-m-d'),
				'tot' => $segment['tot']->format('Y-m-d'),
				'days' => $days,
				'rate' => $segment['rate'],
				'amount' => $this->fromCents(cents: $segmentCents),
			];
		}

		return $accrual;

	}//end accrue()

	/**
	 * Resolve the statutory rate in force on a given date from a rate table.
	 *
	 * Picks the latest effectiveFrom entry that is on or before $on. Dates
	 * before the earliest table entry fall back to the earliest rate (the
	 * table is authoritative for the accrual window in practice).
	 *
	 * @param array<string,float> $table Rate table (effectiveFrom => rate).
	 * @param DateTimeImmutable $on Date to resolve.
	 *
	 * @return float Annual rate as a decimal.
	 */
	public function resolveRateOn(array $table, DateTimeImmutable $on): float {
		$onStr = $on->format('Y-m-d');
		$resolved = null;
		foreach ($table as $effectiveFrom => $rate) {
			if ($effectiveFrom <= $onStr) {
				$resolved = $rate;
			}
		}

		if ($resolved === null) {
			$resolved = (float)reset($table);
		}

		return (float)$resolved;
	}//end resolveRateOn()

	/**
	 * Split an accrual window at every statutory rate boundary it crosses.
	 *
	 * @param array<string,float> $table Rate table (effectiveFrom => rate).
	 * @param DateTimeImmutable $from Start of accrual (inclusive).
	 * @param DateTimeImmutable $to End of accrual (exclusive of the day).
	 *
	 * @return array<int,array{van:DateTimeImmutable,tot:DateTimeImmutable,rate:float}>
	 */
	private function splitByRateBoundaries(array $table, DateTimeImmutable $from, DateTimeImmutable $to): array {
		$fromStr = $from->format('Y-m-d');
		$toStr = $to->format('Y-m-d');

		// Boundaries strictly inside (from, to) become cut points.
		$cutPoints = [];
		foreach (array_keys($table) as $effectiveFrom) {
			if ($effectiveFrom > $fromStr && $effectiveFrom < $toStr) {
				$cutPoints[] = new DateTimeImmutable($effectiveFrom);
			}
		}

		$segments = [];
		$cursor = $from;
		foreach ($cutPoints as $cut) {
			$segments[] = [
				'van' => $cursor,
				'tot' => $cut,
				'rate' => $this->resolveRateOn(table: $table, on: $cursor),
			];
			$cursor = $cut;
		}

		$segments[] = [
			'van' => $cursor,
			'tot' => $to,
			'rate' => $this->resolveRateOn(table: $table, on: $cursor),
		];

		return $segments;
	}//end splitByRateBoundaries()

	/**
	 * Check whether B2C incasso-cost calculation is permitted on the given day.
	 *
	 * Per art. 6:96 lid 6 BW, B2C debiteuren receive a mandatory 14-day grace
	 * after the stage-3 aanmaning before incassokosten may be levied. Stage 3
	 * fires on daysAfterExpiryDate = 30, so the earliest permitted day is 44.
	 *
	 * @param string $partyType 'B2B' / 'B2C'.
	 * @param int $daysInArrears Number of days the invoice is overdue.
	 *
	 * @return bool True when the calculation is permitted.
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
	 */
	public function isCalculationPermitted(string $partyType, int $daysInArrears): bool {
		if ($partyType !== 'B2C') {
			return true;
		}

		return $daysInArrears >= (30 + self::B2C_GRACE_DAYS);
	}//end isCalculationPermitted()

	/**
	 * Assemble the full IncassoKostenBerekening record body per REQ-CCD-003.
	 *
	 * @param string $invoiceId Invoice FK.
	 * @param string $administrationId Administration scope.
	 * @param array<string, mixed> $accrual Keys: partyType 'B2B'/'B2C'/'GOVERNMENT', principal (float EUR),
	 *                                     effectiveDate and calculatedOn (DateTimeImmutable), optional rateB2B and rateB2C overrides.
	 * @param array<string, mixed> $vat Optional keys: offsettable (bool, true = no surcharge), percentage (float, default 21%).
	 *
	 * @return array<string,mixed> Body ready to persist via ObjectService::saveObject.
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
	 */
	public function compose(
		string $invoiceId,
		string $administrationId,
		array $accrual,
		array $vat = [],
	): array {
		$partyType = (string)$accrual['partyType'];
		$principal = (float)$accrual['principal'];
		$effectiveDate = $accrual['effectiveDate'];
		$calculatedOn = $accrual['calculatedOn'];
		$rateB2B = ($accrual['rateB2B'] ?? null);
		$rateB2C = ($accrual['rateB2C'] ?? null);
		$vatOffsettable = (bool)($vat['offsettable'] ?? true);
		$vatPercentage = (float)($vat['percentage'] ?? self::DEFAULT_BTW_PERCENTAGE);

		$calculation = $this->staffel(
			principal: $principal,
			vatOffsettable: $vatOffsettable,
			vatPercentage: $vatPercentage
		);

		// For GOVERNMENT we still need a rente choice — treat as B2B handelsrente.
		if ($partyType === 'B2C') {
			$effectiveParty = 'B2C';
		} else {
			$effectiveParty = 'B2B';
		}

		// Named-argument LABELS carry no `$`, so a variable rename does not touch
		// them — and a named argument needs the parameter to exist by that exact
		// name. InterestAccrualRequest declares effectiveDate/rateB2B/rateB2C.
		$rente = $this->rente(
			request: new InterestAccrualRequest(
				partyType: $effectiveParty,
				principal: $principal,
				effectiveDate: $effectiveDate,
				calculatedOn: $calculatedOn,
				rateB2B: $rateB2B,
				rateB2C: $rateB2C
			)
		);

		$hoofdsomCents = $this->toCents(amount: $principal);
		// Incassokosten owed = the normed fee INCLUDING any BTW surcharge.
		$incassoCents = $this->toCents(amount: $calculation['appliedInclVat']);
		$renteCents = $this->toCents(amount: $rente['amount']);
		$totaalCents = ($hoofdsomCents + $incassoCents + $renteCents);

		return [
			'invoiceId' => $invoiceId,
			'principal' => round($principal, 2),
			'calculation' => $calculation,
			'statutoryRente' => $rente,
			'partyType' => $partyType,
			'totalDue' => $this->fromCents(cents: $totaalCents),
			'administrationId' => $administrationId,
		];

	}//end compose()

	/**
	 * Convert a money amount to integer cents.
	 *
	 * @param float $amount EUR amount.
	 *
	 * @return int Whole cents.
	 */
	private function toCents(float $amount): int {
		return Cents::fromEuros(amount: $amount);
	}//end toCents()

	/**
	 * Convert integer cents back to a 2-decimal float.
	 *
	 * @param int $cents Whole cents.
	 *
	 * @return float 2-decimal EUR amount.
	 */
	private function fromCents(int $cents): float {
		return round(($cents / 100), 2);
	}//end fromCents()
}//end class
