<?php

/**
 * Rates live in the register: no database mapper may carry a rate table of its own.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rate-card-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scans `lib/Db` for a mapper or entity that names a rate table.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class NoParallelRateTableTest extends TestCase {

	/**
	 * The names a parallel rate table would take.
	 *
	 * @var string
	 */
	private const RATE_TABLE_NAME = '/rate[_]?card|rate[_]?schedule|rate[_]?master|billing[_]?rate/i';

	/**
	 * The pattern catches the names the spec lists, so a clean scan means something.
	 *
	 * @return void
	 */
	public function testThePatternNamesTheForbiddenTables(): void {
		foreach (['RateCardMapper', 'rate_schedule', 'RateMasterMapper', 'billing_rate_table', 'BillingRates'] as $name) {
			self::assertSame(1, preg_match(self::RATE_TABLE_NAME, $name), $name.' must be caught.');
		}

		self::assertSame(0, preg_match(self::RATE_TABLE_NAME, 'InvoiceMapper'));
	}//end testThePatternNamesTheForbiddenTables()

	/**
	 * No file under lib/Db is named after a rate table, and none declares a class that is.
	 *
	 * @spec openspec/specs/rate-card-management/spec.md#scenario-reviewer-confirms-no-parallel-rate-table
	 *
	 * @return void
	 */
	public function testNoMapperNamesAParallelRateTable(): void {
		$root  = dirname(__DIR__, 3).'/lib/Db';
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			$hit    = preg_match(self::RATE_TABLE_NAME, $file->getFilename()) === 1
				|| preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+\w*(?:rate[_]?card|rate[_]?schedule|rate[_]?master|billing[_]?rate)/im', $source) === 1;
			if ($hit === true) {
				$found[] = substr($file->getPathname(), (strlen($root) + 1));
			}
		}

		self::assertSame([], $found, 'A rate table lives in the register, not in lib/Db.');
	}//end testNoMapperNamesAParallelRateTable()
}//end class
