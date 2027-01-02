<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\CashFlowEngineFigures;
use OCA\Shillinq\Reporting\CashFlowEngineRows;
use OCA\Shillinq\Reporting\CashFlowEngineStatement;
use OCA\Shillinq\Reporting\EngineTemplateReport;
use OCA\Shillinq\Reporting\StatementCalculator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The statement is answered from the engine's document with the keys the old calculator wrote.
 */
final class CashFlowEngineStatementTest extends TestCase {

	/**
	 * The answer has the calculator's keys, and its figures are the document's.
	 *
	 * @return void
	 */
	public function testTheAnswerKeepsTheCalculatorsKeysAndTakesTheEnginesFigures(): void {
		$document = json_encode(
			[
				'version' => 1,
				'sections' => [
					['key' => 'result', 'type' => 'metric', 'metric' => ['value' => 900.0]],
					['key' => 'depreciation', 'type' => 'metric', 'metric' => ['value' => 0.0]],
					['key' => 'operating', 'type' => 'grouped', 'groups' => [['key' => '1300', 'value' => -100.0]]],
					['key' => 'investing', 'type' => 'grouped', 'groups' => []],
					['key' => 'financing', 'type' => 'grouped', 'groups' => []],
					['key' => 'unclassified', 'type' => 'grouped', 'groups' => []],
					['key' => 'cashChange', 'type' => 'metric', 'metric' => ['value' => 800.0]],
					['key' => 'difference', 'type' => 'metric', 'metric' => ['value' => 0.0]],
					['key' => 'openingCash', 'type' => 'metric', 'metric' => ['value' => 50.0]],
				],
			]
		);
		$runs      = [];
		$engine    = new class($document, $runs) {
			/**
			 * @param string                     $document The json document.
			 * @param list<array<string, mixed>> $runs     The options of each run, by reference.
			 */
			public function __construct(private readonly string $document, private array &$runs) {
			}

			/**
			 * @param array<string, mixed> $options The options.
			 * @param mixed                $now     The moment.
			 *
			 * @return array{bytes: string}
			 */
			public function run(array $options, mixed $now): array {
				$this->runs[] = $options;
				return ['bytes' => $this->document];
			}
		};
		$objects   = new class {
			/**
			 * @param string $value The register or schema.
			 *
			 * @return self
			 */
			public function setRegister(string $value): self {
				return $this;
			}

			/**
			 * @param string $value The register or schema.
			 *
			 * @return self
			 */
			public function setSchema(string $value): self {
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return [['@self' => ['id' => 'uuid-cf'], 'parameters' => [['name' => 'from'], ['name' => 'to']]]];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $id === EngineTemplateReport::RENDERER ? $engine : $objects);
		$statements = $this->createMock(StatementCalculator::class);
		$statements->method('accountsByNumber')->willReturn(['1300' => ['@self' => ['id' => 'acc-1'], 'name' => 'Debiteuren']]);

		$answer = (new CashFlowEngineStatement($statements, new CashFlowEngineRows(), new CashFlowEngineFigures(), $container))
			->between(administrationId: 'adm-1', from: '2026-01-01', to: '2026-09-30');

		self::assertSame(['administrationId', 'from', 'to', 'method', 'operating', 'investing', 'financing', 'unclassified', 'summary', 'cash', 'totals'], array_keys($answer));
		self::assertSame('indirect', $answer['method']);
		self::assertSame(['Resultaat', '1300 Debiteuren'], array_column($answer['operating']['rows'], 'label'));
		self::assertSame(800.0, $answer['operating']['total']);
		self::assertSame(['opening' => 50.0, 'change' => 800.0, 'closing' => 850.0], $answer['cash']);
		self::assertSame(['administrationId' => 'adm-1', 'from' => '2026-01-01', 'to' => '2026-09-30'], $runs[0]['parameters']);
	}//end testTheAnswerKeepsTheCalculatorsKeysAndTakesTheEnginesFigures()
}//end class
