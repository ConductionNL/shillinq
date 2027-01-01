<?php

/**
 * The engine-backed spend views bind the administration, keep the backfill gate and shape the figures.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Shillinq\Kernel\Contracts\GlLineAdministrationBackfillInterface;
use OCA\Shillinq\Service\SpendReportEngine;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Shillinq\Service\SpendReportEngine
 */
final class SpendReportEngineTest extends TestCase {
	/**
	 * What the generator was asked, one entry per render.
	 *
	 * @var array<int,array{template:array<string,mixed>,period:ReportPeriod,format:string}>
	 */
	private array $asked = [];

	/**
	 * Build the class over a generator that answers a fixed four-section document.
	 *
	 * @param string $gate The backfill gate value in app config.
	 *
	 * @return SpendReportEngine
	 */
	private function engine(string $gate = GlLineAdministrationBackfillInterface::GATE_CONTRACT_VERSION): SpendReportEngine {
		$test = $this;
		$generator = new class($test) extends ReportTemplateGenerator {
			public function __construct(
				private readonly SpendReportEngineTest $test,
			) {
			}

			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->test->record(template: $template, period: $period, format: $format);
				$document = ['sections' => [
					['groups' => [['key' => 'v1', 'value' => 10.5], ['key' => 'v2', 'value' => 4.5]]],
					['groups' => [['key' => '4000', 'value' => 7]]],
					['groups' => []],
					['groups' => [['key' => '2026-01', 'value' => 3], ['key' => '2026-02', 'value' => 2]]],
				]];

				return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => json_encode($document)];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([[ReportTemplateGenerator::class, $generator]]);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($gate);

		return new SpendReportEngine(container: $container, appConfig: $appConfig, logger: $this->createMock(LoggerInterface::class));
	}

	/**
	 * Remember one generator call.
	 *
	 * @param array<string,mixed> $template The template handed over.
	 * @param ReportPeriod $period The period.
	 * @param string $format The format.
	 *
	 * @return void
	 */
	public function record(array $template, ReportPeriod $period, string $format): void {
		$this->asked[] = ['template' => $template, 'period' => $period, 'format' => $format];

	}//end record()

	/**
	 * The supplier view is shaped as groups, a total and a backend.
	 *
	 * @return void
	 */
	public function testSupplierViewShapesGroupsAndTotal(): void {
		$result = $this->engine()->spendBySupplier(administrationId: 'ADM-1');

		$this->assertSame('supplier', $result['dimension']);
		$this->assertSame([['key' => 'v1', 'amount' => 10.5], ['key' => 'v2', 'amount' => 4.5]], $result['groups']);
		$this->assertSame(15.0, $result['total']);
		$this->assertSame('report-engine', $result['backend']);

	}//end testSupplierViewShapesGroupsAndTotal()

	/**
	 * Each GL-backed dimension reads its own section.
	 *
	 * @return void
	 */
	public function testGlViewsReadTheirOwnSection(): void {
		$engine = $this->engine();

		$this->assertSame(7.0, $engine->spendByCategory(administrationId: 'ADM-1')['total']);
		$this->assertSame([], $engine->spendByCostCentre(administrationId: 'ADM-1')['groups']);
		$this->assertSame(5.0, $engine->spendByPeriod(administrationId: 'ADM-1')['total']);

	}//end testGlViewsReadTheirOwnSection()

	/**
	 * The administration is bound into every section filter, with the widest period, as json.
	 *
	 * @return void
	 */
	public function testAdministrationIsBoundIntoEverySection(): void {
		$this->engine()->spendBySupplier(administrationId: 'ADM-9');

		$this->assertCount(1, $this->asked);
		$this->assertSame('json', $this->asked[0]['format']);
		$this->assertSame('1970-01-01', $this->asked[0]['period']->from);
		$this->assertSame('9998-12-31', $this->asked[0]['period']->to);
		$this->assertCount(4, $this->asked[0]['template']['sections']);
		foreach ($this->asked[0]['template']['sections'] as $section) {
			$this->assertSame('ADM-9', $section['filters']['administrationId']);
		}

	}//end testAdministrationIsBoundIntoEverySection()

	/**
	 * All four views of one administration cost one render.
	 *
	 * @return void
	 */
	public function testOneRenderServesEveryView(): void {
		$engine = $this->engine();
		$engine->spendBySupplier(administrationId: 'ADM-1');
		$engine->spendByCategory(administrationId: 'ADM-1');
		$engine->spendByPeriod(administrationId: 'ADM-1');
		$this->assertCount(1, $this->asked);

		$engine->spendBySupplier(administrationId: 'ADM-2');
		$this->assertCount(2, $this->asked);

	}//end testOneRenderServesEveryView()

	/**
	 * A shut backfill gate refuses the GL views and never reaches the engine.
	 *
	 * @return void
	 */
	public function testShutGateRefusesGlViewsBeforeRendering(): void {
		$engine = $this->engine(gate: '');

		foreach (['spendByCategory', 'spendByCostCentre', 'spendByPeriod'] as $view) {
			try {
				$engine->$view(administrationId: 'ADM-1');
				$this->fail($view . ' answered with the gate shut');
			} catch (RuntimeException $e) {
				$this->assertStringContainsString('backfill is not proven complete', $e->getMessage());
			}
		}

		$this->assertSame([], $this->asked);

	}//end testShutGateRefusesGlViewsBeforeRendering()

	/**
	 * A proof stored under another contract version does not open the gate.
	 *
	 * @return void
	 */
	public function testAProofFromASupersededContractVersionDoesNotCount(): void {
		$engine = $this->engine(gate: 'v0');

		try {
			$engine->spendByCategory(administrationId: 'ADM-1');
			$this->fail('spendByCategory answered on a proof from another contract version');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('backfill is not proven complete', $e->getMessage());
		}

		$this->assertSame([], $this->asked);

	}//end testAProofFromASupersededContractVersionDoesNotCount()

	/**
	 * The supplier view reads APTransaction, which has the administration, so the gate does not stop it.
	 *
	 * @return void
	 */
	public function testSupplierViewAnswersWithTheGateShut(): void {
		$result = $this->engine(gate: '')->spendBySupplier(administrationId: 'ADM-1');

		$this->assertSame(15.0, $result['total']);

	}//end testSupplierViewAnswersWithTheGateShut()
}//end class
