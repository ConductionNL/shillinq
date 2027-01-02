<?php

/**
 * Unit tests for FinancialDashboardTemplateRender.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Shillinq\Service\FinancialDashboardTemplateFigures;
use OCA\Shillinq\Service\FinancialDashboardTemplateRender;
use PHPUnit\Framework\TestCase;
use DateTimeImmutable;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Renders the template once per month through the engine and reads the series.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class FinancialDashboardTemplateRenderTest extends TestCase {

	/**
	 * The periods the engine was asked for, as `from..to`.
	 *
	 * @var list<string>
	 */
	private array $periods = [];

	/**
	 * A render service over the given stored templates, with an engine answering per month.
	 *
	 * @param list<array<string, mixed>> $templates The templates the object service finds.
	 *
	 * @return FinancialDashboardTemplateRender
	 */
	private function render(array $templates): FinancialDashboardTemplateRender {
		$objects = new class ($templates) {
			/**
			 * Build the fake object service.
			 *
			 * @param list<array<string, mixed>> $templates The stored templates.
			 */
			public function __construct(private array $templates) {
			}

			/**
			 * Select the register.
			 *
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * Select the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * The stored templates with the asked slug.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $query): array {
				return array_values(array_filter($this->templates, static fn (array $t): bool => $t['slug'] === $query['filters']['slug']));
			}
		};

		$generator = $this->createStub(ReportTemplateGenerator::class);
		$generator->method('generate')->willReturnCallback(
			function (array $template, ReportPeriod $period, string $format): array {
				$this->periods[] = $period->from . '..' . $period->to;
				$revenue = 0;
				if (substr($period->from, 5, 2) === '04') {
					$revenue = 360;
				}

				$render = [
					'sections' => [
						['key' => 'ledgerByClass', 'table' => ['columns' => ['t', 'credit', 'debit', 'Total'], 'rows' => [['revenue', $revenue, 0, $revenue]]]],
						['key' => 'cashMovements', 'groups' => [['key' => 'debit', 'value' => 10], ['key' => 'credit', 'value' => 0]]],
						['key' => 'cashPosition', 'groups' => [['key' => 'debit', 'value' => 900], ['key' => 'credit', 'value' => 125.5]]],
					],
				];
				$open = ['financial-open-receivables' => [3, 1845], 'financial-open-payables' => [1, 484], 'financial-open-supplier-invoices' => [2, 12110]];
				if (isset($open[$template['slug']]) === true) {
					[$count, $amount] = $open[$template['slug']];
					$render = [
						'sections' => [
							['key' => 'openAmount', 'groups' => [['key' => 'issued', 'value' => ($amount - 10)], ['key' => 'overdue', 'value' => 10]]],
							['key' => 'openCount', 'groups' => [['key' => 'issued', 'value' => ($count - 1)], ['key' => 'overdue', 'value' => 1]]],
						],
					];
				}

				return ['bytes' => (string)json_encode($render)];
			}
		);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnMap([[ReportTemplateGenerator::class, $generator], ['OCA\OpenRegister\Service\ObjectService', $objects]]);

		return new FinancialDashboardTemplateRender($container, new FinancialDashboardTemplateFigures());
	}//end render()

	/**
	 * Each month of the range is one render over that whole month.
	 *
	 * @return void
	 */
	public function testEachMonthIsRenderedOverItsWholeMonth(): void {
		$series = $this->render([['slug' => 'financial-dashboard', 'sections' => []]])->series('2026-02-15', '2026-04-03');

		self::assertSame(['2026-02-01..2026-02-28', '2026-03-01..2026-03-31', '2026-04-01..2026-04-30'], $this->periods);
		self::assertSame(['2026-02', '2026-03', '2026-04'], $series['months']);
		self::assertSame([0.0, 0.0, 360.0], $series['revenue']);
		self::assertSame([10.0, 10.0, 10.0], $series['cashIn']);
	}//end testEachMonthIsRenderedOverItsWholeMonth()

	/**
	 * Months the dashboard service resolved are rendered as given, gaps included.
	 *
	 * @return void
	 */
	public function testGivenMonthsAreRenderedAsGiven(): void {
		$series = $this->render([['slug' => 'financial-dashboard']])->seriesForMonths(['2025-12', '2026-04']);

		self::assertSame(['2025-12-01..2025-12-31', '2026-04-01..2026-04-30'], $this->periods);
		self::assertSame([0.0, 360.0], $series['revenue']);
		self::assertSame([null, 100.0], $series['marginPct']);
	}//end testGivenMonthsAreRenderedAsGiven()

	/**
	 * A missing template says so instead of rendering nothing.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsReported(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('financial-dashboard is not installed');

		$this->render([['slug' => 'other-report']])->series('2026-02-01', '2026-02-28');
	}//end testAMissingTemplateIsReported()
	/**
	 * The point-in-time figures come from the four templates, each rendered over the current month.
	 *
	 * @return void
	 */
	public function testPointInTimeFiguresComeFromTheFourTemplates(): void {
		$templates = [
			['slug' => 'financial-dashboard'],
			['slug' => 'financial-open-receivables'],
			['slug' => 'financial-open-payables'],
			['slug' => 'financial-open-supplier-invoices'],
		];

		$figures = $this->render($templates)->pointInTime(new DateTimeImmutable('2026-04-17'));

		self::assertSame(array_fill(0, 4, '2026-04-01..2026-04-30'), $this->periods);
		self::assertSame(['count' => 3, 'amount' => 1845.0], $figures['openDebtors']);
		self::assertSame(['count' => 3, 'amount' => 605.1], $figures['openCreditors'], 'the AP transaction plus two invoices of 121.10 in cents');
		self::assertSame(774.5, $figures['cashPosition']);
	}//end testPointInTimeFiguresComeFromTheFourTemplates()

	/**
	 * A missing open-items template is named, so the import can be repaired.
	 *
	 * @return void
	 */
	public function testAMissingOpenItemsTemplateIsNamed(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('financial-open-payables is not installed');

		$this->render([['slug' => 'financial-dashboard'], ['slug' => 'financial-open-receivables']])->pointInTime(new DateTimeImmutable('2026-04-17'));
	}//end testAMissingOpenItemsTemplateIsNamed()
}//end class
