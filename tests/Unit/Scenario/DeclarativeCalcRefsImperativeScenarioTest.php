<?php

/**
 * The ComplianceReport scoring scenario of declarative-calc-refs.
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
 * @spec openspec/specs/declarative-calc-refs/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Reads the merged register and the design document of the change that
 * justified the exception.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DeclarativeCalcRefsImperativeScenarioTest extends TestCase {

	/**
	 * The two calcs are not converted to @ref or @aggregate and the design lists them.
	 *
	 * @return void
	 */
	public function testComplianceReportScoringStaysImperative(): void {
		$schema = RegisterSchema::schema('ComplianceReport');

		$this->assertArrayNotHasKey(
			'x-openregister-calculations',
			$schema,
			'The score and the results are written by CreateComplianceReportAction; OpenRegister evaluates no formula for them'
		);
		$this->assertArrayHasKey('complianceScore', $schema['properties']);
		$this->assertArrayHasKey('criteriaResults', $schema['properties']);

		$design = (string)file_get_contents(
			dirname(__DIR__, 3) . '/openspec/changes/archive/2026-06-20-guards-to-declarative-calc-refs/design.md'
		);
		$this->assertStringContainsString('ComplianceReport.complianceScore', $design);
		$this->assertStringContainsString('ComplianceReport.criteriaResults', $design);
	}
}
