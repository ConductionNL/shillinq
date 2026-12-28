<?php

/**
 * Missed period hold
 *
 * After downtime an auto-issue profile has several billing periods due. Only the newest is issued
 * by the scheduled run; the older ones are held on the profile (`heldPeriods`) for the operator to
 * issue or skip, so customers never receive a pile of back-dated invoices unasked (REQ-RIN-004).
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
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;

/**
 * Splits the periods a profile missed into the one to issue and the ones to hold.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The schedule helpers are pure static functions of RecurringInvoiceGenerator.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
final class MissedPeriodHold {

	/**
	 * The most periods one run looks ahead, so a profile left for years cannot loop for long.
	 */
	private const LOOK_AHEAD = 240;

	/**
	 * The profile with its older missed periods moved into `heldPeriods`, positioned so that the
	 * generator issues the newest missed period next. Other profiles come back unchanged.
	 *
	 * @param array<string,mixed> $profile The profile that is due.
	 * @param string              $today   Today (Y-m-d).
	 *
	 * @return array<string,mixed> The profile.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function apply(array $profile, string $today): array {
		if (($profile['issueMode'] ?? '') !== 'auto-issue') {
			return $profile;
		}

		$missed = self::missed(profile: $profile, today: $today);
		if (count($missed) < 2) {
			return $profile;
		}

		$held = (array)($profile['heldPeriods'] ?? []);
		foreach (array_slice($missed, 0, -1) as $period) {
			$held[] = self::entry(profile: $profile, billingPeriod: $period, today: $today);
		}

		$profile['heldPeriods'] = $held;
		$profile['lastBillingPeriod'] = $missed[(count($missed) - 2)];
		return $profile;
	}//end apply()

	/**
	 * The billing periods whose run date has passed, oldest first.
	 *
	 * @param array<string,mixed> $profile The profile.
	 * @param string              $today   Today (Y-m-d).
	 *
	 * @return list<string> The period keys (Y-m).
	 */
	private static function missed(array $profile, string $today): array {
		$missed = [RecurringInvoiceGenerator::dueBillingPeriod(profile: $profile)];
		for ($found = 1; $found < self::LOOK_AHEAD; $found++) {
			$profile['lastBillingPeriod'] = $missed[($found - 1)];
			$runDate = self::runDateAfter(profile: $profile);
			if ($runDate === '' || $runDate > $today) {
				break;
			}

			$missed[] = RecurringInvoiceGenerator::dueBillingPeriod(profile: $profile);
		}

		return $missed;
	}//end missed()

	/**
	 * The run date of the period after the profile's last billing period.
	 *
	 * @param array<string,mixed> $profile The profile, its last billing period set.
	 *
	 * @return string The run date (Y-m-d), or '' when undeterminable.
	 */
	private static function runDateAfter(array $profile): string {
		return RecurringInvoiceGenerator::nextRunDate(
			cadence: [
				'frequency'  => (string)($profile['frequency'] ?? 'monthly'),
				'interval'   => (int)($profile['interval'] ?? 1),
				'invoiceDay' => (int)($profile['invoiceDay'] ?? 1),
			],
			startDate: (string)($profile['startDate'] ?? ''),
			lastBillingPeriod: (string)$profile['lastBillingPeriod'],
		);
	}//end runDateAfter()

	/**
	 * One held period: which period, where it starts and ends, and when it was held.
	 *
	 * @param array<string,mixed> $profile       The profile.
	 * @param string              $billingPeriod The held period key (Y-m).
	 * @param string              $today         The day it was held (Y-m-d).
	 *
	 * @return array<string,string> The entry.
	 */
	private static function entry(array $profile, string $billingPeriod, string $today): array {
		$profile['lastBillingPeriod'] = $billingPeriod;
		$nextStart = RecurringInvoiceGenerator::periodStartDate(
			billingPeriod: RecurringInvoiceGenerator::dueBillingPeriod(profile: $profile)
		);

		return [
			'billingPeriod' => $billingPeriod,
			'periodStart'   => RecurringInvoiceGenerator::periodStartDate(billingPeriod: $billingPeriod),
			'periodEnd'     => (new DateTimeImmutable($nextStart))->modify('-1 day')->format('Y-m-d'),
			'heldAt'        => $today,
		];
	}//end entry()
}//end class
