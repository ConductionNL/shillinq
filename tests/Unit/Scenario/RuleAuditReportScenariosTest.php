<?php

/**
 * The rule audit reports the corpus, the enforceable rules, the coverage and per-type totals, and writes nothing.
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
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RuleAuditService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Runs the audit service over a store that only answers reads and fails on any write.
 */
final class RuleAuditReportScenariosTest extends TestCase {

	/**
	 * Run the audit over a store holding two objects of every type.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function report(): array {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnSelf();
		$store->method('findAll')->willReturn([['id' => 'a-1'], ['id' => 'a-2']]);
		foreach (['saveObject', 'saveObjects', 'updateObject', 'patchObject', 'deleteObject', 'deleteObjects'] as $write) {
			$store->expects(self::never())->method($write);
		}

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return (new RuleAuditService($config, $this->createMock(LoggerInterface::class), $store))->audit();
	}//end report()

	/**
	 * The report names the corpus size, the enforceable rule count and the coverage percentage.
	 *
	 * @return void
	 */
	public function testTheReportNamesTheCorpusTheEnforceableRulesAndTheCoverage(): void {
		$report = $this->report();

		self::assertGreaterThan(0, $report['corpusTotal']);
		self::assertGreaterThan(0, $report['enforceableRules']);
		self::assertLessThanOrEqual($report['machineCheckable'], $report['enforceableRules']);
		self::assertSame(
			round(($report['enforceableRules'] / $report['machineCheckable']) * 100, 1),
			$report['coveragePct']
		);
	}//end testTheReportNamesTheCorpusTheEnforceableRulesAndTheCoverage()

	/**
	 * Every audited type reports what was checked, and each checked object is either compliant or has violations.
	 *
	 * @return void
	 */
	public function testEveryTypeSplitsItsCheckedObjectsIntoCompliantAndWithViolations(): void {
		$types = $this->report()['types'];

		self::assertNotSame([], $types);
		foreach ($types as $type => $totals) {
			self::assertSame(2, $totals['checked'], $type . ' checks both stored objects');
			self::assertSame($totals['checked'], $totals['compliant'] + $totals['withViolations'], $type);
		}

		$withViolations = array_filter($types, static fn (array $totals): bool => $totals['withViolations'] > 0);
		self::assertNotSame([], $withViolations, 'an object without mandatory fields is counted as having violations');
	}//end testEveryTypeSplitsItsCheckedObjectsIntoCompliantAndWithViolations()
}//end class
