<?php

/**
 * Contract billing plan
 *
 * Which invoices a signed contract gets, and when (Ruben, 23 Dec 2026):
 * - contracts are billed yearly on a configured day (app config
 *   `contractBillingDate`, month-day, default 12-01) for the next year;
 * - on signing, the one-off part (the implementation, a build, a strip card)
 *   is billed, and the monthly part for the rest of the signing year: the
 *   signing month up to December inclusive (signed 15 March = 10 months);
 * - a contract signed on or after this year's billing day missed that run, so
 *   its next year is billed at signing too;
 * - a strip card stays valid 12 months from signing.
 *
 * Pure: it plans amounts and periods; generating the ARInvoices stays with the
 * invoicing surfaces.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Billing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Billing;

use DateTimeImmutable;
use Exception;
use OCA\Shillinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Plans the invoices of a signed contract and of the yearly run.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class ContractBillingPlan {

	/**
	 * The app-config key of the yearly billing day, as month-day.
	 *
	 * @var string
	 */
	public const BILLING_DATE_KEY = 'contractBillingDate';

	/**
	 * The yearly billing day when none is configured: 1 December.
	 *
	 * @var string
	 */
	public const DEFAULT_BILLING_DATE = '12-01';

	/**
	 * How many months a strip card stays valid from signing.
	 *
	 * @var int
	 */
	public const STRIP_CARD_MONTHS = 12;

	/**
	 * The app-config key of the last year whose yearly run has been done.
	 *
	 * @var string
	 */
	public const BILLED_YEAR_KEY = 'contractYearlyBilledYear';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config, source of the yearly billing day.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The configured yearly billing day as [month, day]; the default when unset or invalid.
	 *
	 * @return array{0: int, 1: int} Month and day.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function billingDay(): array {
		$value = $this->appConfig->getValueString(AppIdentity::APP_ID, self::BILLING_DATE_KEY, self::DEFAULT_BILLING_DATE);
		return self::parseDay(value: $value);
	}//end billingDay()

	/**
	 * Whether the yearly run is due: today is on or after this year's billing
	 * day and this year's run is not recorded yet. A daily job that starts
	 * later each day can pass the billing day itself; it then still runs once.
	 *
	 * @param DateTimeImmutable $today Today.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function yearlyRunDue(DateTimeImmutable $today): bool {
		[$month, $day] = $this->billingDay();
		$year          = (int) $today->format('Y');
		if ($today->setTime(0, 0) < $today->setDate($year, $month, $day)->setTime(0, 0)) {
			return false;
		}

		return (int) $this->appConfig->getValueString(AppIdentity::APP_ID, self::BILLED_YEAR_KEY, '0') < $year;
	}//end yearlyRunDue()

	/**
	 * Record that this year's yearly run is done.
	 *
	 * @param DateTimeImmutable $today Today.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function recordYearlyRun(DateTimeImmutable $today): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::BILLED_YEAR_KEY, $today->format('Y'));
	}//end recordYearlyRun()

	/**
	 * A month-day value as [month, day]; 1 December when it is not a real day.
	 *
	 * @param string $value The month-day, such as 12-01.
	 *
	 * @return array{0: int, 1: int} Month and day.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function parseDay(string $value): array {
		if (preg_match('/^(\d{1,2})-(\d{1,2})$/', trim($value), $match) === 1) {
			$month = (int) $match[1];
			$day   = (int) $match[2];
			if (checkdate($month, $day, 2025) === true) {
				return [$month, $day];
			}
		}

		return [12, 1];
	}//end parseDay()

	/**
	 * The invoices a contract gets when it is signed.
	 *
	 * Each entry: kind (oneOff, restOfYear, nextYear), periodStart, periodEnd,
	 * months and amount; a strip card's one-off entry also has validUntil.
	 *
	 * @param array<string, mixed>  $contract   The contract: signedAt, valuePerInterval (monthly),
	 *                                          oneOffValue and quoteKind (hosting, build, stripCard).
	 * @param array{0: int, 1: int} $billingDay The yearly billing day.
	 *
	 * @return array<int, array<string, mixed>> The invoices, in order.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function atSigning(array $contract, array $billingDay): array {
		$day     = self::signingDay(contract: $contract);
		$monthly = self::number(value: $contract['valuePerInterval'] ?? 0);
		$plan    = self::oneOffEntries(contract: $contract, day: $day);
		if ($monthly <= 0.0 && ($contract['quoteKind'] ?? '') !== 'hosting') {
			return $plan;
		}

		$plan[] = self::restOfYear(day: $day, monthly: $monthly);
		$year   = (int) $day->format('Y');
		if ($day >= $day->setDate($year, $billingDay[0], $billingDay[1])) {
			$plan[] = self::year(year: $year + 1, monthly: $monthly);
		}

		return $plan;
	}//end atSigning()

	/**
	 * The day the contract was signed, at midnight; today when it has no readable signedAt.
	 *
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return DateTimeImmutable The signing day.
	 */
	private static function signingDay(array $contract): DateTimeImmutable {
		try {
			$day = new DateTimeImmutable((string) ($contract['signedAt'] ?? 'today'));
		} catch (Exception) {
			$day = new DateTimeImmutable('today');
		}

		return $day->setTime(0, 0);
	}//end signingDay()

	/**
	 * The one-off invoice at signing, when the contract has a one-off part or is a build or strip card.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param DateTimeImmutable    $day      The signing day.
	 *
	 * @return array<int, array<string, mixed>> No entry or one.
	 */
	private static function oneOffEntries(array $contract, DateTimeImmutable $day): array {
		$kind   = (string) ($contract['quoteKind'] ?? '');
		$oneOff = self::number(value: $contract['oneOffValue'] ?? 0);
		if ($oneOff <= 0.0 && in_array($kind, ['build', 'stripCard'], true) === false) {
			return [];
		}

		$date  = $day->format('Y-m-d');
		$entry = ['kind' => 'oneOff', 'periodStart' => $date, 'periodEnd' => $date, 'months' => 0, 'amount' => round($oneOff, 2)];
		if ($kind === 'stripCard') {
			$entry['validUntil'] = $day->modify('+'.self::STRIP_CARD_MONTHS.' months')->format('Y-m-d');
		}

		return [$entry];
	}//end oneOffEntries()

	/**
	 * The monthly part for the rest of the signing year: the signing month up to December.
	 *
	 * @param DateTimeImmutable $day     The signing day.
	 * @param float             $monthly The monthly price.
	 *
	 * @return array<string, mixed> The invoice.
	 */
	private static function restOfYear(DateTimeImmutable $day, float $monthly): array {
		$months = 13 - (int) $day->format('n');
		return [
			'kind'        => 'restOfYear',
			'periodStart' => $day->format('Y-m-01'),
			'periodEnd'   => $day->format('Y-12-31'),
			'months'      => $months,
			'amount'      => round($monthly * $months, 2),
		];
	}//end restOfYear()

	/**
	 * A number, or 0.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float The number.
	 */
	private static function number(mixed $value): float {
		if (is_numeric($value) === true) {
			return (float) $value;
		}

		return 0.0;
	}//end number()

	/**
	 * Whether today is the yearly billing day.
	 *
	 * @param DateTimeImmutable     $today      Today.
	 * @param array{0: int, 1: int} $billingDay The yearly billing day.
	 *
	 * @return bool True on the billing day.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function isRunDay(DateTimeImmutable $today, array $billingDay): bool {
		return (int) $today->format('n') === $billingDay[0] && (int) $today->format('j') === $billingDay[1];
	}//end isRunDay()

	/**
	 * The yearly invoice of a contract: twelve months of the next year.
	 *
	 * @param int   $year    The year billed.
	 * @param float $monthly The monthly price.
	 *
	 * @return array<string, mixed> The invoice.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function year(int $year, float $monthly): array {
		return [
			'kind'        => 'nextYear',
			'periodStart' => sprintf('%04d-01-01', $year),
			'periodEnd'   => sprintf('%04d-12-31', $year),
			'months'      => 12,
			'amount'      => round($monthly * 12, 2),
		];
	}//end year()
}//end class
