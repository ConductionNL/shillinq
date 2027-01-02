<?php

/**
 * Scenario tests for the Iv3Export lifecycle declared in the register.
 *
 * The lifecycle is configuration, so the scenarios are proven against the real
 * merged register schema: which transitions exist, what each one requires and
 * how long a submitted export is retained.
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
 * @spec openspec/specs/bookkeeping-iv3-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the Iv3Export lifecycle keeps validation before submission and declares its retention.
 */
class Iv3ExportLifecycleScenariosTest extends TestCase {

	/**
	 * The Iv3Export lifecycle as the register declares it.
	 *
	 * @return array<string,mixed>
	 */
	private function lifecycle(): array {
		return RegisterSchema::schema(slug: 'Iv3Export')['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * Scenario: a direct submission without validation fails.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-iv3-reporting/spec.md#scenario-a-direct-submission-without-validation-fails
	 */
	public function testAGeneratedExportCannotBeSubmittedDirectly(): void {
		$lifecycle = $this->lifecycle();
		$this->assertSame(expected: 'generated', actual: $lifecycle['initialState']);

		$fromGenerated = [];
		$intoSubmitted = [];
		foreach ($lifecycle['transitions'] as $name => $transition) {
			if ($transition['from'] === 'generated') {
				$fromGenerated[$name] = $transition['to'];
			}

			if ($transition['to'] === 'submitted') {
				$intoSubmitted[$name] = $transition['from'];
			}
		}

		$this->assertSame(expected: ['validate' => 'validated'], actual: $fromGenerated, message: 'a generated export can only be validated');
		$this->assertSame(expected: ['submit' => 'validated'], actual: $intoSubmitted, message: 'submitting starts from validated only');
		$this->assertSame(
			expected: 'OCA\\Shillinq\\Guard\\Iv3XmlValidationGuard::requireValidXml',
			actual: $lifecycle['transitions']['validate']['requires']
		);
	}//end testAGeneratedExportCannotBeSubmittedDirectly()

	/**
	 * Scenario: a submitted export remains queryable for 10 years (the retention it declares).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-iv3-reporting/spec.md#scenario-a-submitted-iv3-export-remains-queryable-for-10-years
	 */
	public function testTheExportDeclaresATenYearRetention(): void {
		$retention = $this->lifecycle()['retention'];

		$this->assertSame(expected: 'selectielijst:5.1.4', actual: $retention['rule']);
		$this->assertSame(expected: 'P10Y', actual: $retention['period']);
	}//end testTheExportDeclaresATenYearRetention()

	/**
	 * Scenario: a minimal generated export satisfies the Iv3Export schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-iv3-reporting/spec.md#scenario-a-minimal-generated-export-validates
	 */
	public function testAMinimalGeneratedExportSatisfiesTheSchema(): void {
		$export = [
			'administrationId' => 'gem-a',
			'reportingYear' => 2026,
			'reportingQuarter' => 'Q1',
			'iv3Version' => '2026.1',
			'buckets' => ['1.1' => 1000],
			'state' => 'generated',
		];

		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Iv3Export', object: $export));

		unset($export['iv3Version']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'Iv3Export', object: $export));
	}//end testAMinimalGeneratedExportSatisfiesTheSchema()
}//end class
