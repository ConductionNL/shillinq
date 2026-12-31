<?php

/**
 * Unit tests for the OecdFileGeneratorSupport trait helpers.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use DateTimeZone;
use OCA\Shillinq\Service\Cbcr\OecdFileGeneratorSupport;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class OecdFileGeneratorSupportTest extends TestCase {
	/**
	 * Harness exposing the trait's private helpers.
	 *
	 * @return object
	 */
	private function harness(): object {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);

		return new class ($l10n) {
			use OecdFileGeneratorSupport;

			public function __construct(private object $l10n) {
			}

			public function failing(array $results): array {
				return $this->failingBlockingChecks($results);
			}

			public function errors(array $errors): string {
				return self::firstSchemaErrors($errors);
			}

			public function now(): \DateTimeImmutable {
				return self::utcNow();
			}

			public function year(array $return): string {
				return self::fiscalYearOf($return);
			}
		};

	}//end harness()

	/**
	 * Only failed mandatory checks block, each with its translated statement.
	 *
	 * @return void
	 */
	public function testOnlyFailedMandatoryChecksBlock(): void {
		$results = [
			['id' => 'C1', 'passed' => false, 'severity' => 'mandatory', 'statement' => 'Totals add up'],
			['id' => 'C2', 'passed' => true, 'severity' => 'mandatory', 'statement' => 'ok'],
			['id' => 'C3', 'passed' => false, 'severity' => 'advisory', 'statement' => 'soft'],
			['id' => 'C4', 'passed' => false, 'severity' => 'mandatory', 'statement' => '100% matched'],
		];

		self::assertSame(['C1: T:Totals add up', 'C4: T:100%% matched'], $this->harness()->failing($results));
		self::assertSame([], $this->harness()->failing([]));

	}//end testOnlyFailedMandatoryChecksBlock()

	/**
	 * At most three schema errors are listed, with line numbers when known.
	 *
	 * @return void
	 */
	public function testFirstSchemaErrorsLimitsToThreeAndPrefixesLines(): void {
		$errors = [
			['message' => 'one', 'line' => 12],
			['message' => 'two', 'line' => 0],
			['message' => 'three', 'line' => 3],
			['message' => 'four', 'line' => 4],
		];

		self::assertSame('Line 12: one two Line 3: three', $this->harness()->errors($errors));
		self::assertSame('', $this->harness()->errors([]));

	}//end testFirstSchemaErrorsLimitsToThreeAndPrefixesLines()

	/**
	 * The clock is UTC.
	 *
	 * @return void
	 */
	public function testUtcNowIsUtc(): void {
		self::assertSame('UTC', $this->harness()->now()->getTimezone()->getName());
		self::assertInstanceOf(DateTimeZone::class, $this->harness()->now()->getTimezone());

	}//end testUtcNowIsUtc()

	/**
	 * The fiscal year is the first four digits of the period, else 0000.
	 *
	 * @return void
	 */
	public function testFiscalYearOfPeriod(): void {
		$h = $this->harness();
		self::assertSame('2026', $h->year(['period' => 'FY2026']));
		self::assertSame('2025', $h->year(['period' => '2025-01-01/2025-12-31']));
		self::assertSame('0000', $h->year(['period' => 'next']));
		self::assertSame('0000', $h->year([]));

	}//end testFiscalYearOfPeriod()
}//end class
