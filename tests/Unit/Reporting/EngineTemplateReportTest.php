<?php

/**
 * Tests for EngineTemplateReport: a catalogue report rendered by
 * OpenRegister's report engine.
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
 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\EngineTemplateReport;
use OCA\Shillinq\Reporting\ReportCatalogue;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The trial balance renders through the engine with the request's administration and period.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class EngineTemplateReportTest extends TestCase {

	/**
	 * The options each render passed to the engine.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $runs = [];

	/**
	 * A container with an object service that knows the given templates, and the engine renderer when asked.
	 *
	 * @param list<mixed> $templates The rows the template lookup answers.
	 * @param bool        $renderer  Whether OpenRegister offers the renderer.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $templates, bool $renderer=true): ContainerInterface {
		$runs = &$this->runs;
		$engine = new class($runs) {
			/**
			 * @var list<array<string, mixed>> The options of each run.
			 */
			private array $runs;

			/**
			 * @param list<array<string, mixed>> $runs The runs, by reference.
			 */
			public function __construct(array &$runs) {
				$this->runs = &$runs;
			}

			/**
			 * @param array<string, mixed> $options The options.
			 * @param mixed                $now     The moment.
			 *
			 * @return array{bytes: string, rowCount: int, extension: string}
			 */
			public function run(array $options, mixed $now): array {
				$this->runs[] = $options;
				$bytes = 'accountNumber,debit';
				if ($options['format'] === 'json') {
					$bytes = '{"version":1,"sections":[{"key":"result","type":"metric","metric":{"value":12.5}}]}';
				}

				return ['bytes' => $bytes, 'rowCount' => 0, 'extension' => $options['format']];
			}
		};
		$objects = new class($templates) {
			/**
			 * @var array<string, mixed> The last query.
			 */
			public array $query = [];

			/**
			 * @param list<mixed> $templates The rows.
			 */
			public function __construct(private readonly array $templates) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->query['register'] = $register;
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->query['schema'] = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return list<mixed>
			 */
			public function findAll(array $config): array {
				$this->query['config'] = $config;
				return $this->templates;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id !== EngineTemplateReport::RENDERER || $renderer);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === EngineTemplateReport::RENDERER ? $engine : $objects
		);

		return $container;

	}//end container()

	/**
	 * A render passes the template's id, the format and the administration and period as parameters.
	 *
	 * @return void
	 */
	public function testItRendersTheTemplateWithTheAdministrationAndPeriod(): void {
		$report = new EngineTemplateReport('trial-balance', 'statement-trial-balance', $this->container([['@self' => ['id' => 'uuid-tb']]]));

		$file = $report->generate(['administrationId' => 'adm-1', 'period' => '2026-Q1'], 'xlsx');

		self::assertSame('uuid-tb', $this->runs[0]['templateId']);
		self::assertSame('xlsx', $this->runs[0]['format']);
		self::assertSame(['administrationId' => 'adm-1', 'periodId' => '2026-Q1'], $this->runs[0]['parameters']);
		self::assertSame('trial-balance-2026-Q1.xlsx', $file->fileName);
		self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $file->mimeType);
		self::assertSame('accountNumber,debit', $file->content);

	}//end testItRendersTheTemplateWithTheAdministrationAndPeriod()

	/**
	 * A template that declares `from` and `to` also gets the period's first and last day.
	 *
	 * @return void
	 */
	public function testADateRangeTemplateGetsThePeriodsDays(): void {
		$row    = ['@self' => ['id' => 'uuid-cf'], 'parameters' => [['name' => 'administrationId'], ['name' => 'from'], ['name' => 'to']]];
		$report = new EngineTemplateReport('cash-flow-statement', 'statement-cash-flow-statement', $this->container([$row]));

		$report->generate(['administrationId' => 'adm-1', 'period' => '2026-Q3'], 'csv');

		$expected = ['administrationId' => 'adm-1', 'periodId' => '2026-Q3', 'from' => '2026-07-01', 'to' => '2026-09-30'];
		self::assertSame($expected, $this->runs[0]['parameters']);

	}//end testADateRangeTemplateGetsThePeriodsDays()

	/**
	 * The json document renders for the given days and is read by section key.
	 *
	 * @return void
	 */
	public function testTheJsonDocumentRendersForAnExplicitRange(): void {
		$row    = ['@self' => ['id' => 'uuid-cf'], 'parameters' => [['name' => 'administrationId'], ['name' => 'from'], ['name' => 'to']]];
		$report = new EngineTemplateReport('cash-flow-statement', 'statement-cash-flow-statement', $this->container([$row]));

		$document = $report->document('adm-1', ['from' => '2026-02-01', 'to' => '2026-03-15']);

		self::assertSame('json', $this->runs[0]['format']);
		self::assertSame('uuid-cf', $this->runs[0]['templateId']);
		self::assertSame(['administrationId' => 'adm-1', 'from' => '2026-02-01', 'to' => '2026-03-15'], $this->runs[0]['parameters']);
		self::assertSame(12.5, $document->metric('result'));

	}//end testTheJsonDocumentRendersForAnExplicitRange()

	/**
	 * The json document is refused without the engine, and when the engine answers no document.
	 *
	 * @return void
	 */
	public function testTheJsonDocumentIsRefusedWithoutTheEngine(): void {
		$report = new EngineTemplateReport('cash-flow-statement', 'statement-cash-flow-statement', $this->container([['@self' => ['id' => 'x']]], false));

		$this->expectException(RuntimeException::class);
		$report->document('adm-1', ['from' => '2026-02-01', 'to' => '2026-03-15']);

	}//end testTheJsonDocumentIsRefusedWithoutTheEngine()

	/**
	 * A date-range template refuses a period it cannot turn into days, before anything renders.
	 *
	 * @return void
	 */
	public function testADateRangeTemplateRefusesAPeriodWithoutDays(): void {
		$row    = ['@self' => ['id' => 'uuid-cf'], 'parameters' => [['name' => 'from'], ['name' => 'to']]];
		$report = new EngineTemplateReport('cash-flow-statement', 'statement-cash-flow-statement', $this->container([$row]));

		try {
			$report->generate(['administrationId' => 'adm-1', 'period' => 'last-week'], 'csv');
			self::fail('a period without days must be refused');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('statement-cash-flow-statement', $e->getMessage());
		}

		self::assertSame([], $this->runs);

	}//end testADateRangeTemplateRefusesAPeriodWithoutDays()

	/**
	 * The cash flow statement is a catalogue entry on its engine template, in every engine format.
	 *
	 * @return void
	 */
	public function testTheCashFlowStatementEntryNamesItsTemplate(): void {
		$entry = ReportCatalogue::byId('cash-flow-statement');

		self::assertSame('statement-cash-flow-statement', $entry['engineTemplate']);
		self::assertSame('statements', $entry['category']);
		self::assertSame(EngineTemplateReport::supportedFormats(), $entry['formats']);

		$row     = ['@self' => ['id' => 'uuid-cf'], 'parameters' => [['name' => 'administrationId'], ['name' => 'from'], ['name' => 'to']]];
		$reports = ReportCatalogue::engineReports($this->container([$row]));
		$file    = $reports['cash-flow-statement']->generate(['administrationId' => 'adm-1', 'period' => '2026'], 'pdf');

		self::assertSame('uuid-cf', $this->runs[0]['templateId']);
		self::assertSame('2026-12-31', $this->runs[0]['parameters']['to']);
		self::assertSame('cash-flow-statement-2026.pdf', $file->fileName);

	}//end testTheCashFlowStatementEntryNamesItsTemplate()

	/**
	 * A year, a quarter and a month turn into their first and last day; anything else into null.
	 *
	 * @return void
	 */
	public function testThePeriodWindow(): void {
		self::assertSame(['from' => '2026-01-01', 'to' => '2026-12-31'], EngineTemplateReport::periodWindow(period: '2026'));
		self::assertSame(['from' => '2026-10-01', 'to' => '2026-12-31'], EngineTemplateReport::periodWindow(period: '2026-Q4'));
		self::assertSame(['from' => '2028-02-01', 'to' => '2028-02-29'], EngineTemplateReport::periodWindow(period: '2028-02'));
		self::assertNull(EngineTemplateReport::periodWindow(period: '2026-13'));
		self::assertNull(EngineTemplateReport::periodWindow(period: ''));

	}//end testThePeriodWindow()

	/**
	 * Without the renderer or without the installed template a render fails with a reason.
	 *
	 * @return void
	 */
	public function testItRefusesWithoutTheEngineOrTheTemplate(): void {
		try {
			(new EngineTemplateReport('trial-balance', 'statement-trial-balance', $this->container([['id' => 'x']], false)))->generate([], 'csv');
			self::fail('a render without the engine must fail');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('cannot render report templates', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('statement-trial-balance is not installed');
		(new EngineTemplateReport('trial-balance', 'statement-trial-balance', $this->container([['name' => 'no id']])))->generate([], 'csv');

	}//end testItRefusesWithoutTheEngineOrTheTemplate()

	/**
	 * The trial balance's catalogue entry names the template and offers every engine format.
	 *
	 * @return void
	 */
	public function testTheTrialBalanceEntryNamesItsTemplate(): void {
		$entry = ReportCatalogue::byId('trial-balance');

		self::assertSame('statement-trial-balance', $entry['engineTemplate']);
		self::assertSame([], array_values(array_diff(EngineTemplateReport::supportedFormats(), $entry['formats'])));

		$reports = ReportCatalogue::engineReports($this->container([['id' => 'uuid-tb']]));
		self::assertSame(['cash-flow-statement', 'trial-balance'], array_keys($reports));
		$reports['trial-balance']->generate(['administrationId' => 'adm-1', 'period' => 'p'], 'csv');
		self::assertSame('uuid-tb', $this->runs[0]['templateId']);

	}//end testTheTrialBalanceEntryNamesItsTemplate()
}//end class
