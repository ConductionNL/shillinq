<?php

/**
 * Quote billing plan
 *
 * Turns a signed quote into the charges to bill: one-off lines and hours
 * bundles at signing, recurring monthly lines pro rata for the rest of the
 * signing year, and the next year at once when the quote is signed in the
 * billing month. The yearly billing date is configuration.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The charges a signed quote bills, and when the yearly run bills it again.
 */
final class QuoteBillingPlan {

	/**
	 * Line kind: billed once at signing.
	 *
	 * @var string
	 */
	public const KIND_ONE_OFF = 'one-off';

	/**
	 * Line kind: a price per month, billed yearly in advance.
	 *
	 * @var string
	 */
	public const KIND_MONTHLY = 'monthly';

	/**
	 * Line kind: a bundle of hours, billed once, valid for a fixed period.
	 *
	 * @var string
	 */
	public const KIND_HOURS = 'hours';

	/**
	 * Constructor.
	 *
	 * @param int $billingMonth    Month (1-12) the yearly run bills the next year.
	 * @param int $billingDay      Day of that month.
	 * @param int $hoursValidMonths Months an hours bundle stays valid from signing.
	 */
	public function __construct(
		private readonly int $billingMonth=12,
		private readonly int $billingDay=1,
		private readonly int $hoursValidMonths=12,
	) {
		if ($billingMonth < 1 || $billingMonth > 12 || $billingDay < 1 || $billingDay > 28 || $hoursValidMonths < 1) {
			throw new InvalidArgumentException('Invalid billing date configuration.');
		}
	}//end __construct()

	/**
	 * Plan the charges of a quote signed on a date.
	 *
	 * @param DateTimeImmutable                                                        $signedOn Signing date.
	 * @param array<int,array{kind:string,description:string,amountCents:int}> $lines    Quote lines.
	 *
	 * @return array{charges:array<int,array<string,mixed>>,nextRunOn:string}
	 */
	public function plan(DateTimeImmutable $signedOn, array $lines): array {
		$year   = (int) $signedOn->format('Y');
		$month  = (int) $signedOn->format('n');
		$today  = $signedOn->format('Y-m-d');
		$charges = [];

		foreach ($lines as $line) {
			$amount = $line['amountCents'];
			switch ($line['kind']) {
				case self::KIND_ONE_OFF:
					$charges[] = $this->charge(line: $line, amount: $amount, billOn: $today);
					break;
				case self::KIND_HOURS:
					$validUntil = $signedOn->modify('+'.$this->hoursValidMonths.' months')->format('Y-m-d');
					$charges[]  = $this->charge(line: $line, amount: $amount, billOn: $today) + ['validUntil' => $validUntil];
					break;
				case self::KIND_MONTHLY:
					$months = (12 - $month + 1);
					$charges[] = $this->charge(line: $line, amount: ($amount * $months), billOn: $today) + ['period' => $year, 'months' => $months];
					if ($month === $this->billingMonth) {
						$charges[] = $this->charge(line: $line, amount: ($amount * 12), billOn: $today) + ['period' => ($year + 1), 'months' => 12];
					}
					break;
				default:
					throw new InvalidArgumentException('Unknown quote line kind: '.$line['kind']);
			}
		}

		return [
			'charges'   => array_values(array_filter($charges, static fn (array $c): bool => $c['amountCents'] > 0)),
			'nextRunOn' => $this->nextRunOn(signedOn: $signedOn),
		];
	}//end plan()

	/**
	 * The first yearly run after the signing, which bills the following year.
	 *
	 * @param DateTimeImmutable $signedOn Signing date.
	 *
	 * @return string Y-m-d.
	 */
	public function nextRunOn(DateTimeImmutable $signedOn): string {
		$year = (int) $signedOn->format('Y');
		if ((int) $signedOn->format('n') >= $this->billingMonth) {
			// Signed in or after the billing month: that year was billed at signing.
			$year++;
		}

		return sprintf('%04d-%02d-%02d', $year, $this->billingMonth, $this->billingDay);
	}//end nextRunOn()

	/**
	 * Build one charge.
	 *
	 * @param array<string,mixed> $line   The quote line.
	 * @param int                 $amount Amount in cents.
	 * @param string              $billOn Date to bill.
	 *
	 * @return array<string,mixed>
	 */
	private function charge(array $line, int $amount, string $billOn): array {
		return [
			'kind'        => $line['kind'],
			'description' => $line['description'],
			'amountCents' => $amount,
			'billOn'      => $billOn,
		];
	}//end charge()
}//end class
