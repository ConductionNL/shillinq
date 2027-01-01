<?php

/**
 * Scenario tests for the ZZP deduction register of bookkeeping-zzp-tax-regime.
 *
 * The tests read the schema, its calculation and the manifest page the app ships.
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
 * @spec openspec/specs/bookkeeping-zzp-tax-regime/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * A ZzpDeduction names its person and year, adds the starter's deduction only for a starter, and shows every amount.
 */
final class ZzpDeductionScenariosTest extends TestCase {

	/**
	 * The deduction expression the register ships, as its three terms.
	 */
	private const EXPRESSION = '/^@self\.(\w+) \+ \(@self\.(\w+) \? @self\.(\w+) : 0\) \+ @self\.(\w+)$/';

	/**
	 * Scenario: A deduction record names person and year.
	 *
	 * @return void
	 */
	public function testADeductionRecordNamesPersonAndYear(): void {
		$schema = RegisterSchema::schema(slug: 'ZzpDeduction');

		foreach (['personId', 'administrationId', 'year'] as $required) {
			$this->assertContains($required, $schema['required'], $required);
		}

		foreach (['selfEmployedDeduction', 'starterDeduction', 'mkbProfitExemption'] as $amount) {
			$this->assertArrayHasKey($amount, $schema['properties'], $amount);
		}
	}//end testADeductionRecordNamesPersonAndYear()

	/**
	 * Scenario: The starters deduction counts only for a starter.
	 *
	 * @return void
	 */
	public function testTheStartersDeductionCountsOnlyForAStarter(): void {
		$expression = RegisterSchema::schema(slug: 'ZzpDeduction')['x-openregister-calculations']['totalAllowableDeduction']['expr'];
		$this->assertMatchesRegularExpression(pattern: self::EXPRESSION, string: $expression);
		preg_match(self::EXPRESSION, $expression, $fields);

		$total = static function (bool $starter) use ($fields): int {
			$deduction = ['selfEmployedDeduction' => 3750, 'starterDeduction' => 2123, 'mkbProfitExemption' => 1000, 'qualifiesStarters' => $starter];

			return $deduction[$fields[1]] + ($deduction[$fields[2]] === true ? $deduction[$fields[3]] : 0) + $deduction[$fields[4]];
		};

		$this->assertSame(expected: 4750, actual: $total(false));
		$this->assertSame(expected: 6873, actual: $total(true));
		$this->assertSame(['selfEmployedDeduction', 'qualifiesStarters', 'starterDeduction', 'mkbProfitExemption'], array_slice($fields, 1));
	}//end testTheStartersDeductionCountsOnlyForAStarter()

	/**
	 * Scenario: The deduction detail shows every amount.
	 *
	 * @return void
	 */
	public function testTheDeductionDetailShowsEveryAmount(): void {
		$manifest = json_decode((string) file_get_contents(__DIR__.'/../../../src/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
		$pages    = array_column($manifest['pages'], null, 'id');

		$this->assertSame('ZzpDeduction', $pages['ZzpAftrek']['config']['schema']);
		$this->assertSame('ZzpAftrekDetail', $pages['ZzpAftrek']['config']['detailRoute']);

		$content = $pages['ZzpAftrekDetail']['config']['widgets'][0]['content'];
		foreach (['selfEmployedDeduction', 'starterDeduction', 'mkbProfitExemption', 'totalAllowableDeduction'] as $amount) {
			$this->assertContains($amount, $content['include'], $amount);
			$this->assertNotSame('', $content['overrides'][$amount]['label'], $amount);
		}
	}//end testTheDeductionDetailShowsEveryAmount()
}//end class
