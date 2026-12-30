<?php

/**
 * Tests for the statement predicates of NationalExtraStatementRules.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Support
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

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Checks\NationalExtraTailChecks;
use OCA\Shillinq\Standards\Support\NationalExtraStatementRules;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The predicates of the trait, called through the check class that uses it.
 *
 * @covers \OCA\Shillinq\Standards\Support\NationalExtraStatementRules
 */
final class NationalExtraStatementRulesTest extends TestCase {

	/**
	 * Run one predicate of NationalExtraStatementRules on an object.
	 *
	 * @param string               $name The predicate's method name.
	 * @param array<string, mixed> $o    The object.
	 *
	 * @return bool
	 */
	private function check(string $name, array $o): bool {
		$this->assertContains(NationalExtraStatementRules::class, class_uses(NationalExtraTailChecks::class));
		$method = new ReflectionMethod(NationalExtraTailChecks::class, $name);

		return (bool)$method->invoke(null, $o);
	}

	/**
	 * Art. 2423 c.c. needs euro as the currency (any letter case) and the rounding flag set.
	 *
	 * @return void
	 */
	public function testItalianStatementsAreInEuroAndMayBeRounded(): void {
		$ok = ['currency' => 'eur', 'roundedToEuro' => true];
		$this->assertTrue($this->check('itCcArt2423EuroRounding', $ok));
		$this->assertFalse($this->check('itCcArt2423EuroRounding', ['currency' => 'USD'] + $ok));
		$this->assertFalse($this->check('itCcArt2423EuroRounding', ['roundedToEuro' => false] + $ok));
		$this->assertFalse($this->check('itCcArt2423EuroRounding', ['currency' => ''] + $ok));
	}

	/**
	 * OIC 12 needs the balance sheet, the income statement and the notes, each named once in the components.
	 *
	 * @return void
	 */
	public function testOic12NeedsAllThreeComponents(): void {
		$this->assertTrue($this->check('itOic12StatementStructure', ['components' => ['Balance', 'PNL', ' notes ']]));
		$this->assertFalse($this->check('itOic12StatementStructure', ['components' => ['balance', 'pnl']]));
		$this->assertFalse($this->check('itOic12StatementStructure', []));
	}
}
