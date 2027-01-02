<?php

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Shillinq\Reporting\Generator\BbvAnnualStatementsReportGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The BBV annual statements generator names the fiscal year it renders and offers the engine's formats.
 *
 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(BbvAnnualStatementsReportGenerator::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Model\GeneratedFile::class)]
final class BbvAnnualStatementsReportGeneratorTest extends TestCase {

	/**
	 * Period strings and the fiscal year each names.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function periods(): array {
		return [
			'plain year' => ['2026', 2026],
			'prefixed year' => ['FY2027', 2027],
			'year inside a range' => ['2025-2026', 2025],
		];
	}//end periods()

	/**
	 * The first four-digit year of the period is the fiscal year.
	 *
	 * @param string $period The period string handed to the generator.
	 * @param int    $year   The fiscal year it must name.
	 *
	 * @return void
	 */
	#[DataProvider('periods')]
	public function testThePeriodNamesTheFiscalYear(string $period, int $year): void {
		self::assertSame($year, BbvAnnualStatementsReportGenerator::fiscalYearOf(period: $period));
	}//end testThePeriodNamesTheFiscalYear()

	/**
	 * A period with no year cannot select a fiscal year.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutAYearIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		BbvAnnualStatementsReportGenerator::fiscalYearOf(period: 'last year');
	}//end testAPeriodWithoutAYearIsRefused()

	/**
	 * The generator answers the catalogue type in the engine's output formats.
	 *
	 * @return void
	 */
	public function testItServesTheCatalogueTypeInTheEnginesFormats(): void {
		self::assertSame('bbv-jaarstukken', BbvAnnualStatementsReportGenerator::reportType());
		self::assertSame(['pdf', 'xlsx', 'ods', 'csv', 'html'], BbvAnnualStatementsReportGenerator::supportedFormats());
	}//end testItServesTheCatalogueTypeInTheEnginesFormats()

	/**
	 * A generator over a fake object service holding these rows and a recording engine.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows the template lookup returns.
	 * @param object                           $log  Receives the engine's call under `call`.
	 *
	 * @return BbvAnnualStatementsReportGenerator The generator.
	 */
	private function generatorOver(array $rows, object $log): BbvAnnualStatementsReportGenerator {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->expects($this->once())->method('findAll')
			->with(['limit' => 1, 'filters' => ['slug' => 'statement-bbv-annual-statements']])
			->willReturn($rows);

		$engine = new class ($log) extends ReportTemplateGenerator {
			/**
			 * Hold the log that records the call.
			 *
			 * @param object $log The log.
			 */
			public function __construct(private object $log) {
			}

			/**
			 * Record the call and answer fixed bytes.
			 *
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod         $period   The period.
			 * @param string               $format   The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->log->call = [$template, $period, $format];

				return ['mime' => 'application/pdf', 'filename' => 'x.pdf', 'bytes' => 'PDF-BYTES'];
			}
		};

		return new BbvAnnualStatementsReportGenerator(
			container: $this->createMock(type: ContainerInterface::class),
			logger: $this->createMock(type: LoggerInterface::class),
			objectService: $objects,
			engine: $engine,
		);
	}//end generatorOver()

	/**
	 * The stored template is rendered with the fiscal year bound and the period of that year.
	 *
	 * @return void
	 */
	public function testItRendersTheStoredTemplateForTheFiscalYearOfThePeriod(): void {
		$log = new \stdClass();
		$row = [
			'slug' => 'statement-bbv-annual-statements',
			'fiscalYearStart' => 4,
			'parameters' => [['name' => 'fiscalYear', 'type' => 'integer', 'required' => true]],
			'sections' => [['title' => 'Statements', 'filters' => ['fiscalYear' => ['$param' => 'fiscalYear']]]],
		];
		$generator = $this->generatorOver(rows: [$row], log: $log);

		$file = $generator->generate(context: ['period' => 'FY2027', 'administrationId' => 'adm1'], format: 'pdf');

		[$template, $period, $format] = $log->call;
		$this->assertStringContainsString('2027', (string)json_encode($template), 'The fiscal year reaches the template.');
		$this->assertSame('2026-04-01', $period->from, 'A fiscal year starting in April ends in the named year.');
		$this->assertSame('pdf', $format);
		$this->assertSame('application/pdf', $file->mimeType);
		$this->assertSame('PDF-BYTES', $file->content);
		$this->assertSame('pdf', $file->format);
		$this->assertSame('bbv-jaarstukken-FY2027.pdf', $file->fileName);
	}//end testItRendersTheStoredTemplateForTheFiscalYearOfThePeriod()

	/**
	 * A template that is not stored is refused by name and nothing is rendered.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsRefused(): void {
		$log = new \stdClass();
		$generator = $this->generatorOver(rows: [], log: $log);

		try {
			$generator->generate(context: ['period' => '2026'], format: 'pdf');
			$this->fail('A missing template must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('statement-bbv-annual-statements is not installed', $e->getMessage());
		}

		$this->assertFalse(isset($log->call));
	}//end testAMissingTemplateIsRefused()

	/**
	 * A period without a year is refused before the template is looked up.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutAYearIsRefusedBeforeTheLookup(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$generator = new BbvAnnualStatementsReportGenerator(
			container: $this->createMock(type: ContainerInterface::class),
			logger: $this->createMock(type: LoggerInterface::class),
			objectService: $objects,
		);

		$this->expectException(InvalidArgumentException::class);

		$generator->generate(context: ['period' => 'last year'], format: 'pdf');
	}//end testAPeriodWithoutAYearIsRefusedBeforeTheLookup()
}//end class
