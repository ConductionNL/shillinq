<?php

/**
 * ScenarioEvaluationScopeTest — the scenario evaluation scope reads its administration and year and checks the year.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\ScenarioEvaluationScope;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ScenarioEvaluationScope.
 */
#[CoversClass(ScenarioEvaluationScope::class)]
final class ScenarioEvaluationScopeTest extends TestCase {

	/**
	 * A request whose getParam answers from the given parameters.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return $request;
	}//end request()

	/**
	 * The scenario is kept, the administration trimmed and the year cast to int.
	 *
	 * @return void
	 */
	public function testParametersAreReadAndTrimmed(): void {
		$scope = new ScenarioEvaluationScope(
			request: $this->request(params: ['administration_id' => ' adm-1 ', 'fiscal_year' => '2027']),
			scenarioId: 'sc-1'
		);

		self::assertSame(expected: 'sc-1', actual: $scope->scenarioId);
		self::assertSame(expected: 'adm-1', actual: $scope->administrationId);
		self::assertSame(expected: 2027, actual: $scope->fiscalYear);
		self::assertTrue(condition: $scope->plausibleYear());
	}//end testParametersAreReadAndTrimmed()

	/**
	 * Without a year parameter the current year is used.
	 *
	 * @return void
	 */
	public function testYearDefaultsToTheCurrentYear(): void {
		$scope = new ScenarioEvaluationScope(request: $this->request(params: []), scenarioId: 'sc-1');

		self::assertSame(expected: '', actual: $scope->administrationId);
		self::assertSame(expected: (int)date('Y'), actual: $scope->fiscalYear);
	}//end testYearDefaultsToTheCurrentYear()

	/**
	 * Years 2000 through 2100 are plausible; one either side is not.
	 *
	 * @return void
	 */
	public function testPlausibleYearBoundaries(): void {
		$plausible = fn (int|string $year): bool => (new ScenarioEvaluationScope(
			request: $this->request(params: ['fiscal_year' => $year]),
			scenarioId: 'sc-1'
		))->plausibleYear();

		self::assertFalse(condition: $plausible(1999));
		self::assertTrue(condition: $plausible(2000));
		self::assertTrue(condition: $plausible(2100));
		self::assertFalse(condition: $plausible(2101));
		self::assertFalse(condition: $plausible('not-a-year'));
	}//end testPlausibleYearBoundaries()
}//end class
