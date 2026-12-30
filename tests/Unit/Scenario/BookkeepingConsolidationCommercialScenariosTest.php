<?php

/**
 * Scenario tests for the bookkeeping-consolidation-commercial spec.
 *
 * Each test drives the shipped ConsolidationMappingService with the GIVEN of
 * one spec scenario and asserts its THEN. The chart-of-accounts mapping has no
 * screen of its own, so this suite is its proof instead of a Playwright test.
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
 * @spec openspec/specs/bookkeeping-consolidation-commercial/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\ConsolidationMappingService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One test per consolidation scenario that the account mapping decides.
 */
#[CoversClass(ConsolidationMappingService::class)]
final class BookkeepingConsolidationCommercialScenariosTest extends TestCase {

	/**
	 * Build the mapping service with inert collaborators.
	 *
	 * @return ConsolidationMappingService
	 */
	private function mappingService(): ConsolidationMappingService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new ConsolidationMappingService(
			objectService: $this->createMock(ObjectServiceInterface::class),
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end mappingService()

	/**
	 * Scenario: Divergent chart of accounts is mapped.
	 *
	 * A subsidiary's local account 4310 (telefoonkosten) lands on group account 6210.
	 *
	 * @return void
	 */
	public function testALocalAccountIsMappedToTheGroupAccount(): void {
		$mapping = [
			'rules' => [
				['sourceAccount' => '4310', 'destinationAccount' => '6210'],
				['sourceAccount' => '4320', 'destinationAccount' => '6220'],
			],
		];

		$result = $this->mappingService()->applyMapping(mapping: $mapping, sourceAccounts: ['4310']);

		self::assertSame([['source' => '4310', 'destination' => '6210']], $result['mapped']);
		self::assertSame([], $result['unmapped']);
	}//end testALocalAccountIsMappedToTheGroupAccount()

	/**
	 * Scenario: Divergent chart of accounts is mapped (unknown accounts).
	 *
	 * An account with no rule is not rewritten and is reported as unmapped, so
	 * the gap is visible instead of the line being lost.
	 *
	 * @return void
	 */
	public function testAnUnknownAccountIsReportedAsUnmapped(): void {
		$mapping = [
			'rules' => [
				['sourceAccount' => '4310', 'destinationAccount' => '6210'],
			],
		];

		$result = $this->mappingService()->applyMapping(mapping: $mapping, sourceAccounts: ['4310', '4399']);

		self::assertSame(
			[
				['source' => '4310', 'destination' => '6210'],
				['source' => '4399', 'destination' => '4399'],
			],
			$result['mapped']
		);
		self::assertSame(['4399'], array_values($result['unmapped']));
	}//end testAnUnknownAccountIsReportedAsUnmapped()

	/**
	 * A rule whose destination is empty does not blank the account.
	 *
	 * @return void
	 */
	public function testARuleWithoutADestinationKeepsTheLocalAccount(): void {
		$mapping = [
			'rules' => [
				['sourceAccount' => '4310', 'destinationAccount' => ''],
			],
		];

		self::assertSame('4310', $this->mappingService()->applyAccountRule(mapping: $mapping, sourceAccount: '4310'));
	}//end testARuleWithoutADestinationKeepsTheLocalAccount()
}//end class
