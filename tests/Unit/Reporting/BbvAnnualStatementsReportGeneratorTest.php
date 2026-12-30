<?php

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use InvalidArgumentException;
use OCA\Shillinq\Reporting\Generator\BbvAnnualStatementsReportGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The BBV annual statements generator names the fiscal year it renders and offers the engine's formats.
 *
 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
 */
#[CoversClass(BbvAnnualStatementsReportGenerator::class)]
final class BbvAnnualStatementsReportGeneratorTest extends TestCase {

	public static function periods(): array {
		return [
			'plain year' => ['2026', 2026],
			'prefixed year' => ['FY2027', 2027],
			'year inside a range' => ['2025-2026', 2025],
		];
	}//end periods()

	#[DataProvider('periods')]
	public function testThePeriodNamesTheFiscalYear(string $period, int $year): void {
		self::assertSame($year, BbvAnnualStatementsReportGenerator::fiscalYearOf(period: $period));
	}//end testThePeriodNamesTheFiscalYear()

	public function testAPeriodWithoutAYearIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		BbvAnnualStatementsReportGenerator::fiscalYearOf(period: 'last year');
	}//end testAPeriodWithoutAYearIsRefused()

	public function testItServesTheCatalogueTypeInTheEnginesFormats(): void {
		self::assertSame('bbv-jaarstukken', BbvAnnualStatementsReportGenerator::reportType());
		self::assertSame(['pdf', 'xlsx', 'ods', 'csv', 'html'], BbvAnnualStatementsReportGenerator::supportedFormats());
	}//end testItServesTheCatalogueTypeInTheEnginesFormats()
}//end class
