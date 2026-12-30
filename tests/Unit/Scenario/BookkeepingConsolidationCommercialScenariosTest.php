<?php

/**
 * Scenario test for the goodwill and badwill figures of the
 * bookkeeping-consolidation-commercial spec.
 *
 * The goodwill amount is a declared calculation on the Goodwill schema,
 * evaluated by OpenRegister on save. This suite reads the shipped expression
 * and evaluates it for the amounts of the two acquisition scenarios.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-consolidation-commercial/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * The declared goodwill calculation of an acquisition.
 */
final class BookkeepingConsolidationCommercialScenariosTest extends TestCase {

	/**
	 * Read the declared goodwill expression from the register fragment.
	 *
	 * @return string The expression.
	 */
	private function expression(): string {
		$path = (__DIR__ . '/../../../lib/Settings/register.d/bookkeeping-consolidation-commercial.json');
		$fragment = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		return $fragment['components']['schemas']['Goodwill']['x-openregister-calculations']['goodwillAmount']['expr'];
	}

	/**
	 * Evaluate the declared `@self.a - @self.b` expression for one acquisition.
	 *
	 * @param float $purchasePrice The price paid.
	 * @param float $fairValue     The fair value of the identifiable net assets.
	 *
	 * @return float The goodwill amount.
	 */
	private function goodwillFor(float $purchasePrice, float $fairValue): float {
		$matched = preg_match('/^@self\.(\w+) - @self\.(\w+)$/', $this->expression(), $parts);
		self::assertSame(1, $matched, 'the expression is a difference of two properties');
		$object = ['purchasePrice' => $purchasePrice, 'fairValueNetAssetsAcquired' => $fairValue];
		self::assertArrayHasKey($parts[1], $object);
		self::assertArrayHasKey($parts[2], $object);
		return ($object[$parts[1]] - $object[$parts[2]]);
	}

	/**
	 * Holding BV pays 1,500,000 for net assets of 1,000,000: goodwill 500,000.
	 *
	 * @return void
	 */
	public function testGoodwillIsThePriceAboveTheFairValue(): void {
		self::assertSame(500000.0, $this->goodwillFor(1500000.0, 1000000.0));
	}

	/**
	 * A price of 800,000 for net assets of 1,000,000 gives badwill of -200,000.
	 *
	 * @return void
	 */
	public function testBadwillIsNegative(): void {
		self::assertSame(-200000.0, $this->goodwillFor(800000.0, 1000000.0));
	}
}
