<?php

/**
 * Tails of the reporting value holders and configuration readers.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting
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

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\CostSource\SubjectCostSourceConfiguration;
use OCA\Shillinq\Reporting\Generator\StatementRun;
use OCA\Shillinq\Reporting\ReportSection;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

/**
 * A readable cost-source file that cannot be read gives no sources, and a
 * statement run starts empty over its section and currency.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SubjectCostSourceConfiguration::class)]
#[CoversClass(StatementRun::class)]
#[UsesClass(ReportSection::class)]
final class ReportingConfigurationTailTest extends TestCase {

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * A file that passes is_readable() but whose read fails gives no sources.
	 *
	 * @return void
	 */
	public function testAFailedReadGivesNoSources(): void {
		$file = __DIR__ . '/../../../lib/Settings/subject-cost-sources.json';
		self::assertNotSame([], (new SubjectCostSourceConfiguration(file: $file))->sources(), 'The shipped file must configure sources.');

		$read = [];
		FunctionShadow::set(
			'file_get_contents',
			static function (string $path) use (&$read): false {
				$read[] = $path;
				return false;
			}
		);

		self::assertSame([], (new SubjectCostSourceConfiguration(file: $file))->sources());
		self::assertSame([$file], $read);

	}//end testAFailedReadGivesNoSources()

	/**
	 * A statement run holds its section and currency, with zero totals.
	 *
	 * @return void
	 */
	public function testAStatementRunStartsEmpty(): void {
		$section = new ReportSection();
		$run = new StatementRun(section: $section, currency: 'USD');

		self::assertSame($section, $run->section);
		self::assertSame('USD', $run->currency);
		self::assertSame(0.0, $run->debitTotal);
		self::assertSame(0.0, $run->creditTotal);

	}//end testAStatementRunStartsEmpty()
}//end class
