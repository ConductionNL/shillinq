<?php

/**
 * Unit tests for AdministrationResultsService.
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
 * @spec openspec/specs/bookkeeping-cost-centers-dimensions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationResultsService;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Periods without an id are left out, a missing runner is an error and a
 * runner answer that is not an envelope reads as no figures.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\AdministrationResultsService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class AdministrationResultsServiceTest extends TestCase {

	/**
	 * The service over a container answering the given runner.
	 *
	 * @param mixed $runner What the container resolves the runner to.
	 *
	 * @return AdministrationResultsService The service.
	 */
	private function service(mixed $runner): AdministrationResultsService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($runner);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$objects = new InMemoryObjectServiceStub(
			[
				'FiscalPeriod' => [
					['administrationId' => 'adm-1', 'periodId' => '', 'name' => 'Broken'],
					['administrationId' => 'adm-1', 'periodId' => '2026-M09', 'name' => 'September 2026', 'startDate' => '2026-09-01'],
				],
			]
		);

		return new AdministrationResultsService($container, $objects, $settings);
	}//end service()

	/**
	 * A period without a period id is left out.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutAnIdIsLeftOut(): void {
		self::assertSame(
			[['periodId' => '2026-M09', 'name' => 'September 2026', 'startDate' => '2026-09-01']],
			$this->service(null)->fiscalPeriods('adm-1')
		);
	}//end testAPeriodWithoutAnIdIsLeftOut()

	/**
	 * A runner without run() is refused.
	 *
	 * @return void
	 */
	public function testARunnerWithoutRunIsUnavailable(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister aggregation runner is unavailable');

		$this->service(new \stdClass())->commitmentsPerBudgetLine('adm-1');
	}//end testARunnerWithoutRunIsUnavailable()

	/**
	 * A runner that answers no envelope reads as no figures.
	 *
	 * @return void
	 */
	public function testANonEnvelopeAnswerIsNoFigures(): void {
		$runner = new class {
			/**
			 * Answer nothing usable.
			 *
			 * @param mixed ...$args The ref and options.
			 *
			 * @return mixed
			 */
			public function run(mixed ...$args): mixed {
				return 'nothing';
			}
		};

		self::assertSame([], $this->service($runner)->commitmentsPerBudgetLine('adm-1'));
	}//end testANonEnvelopeAnswerIsNoFigures()
}//end class
